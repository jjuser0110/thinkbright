<?php

namespace App\Http\Controllers;

use App\Models\Driver;
use App\Models\School;
use App\Models\Student;
use App\Models\TransportAdjustment;
use App\Models\TransportAssignment;
use App\Models\User;
use App\Support\TransportList;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Admin: drivers, who picks up which student (assignments), and the daily pickup list. */
class TransportController extends Controller
{
    /** Daily list: drivers / teachers working that day, their students, schools, areas and times. */
    public function daily(Request $request)
    {
        $date = \App\Support\WeekTimetable::day($request->query('date'));

        return view('transport.daily', [
            'date' => $date,
            'rows' => TransportList::forDate($date),
            'drivers' => Driver::where('is_active', true)->orderBy('name')->get(),
            'teachers' => User::teachers()->working()->orderBy('name')->get(['id', 'name']),
            // Mon-Fri of the shown date's week, with how many students are picked up each day.
            'weekDays' => collect(range(0, 4))->map(function ($i) use ($date) {
                $d = $date->copy()->startOfWeek()->addDays($i);

                return ['date' => $d, 'count' => TransportList::active($d)->count()];
            }),
        ]);
    }

    /**
     * One driver's (or teacher's) pickups for Mon-Fri of a week, or one day of it (?day=),
     * with the usual plan, this-week-only plans and date changes applied. For a screenshot to the driver.
     */
    public function byDriver(Request $request)
    {
        $monday = \App\Support\WeekTimetable::monday($request->query('week'));
        $days = collect(range(0, 4))->mapWithKeys(function ($i) use ($monday) {
            $date = $monday->copy()->addDays($i);

            // All rows (cancelled and on-leave too, so a change can be undone here); counts use only real pickups.
            return [$date->toDateString() => ['date' => $date, 'rows' => TransportList::forDate($date)]];
        });

        // Everyone who drives this week (drivers first, then teachers), with their count per day.
        $people = $days->flatMap(fn ($d) => $d['rows'])->reject(fn ($r) => $r['person_key'] === 'none')
            ->unique('person_key')->mapWithKeys(fn ($r) => [$r['person_key'] => ['name' => $r['person'], 'is_teacher' => $r['is_teacher']]]);
        foreach (Driver::where('is_active', true)->orderBy('name')->get() as $d) {
            $people->put('d'.$d->id, $people->get('d'.$d->id) ?? ['name' => $d->name, 'is_teacher' => false]);
        }
        $people = $people->sortBy(fn ($p) => ($p['is_teacher'] ? '1' : '0').$p['name']);

        // "all" = a summary of every driver / teacher for the week (only when picked; the default stays the first driver).
        $person = $request->query('person');
        $person = $person === 'all' || ($person && $people->has($person)) ? $person : $people->keys()->first();
        $only = $person === 'all' ? null : $request->query('day');

        // Pickups (not cancelled, not on leave) per person per day, for the summary and the dropdown.
        $counts = $people->map(fn ($p, $key) => $days->map(fn ($d) => $d['rows']->where('person_key', $key)
            ->reject(fn ($r) => $r['cancelled'] || $r['on_leave'])->count()));

        // Branch name per person, shown only when the superadmin views all branches.
        $branches = collect();
        if (\App\Support\BranchContext::viewingAll()) {
            $ids = fn ($prefix) => $people->keys()->filter(fn ($k) => str_starts_with($k, $prefix))->map(fn ($k) => (int) substr($k, 1));
            foreach (Driver::with('branch')->whereIn('id', $ids('d'))->get() as $d) {
                $branches->put('d'.$d->id, $d->branch?->name);
            }
            foreach (User::with('branch')->whereIn('id', $ids('t'))->get() as $t) {
                $branches->put('t'.$t->id, $t->branch?->name);
            }
        }

        return view('transport.driver', [
            'weekStart' => $monday,
            'people' => $people,
            'person' => $person,
            'counts' => $counts,
            'branches' => $branches,
            'days' => $days->map(function ($d) use ($person) {
                $mine = $person === 'all'
                    ? $d['rows']->reject(fn ($r) => $r['person_key'] === 'none')->values()
                    : $d['rows']->where('person_key', $person)->values();

                return $d + ['mine' => $mine, 'count' => $mine->reject(fn ($r) => $r['cancelled'] || $r['on_leave'])->count()];
            }),
            // Pickups of someone on leave or inactive: "Ben is on leave" => their days.
            'away' => $days->flatMap(fn ($d) => $d['rows']->whereNotNull('person_warning')->reject(fn ($r) => $r['cancelled'] || $r['on_leave'])
                ->map(fn ($r) => ['why' => $r['person_warning'], 'day' => __($d['date']->format('D')).' '.$d['date']->format('d/m')]))
                ->groupBy('why')->map(fn ($list) => $list->pluck('day')->unique()->implode(', ')),
            'only' => $only && $days->has($only) ? $only : null,
            // For the "Change" form (same as the daily list).
            'drivers' => Driver::where('is_active', true)->orderBy('name')->get(),
            'teachers' => User::teachers()->working()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Today-only change for one student's pickup (or "clear" to undo it). */
    public function adjust(Request $request, TransportAssignment $assignment)
    {
        return $this->applyChange($request, collect([$assignment]));
    }

    /** The same today-only change for every student of a trip (e.g. the school finishes late). */
    public function adjustTrip(Request $request)
    {
        $request->validate(['assignments' => ['required', 'array'], 'assignments.*' => ['integer']]);

        return $this->applyChange($request, TransportAssignment::whereIn('id', $request->input('assignments'))->get());
    }

    private function applyChange(Request $request, $assignments)
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'pickup_time' => ['nullable', 'date_format:H:i'],
            'person' => ['nullable', 'regex:/^(d|t)\d+$/'],
            'cancelled' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
            'clear' => ['nullable', 'boolean'],
        ]);
        $date = Carbon::parse($data['date'])->toDateString();
        [$driverId, $teacherId] = $this->person($data['person'] ?? null);
        foreach ($assignments as $assignment) {
            if ($request->boolean('clear')) {
                TransportAdjustment::where('transport_assignment_id', $assignment->id)->whereDate('date', $date)->delete();
                continue;
            }
            TransportAdjustment::updateOrCreate(['transport_assignment_id' => $assignment->id, 'date' => $date], [
                'pickup_time' => $data['pickup_time'] ?? null, 'driver_id' => $driverId, 'teacher_id' => $teacherId,
                'cancelled' => $request->boolean('cancelled'), 'note' => $data['note'] ?? null,
            ]);
        }
        $message = $request->boolean('clear')
            ? __('Back to the usual pickup on :date.', ['date' => Carbon::parse($date)->format('d/m/Y')])
            : __('Pickup changed for :date only.', ['date' => Carbon::parse($date)->format('d/m/Y')]);

        // Back to the page the change was made on (the daily list or Driver schedule).
        return back(302, [], route('transport.driver', ['week' => $date]))->with('success', $message);
    }

