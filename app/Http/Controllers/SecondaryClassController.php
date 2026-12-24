<?php

namespace App\Http\Controllers;

use App\Support\ClassClash;
use App\Support\ClassSessions;
use App\Models\ClassTermChange;
use App\Models\SecondaryClass;
use App\Models\SecondaryEnrolment;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Admin: secondary (group) classes, and who is in each one. */
class SecondaryClassController extends Controller
{
    public function index(Request $request)
    {
        $this->ready();
        $teacherId = $request->integer('teacher_id') ?: null;
        $level = array_key_exists($request->query('level'), SecondaryClass::LEVELS) ? $request->query('level') : null;
        $status = $request->input('status', 'active');

        $classes = SecondaryClass::with('teacher')->withCount(['enrolments as taken' => fn ($q) => $q->allBranches()
            ->where(fn ($w) => $w->whereNull('end_date')->orWhereDate('end_date', '>', today()))])
            ->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId))
            ->when($level, fn ($q) => $q->where('level', $level))
            ->when($status === 'active', fn ($q) => $q->running())
            ->when($status === 'ended', fn ($q) => $q->where(fn ($w) => $w->where('is_active', false)->orWhereDate('end_date', '<', today())))
            ->orderBy('day')->orderBy('start_time')->get();

        return view('secondary.index', [
            'classes' => $classes,
            'teachers' => $this->teachers(),
            'teacherId' => $teacherId,
            'level' => $level,
            'status' => $status,
        ]);
    }

    public function create()
    {
        $this->ready();

        return view('secondary.form', ['class' => new SecondaryClass([
            'level' => 'form1', 'capacity' => SecondaryClass::LEVELS['form1'][1], 'start_date' => today(), 'is_active' => true,
            // The fee of the last class made, as a start.
            'monthly_fee' => SecondaryClass::latest('id')->value('monthly_fee'),
            'commission_percent' => \App\Models\Setting::oneToOneCommission(),
        ]), 'teachers' => $this->teachers(), 'lessons' => \App\Models\Setting::oneToOneLessons(),
            'students' => Student::active()->orderBy('name')->get(['id', 'name', 'c_name'])]);
    }

    public function store(Request $request)
    {
        $this->ready();
        $class = new SecondaryClass($this->validated($request));
        $ids = array_values(array_unique(array_map('intval', (array) $request->input('student_ids', []))));
        $class->branch_id ??= \App\Support\BranchContext::forNewRecord();
        ClassClash::stopUnlessConfirmed($request, $class->clashLines(Student::ofBranch((int) $class->branch_id)->whereIn('id', $ids)->pluck('id')));
        if (count($ids) > $class->capacity) {
            throw ValidationException::withMessages(['student_ids' => __('This class is full (:n seats).', ['n' => $class->capacity])]);
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($class, $ids) {
            $class->save();
            // The first students: same branch, not busy at this time.
            foreach (Student::ofBranch((int) $class->branch_id)->whereIn('id', $ids)->get() as $student) {
                if ($error = self::join($student, $class, $class->start_date->max(today()), true)) {
                    throw ValidationException::withMessages(['student_ids' => $error]);
                }
            }
        });

        return redirect()->route('secondary.show', $class)->with('success', __('Class saved. Now add the students.'));
    }

    public function show(SecondaryClass $secondary)
    {
        $this->ready();
        $enrolments = $secondary->enrolments()->allBranches()->with('student.school')->orderBy('start_date')->get();
        $current = $enrolments->filter(fn ($e) => ! $e->end_date || $e->end_date->gt(today()))->sortBy(fn ($e) => $e->student?->name)->values();
        $inClass = $current->pluck('student_id');

        return view('secondary.show', [
            'class' => $secondary->load('teacher', 'branch'),
            'current' => $current,
            'past' => $enrolments->reject(fn ($e) => $current->contains($e))->sortByDesc('end_date')->values(),
            // Students of the class's branch who are not in it yet.
            'candidates' => Student::ofBranch((int) $secondary->branch_id)->active()->whereNotIn('id', $inClass)->orderBy('name')->get(['id', 'name', 'c_name', 'level']),
            'full' => $secondary->isFull(),
        ]);
    }

    public function edit(SecondaryClass $secondary)
    {
        $this->ready();

        return view('secondary.form', ['class' => $secondary, 'teachers' => $this->teachers(), 'lessons' => \App\Models\Setting::oneToOneLessons()]);
    }

    public function update(Request $request, SecondaryClass $secondary)
    {
        $this->ready();
        $secondary->fill($this->validated($request, $secondary));
        $secondary->changeFrom = $request->validate(['change_from' => ['nullable', 'date', 'before_or_equal:tomorrow']])['change_from'] ?? null;
        ClassSessions::stopSwitchOffMidMonth($secondary);
        // Only when the time, day, teacher or dates change: the students in the class are checked too.
        if ($secondary->isDirty(['day', 'start_time', 'teacher_id', 'is_active', 'end_date'])) {
            ClassClash::stopUnlessConfirmed($request, $secondary->clashLines($secondary->seatsQuery()->pluck('student_id')));
        }
        if ($secondary->capacity < $secondary->taken()) {
            throw ValidationException::withMessages(['capacity' => __(':n students are in this class already: the seats cannot be fewer.', ['n' => $secondary->taken()])]);
        }
        $moved = $secondary->isDirty(['day', 'start_time', 'end_time', 'teacher_id', 'is_active', 'start_date', 'end_date']);
        $secondary->save();
        $back = redirect()->route('secondary.show', $secondary)->with('success', __('Class saved.'));
        if ($moved && ($again = self::followGuests($secondary))) {
            $back->with('warning', __(':n make-up(s) of students joining this class no longer fit and are back in To arrange.', ['n' => $again]));
        }

        return $back;
    }

    /**
     * After the class's day, time or teacher changed: students booked to join it later for a make-up follow
     * the new time; a booking on a day the class no longer meets goes back to To arrange. Returns how many went back.
     */
    public static function followGuests(SecondaryClass $class): int
    {
        if (! \App\Models\SecondaryMakeup::ready()) {
            return 0;
        }
        $again = 0;
        foreach (\App\Models\SecondaryMakeup::allBranches()->where('plan', 'join')->where('join_class_id', $class->id)
            ->where('status', 'scheduled')->whereDate('makeup_date', '>=', today()->toDateString())->get() as $m) {
            if ($class->is_active && \App\Support\ClassSessions::meetsOn($class, $m->makeup_date)) {
                $m->update(['start_time' => substr($class->start_time, 0, 5), 'end_time' => substr($class->end_time, 0, 5), 'teacher_id' => \App\Models\SecondaryMakeup::teacherOn($class, $m->makeup_date)]);
            } else {
                $m->update(['status' => 'waiting', 'plan' => null, 'join_class_id' => null, 'makeup_date' => null, 'start_time' => null, 'end_time' => null, 'teacher_id' => null,
                    'note' => __(':class changed: arrange again.', ['class' => $class->subject.' '.$class->levelName()])]);
                $again++;
            }
        }

        return $again;
    }

    public function destroy(SecondaryClass $secondary)
    {
        $this->ready();
        if (ClassTermChange::hasTaughtLessons($secondary)) {
            return back()->with('error', __('This class has lessons already taught, so it cannot be deleted: the teacher would lose the commission. Set an end date instead.'));
        }
        $secondary->delete();

        return redirect()->route('secondary.index')->with('success', __('Class deleted.'));
    }

    /** Put a student in the class (from the class page). */
    public function enrol(Request $request, SecondaryClass $secondary)
    {
        $this->ready();
        $data = $request->validate(['student_id' => ['required', 'integer'], 'start_date' => ['required', 'date']]);
        $student = Student::ofBranch((int) $secondary->branch_id)->findOrFail($data['student_id']);
        ClassClash::stopUnlessConfirmed($request, array_map(fn ($l) => $student->name.': '.$l, $secondary->clashesForStudent($student->id)));
        if ($error = self::join($student, $secondary, Carbon::parse($data['start_date']), true)) {
            throw ValidationException::withMessages(['student_id' => $error]);
        }

        return back()->with('success', __(':name added to the class.', ['name' => $student->name]));
    }

    /** Take a student out: from today (a place that has not started yet is removed). */
    public function leave(SecondaryClass $secondary, int $enrolment)
    {
        $this->ready();
        $e = $secondary->enrolments()->allBranches()->findOrFail($enrolment);
        self::stop($e);

        return back()->with('success', __(':name taken out of the class.', ['name' => $e->student?->name]));
    }

    /**
     * Join a student to a class from $from. Returns why not (full, already in it, busy at that time), or null when done.
     * $clashChecked: the time clash was already shown and the admin said save anyway.
     */
    public static function join(Student $student, SecondaryClass $class, ?Carbon $from = null, bool $clashChecked = false): ?string
    {
        $from ??= today();
        $from = $from->max($class->start_date);
        if (! $class->is_active || ($class->end_date && $class->end_date->lt($from->copy()->max(today())))) {
            return __('This class has ended: no student can be added.');
        }
        if ($class->seatsQuery()->where('student_id', $student->id)->exists()) {
            return __(':name is in this class already.', ['name' => $student->name]);
        }
        if ($class->isFull()) {
            return __('This class is full (:n seats).', ['n' => $class->capacity]);
        }
        if (! $clashChecked && $clash = $class->clashesForStudent($student->id)) {
            return __(':name has another class at this time: :list', ['name' => $student->name, 'list' => implode('; ', $clash)]);
        }
        // Taken out and put back on the same day: the same place goes on, not a second one.
        $last = SecondaryEnrolment::allBranches()->where('secondary_class_id', $class->id)->where('student_id', $student->id)
            ->whereDate('end_date', '>=', $from)->latest('end_date')->first();
        if ($last) {
            $last->update(['end_date' => null, 'start_date' => $last->start_date->min($from)->toDateString()]);

            return null;
        }
        SecondaryEnrolment::create(['secondary_class_id' => $class->id, 'student_id' => $student->id, 'start_date' => $from->toDateString()]);

        return null;
    }

    public static function stop(SecondaryEnrolment $e): void
    {
        if ($e->start_date->gt(today())) {
            $e->delete();
        } else {
            $e->update(['end_date' => today()->toDateString()]);
        }
    }

    private function validated(Request $request, ?SecondaryClass $class = null): array
    {
        $data = $request->validate([
            'level' => ['required', Rule::in(array_keys(SecondaryClass::LEVELS))],
            'subject' => ['required', 'string', 'max:100'],
            'teacher_id' => ['required', Rule::exists('users', 'id')->where('role', 'teacher')],
            'day' => ['required', 'integer', 'between:1,7'],
            'start_time' => ['required', 'date_format:H:i'],
            'capacity' => ['required', 'integer', 'min:1', 'max:50'],
            'monthly_fee' => ['required', 'numeric', 'min:0', 'max:100000'],
            'commission_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'is_active' => ['nullable', 'boolean'],
            'student_ids' => ['nullable', 'array'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ], [], ['teacher_id' => __('Teacher'), 'capacity' => __('Seats'), 'commission_percent' => __('Commission')]);

        return ['subject' => trim($data['subject']), 'end_time' => SecondaryClass::endOf($data['start_time']), 'is_active' => $request->boolean('is_active', ! $class)] + $data;
    }

    private function teachers()
    {
        return User::teachers()->working()->orderBy('name')->get(['id', 'name']);
    }

    private function ready(): void
    {
        abort_unless(SecondaryClass::ready(), 404);
    }
}
