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
use Illuminate\Validation\Rule;

/** Admin: drivers, who picks up which student (assignments), and the daily pickup list. */
class TransportController extends Controller
{
    /** Daily list: drivers / teachers working that day, their students, schools, areas and times. */
    public function daily(Request $request)
    {
        $date = Carbon::parse($request->query('date') ?: today())->startOfDay();

        return view('transport.daily', [
            'date' => $date,
            'rows' => TransportList::forDate($date),
            'drivers' => Driver::where('is_active', true)->orderBy('name')->get(),
            'teachers' => User::teachers()->where('is_active', 1)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function adjust(Request $request, TransportAssignment $assignment)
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
        if ($request->boolean('clear')) {
            TransportAdjustment::where('transport_assignment_id', $assignment->id)->whereDate('date', $date)->delete();
        } else {
            [$driverId, $teacherId] = $this->person($data['person'] ?? null);
            TransportAdjustment::updateOrCreate(['transport_assignment_id' => $assignment->id, 'date' => $date], [
                'pickup_time' => $data['pickup_time'] ?? null, 'driver_id' => $driverId, 'teacher_id' => $teacherId,
                'cancelled' => $request->boolean('cancelled'), 'note' => $data['note'] ?? null,
            ]);
        }

        return redirect()->route('transport.daily', ['date' => $date])->with('success', __('Pickup changed for :date.', ['date' => Carbon::parse($date)->format('d/m/Y')]));
    }

    public function index()
    {
        return view('transport.index', [
            'assignments' => TransportAssignment::with(['student', 'school', 'driver', 'teacher'])->get()
                ->sortBy(fn ($a) => ($a->student?->name ?? '').' '.$a->period)->values(),
            'drivers' => Driver::orderBy('name')->get(),
        ]);
    }

    public function create(Request $request)
    {
        $student = $request->integer('student_id') ? Student::find($request->integer('student_id')) : null;

        return view('transport.form', $this->formData(new TransportAssignment([
            'student_id' => $student?->id, 'school_id' => $student?->school_id, 'period' => 'pm', 'days' => [1, 2, 3, 4, 5],
        ])));
    }

    public function store(Request $request)
    {
        TransportAssignment::create($this->validated($request));

        return redirect()->route('transport.index')->with('success', __('Transport assignment saved.'));
    }

    public function edit(TransportAssignment $assignment)
    {
        return view('transport.form', $this->formData($assignment));
    }

    public function update(Request $request, TransportAssignment $assignment)
    {
        $assignment->update($this->validated($request));

        return redirect()->route('transport.index')->with('success', __('Transport assignment saved.'));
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
            'teachers' => User::teachers()->where('is_active', 1)->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')],
            'school_id' => ['nullable', Rule::exists('schools', 'id')],
            'period' => ['required', Rule::in(array_keys(TransportAssignment::PERIODS))],
            'person' => ['required', 'regex:/^(d|t)\d+$/'],
            'pickup_time' => ['nullable', 'date_format:H:i'],
            'days' => ['required', 'array', 'min:1'], 'days.*' => ['integer', 'between:1,7'],
            'week_start' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        [$data['driver_id'], $data['teacher_id']] = $this->person($data['person']);
        unset($data['person']);
        $data['school_id'] ??= Student::find($data['student_id'])?->school_id;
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