    public function index()
    {
        return view('transport.index', [
            'assignments' => TransportAssignment::with(['student', 'school', 'driver', 'teacher'])->get()
                ->sortBy(fn ($a) => [$a->personName() ?? '~', $a->time() ?? '', $a->school?->name ?? '', $a->student?->name ?? ''])->values(),
            // All branches: grouped under each branch's name (see the view); otherwise by name only.
            'drivers' => \App\Support\BranchContext::viewingAll()
                ? Driver::with('branch')->get()->sortBy(fn ($d) => [$d->branch?->name ?? '~', $d->name])->values()
                : Driver::orderBy('name')->get(),
        ]);
    }

    public function create(Request $request)
    {
        $student = $request->integer('student_id') ? Student::find($request->integer('student_id')) : null;

        return view('transport.form', $this->formData(new TransportAssignment([
            'student_id' => $student?->id, 'days' => [1, 2, 3, 4, 5],
        ])));
    }

    /** One driver / teacher for one or many students at once. */
    public function store(Request $request)
    {
        $request->validate(['student_ids' => ['required', 'array', 'min:1'], 'student_ids.*' => ['integer', Rule::exists('students', 'id')]],
            [], ['student_ids' => __('Students')]);
        $data = $this->validated($request);
        $made = collect(array_unique(array_map('intval', $request->input('student_ids'))))->map(fn ($id) => new TransportAssignment(
            ['student_id' => $id, 'school_id' => $data['school_id'] ?? Student::find($id)?->school_id] + $data));
        $this->stopOverlaps($made);
        $made->each->save();

        return redirect()->route('transport.index')->with('success', __('Transport saved for :count student(s).', ['count' => $made->count()]));
    }

    public function edit(TransportAssignment $assignment)
    {
        $data = $this->formData($assignment);
        // The whole trip is edited together: its students are ticked.
        $data['members'] = $assignment->sameTrip()->whereIn('student_id', $data['students']->pluck('id'))->values();

        return view('transport.form', $data);
    }

    /** A trip: the change goes to every ticked student; a newly ticked one is added, one no longer ticked is taken off. */
    public function update(Request $request, TransportAssignment $assignment)
    {
        $request->validate(['student_ids' => ['required', 'array', 'min:1'], 'student_ids.*' => ['integer', Rule::exists('students', 'id')],
            'members' => ['nullable', 'array'], 'members.*' => ['integer']], [], ['student_ids' => __('Students')]);
        $data = $this->validated($request);
        $ids = collect($request->input('student_ids'))->map(fn ($id) => (int) $id)->unique();
        // Only the rows shown on the form: not one added by somebody else since, nor a student who has left (no tick-box).
        $members = TransportAssignment::with('student')->whereIn('id', $request->input('members', []))->get();
        [$kept, $off] = $members->partition(fn ($a) => $ids->contains((int) $a->student_id));
        $rows = $kept->concat($ids->diff($kept->pluck('student_id'))->map(fn ($id) => new TransportAssignment(['student_id' => $id])))
            ->each(fn ($a) => $a->fill(['school_id' => $data['school_id'] ?? Student::find($a->student_id)?->school_id] + $data));
        $this->stopOverlaps($rows);
        DB::transaction(function () use ($rows, $off) {
            $rows->each->save();
            $off->each->delete();
        });

        return redirect()->route('transport.index')->with('success', __('Transport saved for :count student(s).', ['count' => $rows->count()]))
            ->with('warning', $off->isNotEmpty() ? __('Taken off this pickup: :list.', ['list' => $off->map(fn ($a) => $a->student?->name)->implode(', ')]) : null);
    }

    public function destroy(TransportAssignment $assignment)
    {
        $assignment->delete();

        return redirect()->route('transport.index')->with('success', __('Transport assignment deleted.'));
    }

    public function storeDriver(Request $request)
    {
        Driver::create($this->driverData($request));

        return redirect()->route('transport.index')->with('success', __('Driver saved.'));
    }

    public function updateDriver(Request $request, Driver $driver)
    {
        $driver->update($this->driverData($request));

        return redirect()->route('transport.index')->with('success', __('Driver saved.'));
    }

    /** Delete a driver who has no pickups; otherwise they are kept (untick Active instead). */
    public function destroyDriver(Driver $driver)
    {
        $used = $driver->assignments()->exists() || \App\Models\TransportAdjustment::where('driver_id', $driver->id)->exists();
        if ($used) {
            return redirect()->route('transport.index')->with('error', __(':name still has pickups. Move them to another driver first, or untick Active.', ['name' => $driver->name]));
        }
        $driver->delete();

        return redirect()->route('transport.index')->with('success', __('Driver deleted.'));
    }

    private function driverData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'vehicle' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return $data + ['is_active' => $request->boolean('is_active', true)];
    }

    private function formData(TransportAssignment $assignment): array
    {
        return [
            'assignment' => $assignment,
            'students' => Student::active()->orderBy('name')->get(['id', 'name', 'school_id', 'transport']),
            'schools' => School::orderBy('name')->get(),
            'drivers' => Driver::where('is_active', true)->orderBy('name')->get(),
            'teachers' => User::teachers()->working()->orderBy('name')->get(['id', 'name']),
        ];
    }

    /** A student is picked up once a day: refuse a second every-week pickup on the same day. */
    private function stopOverlaps($assignments): void
    {
        $errors = [];
        foreach ($assignments as $a) {
            if (($other = $a->overlapping()->first())) {
                $errors[] = __(':student already has transport on :days (:person). Edit that one instead, or use "Only the week of" for a one-week change.', [
                    'student' => Student::find($a->student_id)?->name, 'days' => $other->daysLabel(), 'person' => $other->personName() ?? '—']);
            }
        }
        if ($errors) {
            throw \Illuminate\Validation\ValidationException::withMessages(['student_ids' => $errors]);
        }
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'school_id' => ['nullable', Rule::exists('schools', 'id')],
            'person' => ['required', 'regex:/^(d|t)\d+$/'],
            'pickup_time' => ['nullable', 'date_format:H:i'],
            'days' => ['required', 'array', 'min:1'], 'days.*' => ['integer', 'between:1,7'],
            'week_start' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        [$data['driver_id'], $data['teacher_id']] = $this->person($data['person']);
        unset($data['person']);
        $data['period'] = 'pm';
        $data['days'] = array_values(array_unique(array_map('intval', $data['days'])));
        if (! empty($data['week_start'])) {
            $data['week_start'] = Carbon::parse($data['week_start'])->startOfWeek()->toDateString();
        }

        return $data;
    }

    /** "d12" = driver 12, "t5" = teacher 5. */
    private function person(?string $key): array
    {
        if (! $key) return [null, null];
        $id = (int) substr($key, 1);

        return $key[0] === 'd'
            ? [Driver::whereKey($id)->exists() ? $id : null, null]
            : [null, User::teachers()->whereKey($id)->exists() ? $id : null];
    }
}
