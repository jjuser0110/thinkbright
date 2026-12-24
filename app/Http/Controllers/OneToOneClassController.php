<?php

namespace App\Http\Controllers;

use App\Models\ClassTermChange;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\User;
use App\Notifications\OneToOneAssigned;
use App\Support\ClassClash;
use App\Support\ClassSessions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OneToOneClassController extends Controller
{
    public function index(Request $request)
    {
        $teacherId = $request->integer('teacher_id') ?: null;
        $status = $request->input('status', 'active');

        $classes = OneToOneClass::with(['student', 'teacher'])
            ->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId))
            ->when($status === 'active', fn ($q) => $q->currentlyActive())
            ->when($status === 'ended', fn ($q) => $q->where(fn ($w) => $w->where('is_active', false)->orWhereDate('end_date', '<', now())))
            ->orderBy('day')->orderBy('start_time')
            ->get();

        // How many 1-to-1 classes a week each teacher has now, and how many students.
        $running = OneToOneClass::currentlyActive()->get(['teacher_id', 'student_id']);
        $load = $this->teachers()->map(fn ($t) => (object) [
            'teacher' => $t,
            'classes' => $running->where('teacher_id', $t->id)->count(),
            'students' => $running->where('teacher_id', $t->id)->pluck('student_id')->unique()->count(),
        ])->filter(fn ($l) => $l->classes > 0)->sortByDesc('classes')->values();

        return view('one_to_one.index', [
            'load' => $load,
            'classes' => $classes,
            'teachers' => $this->teachers(),
            'teacherId' => $teacherId,
            'status' => $status,
        ]);
    }

    /**
     * JSON for the "pick on calendar" grid: times already taken by the teacher (any student) and by the student
     * (any teacher). Weekly mode lists the classes running on or after `from`; with `week=1` it lists the real
     * lessons of the 7 days from `from` (Monday): classes, scheduled make-ups and the teacher's leave, each with its date.
     */
    /** Weekly secondary class times of the teacher (or every teacher with $all) and of the student, as busy rows. */
    public static function secondaryBusy(int $teacher, int $student, bool $all, \Carbon\Carbon $from, int $except = 0): array
    {
        if (! \App\Models\SecondaryClass::ready()) {
            return [];
        }
        $mineIds = $student ? \App\Models\SecondaryEnrolment::allBranches()->where('student_id', $student)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $from))->pluck('secondary_class_id')->all() : [];
        $classes = \App\Models\SecondaryClass::with('teacher')->running($from)->when($except, fn ($q) => $q->whereKeyNot($except))
            ->when(! $all, fn ($q) => $q->where(fn ($w) => $w->where('teacher_id', $teacher ?: -1)->orWhereIn('id', $mineIds ?: [-1])))->get();

        return $classes->map(fn ($c) => ['day' => (int) $c->day, 'start' => substr($c->start_time, 0, 5), 'end' => substr($c->end_time, 0, 5),
            'who' => in_array($c->id, $mineIds) ? 'student' : 'teacher', 'label' => $c->subject.' ('.__('Secondary').') · '.$c->teacher?->name, 'teacher_id' => (int) $c->teacher_id])->values()->all();
    }

    public function busy(Request $request)
    {
        $data = $request->validate([
            'teacher_id' => ['nullable', 'integer'],
            'student_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'except' => ['nullable', 'integer'],
            'except_makeup' => ['nullable', 'integer'],
            'week' => ['nullable', 'boolean'],
            'all' => ['nullable', 'boolean'],
            'except_secondary' => ['nullable', 'integer'],
        ]);
        $teacher = (int) ($data['teacher_id'] ?? 0);
        $student = (int) ($data['student_id'] ?? 0);
        $from = \Carbon\Carbon::parse($data['from'] ?? today())->startOfDay();
        $mine = fn ($teacherId) => (int) $teacherId === $teacher ? 'teacher' : 'student';
        $row = fn ($day, $start, $end, $who, $label, $date = null) => array_filter([
            'day' => (int) $day, 'start' => substr($start, 0, 5), 'end' => substr($end, 0, 5), 'who' => $who, 'label' => $label, 'date' => $date,
        ], fn ($v) => $v !== null);

        $classes = OneToOneClass::with(['student', 'teacher'])->where('is_active', true)
            ->when($data['except'] ?? null, fn ($q, $id) => $q->whereKeyNot($id))
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $from))
            ->where(fn ($q) => $q->where('teacher_id', $teacher)->orWhere('student_id', $student))
            ->get();
        // Secondary (group) classes keep their teacher and students busy too.
        $secondary = self::secondaryBusy($teacher, $student, (bool) ($data['all'] ?? false), $from, (int) ($data['except_secondary'] ?? 0));
        $label = fn (OneToOneClass $c) => $c->subject.' · '.($mine($c->teacher_id) === 'teacher' ? $c->student?->name : $c->teacher?->name);

        // No teacher chosen yet: every teacher's weekly classes (to count who is free), the student's own in yellow.
        $all = (bool) ($data['all'] ?? false);
        if ($all && ! ($data['week'] ?? false)) {
            $rows = OneToOneClass::with(['student', 'teacher'])->where('is_active', true)
                ->when($data['except'] ?? null, fn ($q, $id) => $q->whereKeyNot($id))
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $from))->get();

            return response()->json($rows->map(fn ($c) => $row($c->day, $c->start_time, $c->end_time,
                (int) $c->student_id === $student ? 'student' : 'teacher', $c->subject.' · '.$c->teacher?->name) + ['teacher_id' => (int) $c->teacher_id])->values()->concat($secondary)->values());
        }

        if (! ($data['week'] ?? false)) {
            return response()->json($classes->map(fn ($c) => $row($c->day, $c->start_time, $c->end_time, $mine($c->teacher_id), $label($c)))->values()->concat($secondary)->values());
        }

        // Week of real dates. With all=1 (no teacher chosen) every teacher is listed, each row tagged with teacher_id.
        if ($all) {
            $classes = OneToOneClass::with(['student', 'teacher'])->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $from))->get();
            $mine = fn ($teacherId, $studentId = null) => (int) $studentId === $student ? 'student' : 'teacher';
            $label = fn (OneToOneClass $c) => $c->subject.' · '.$c->teacher?->name;
        }
        $out = [];
        for ($i = 0; $i < 7; $i++) {
            $date = $from->copy()->addDays($i);
            foreach ($classes as $c) {
                if ((int) $c->day === $date->dayOfWeekIso && $c->start_date && $c->start_date->lte($date) && (! $c->end_date || $c->end_date->gte($date))) {
                    $out[] = $row($c->day, $c->start_time, $c->end_time, $mine($c->teacher_id, $c->student_id), $label($c), $date->toDateString()) + ['teacher_id' => (int) $c->teacher_id];
                }
            }
        }
        $makeups = \App\Models\MakeupLesson::with(['student', 'teacher', 'oneToOneClass'])->where('status', 'scheduled')
            ->when($data['except_makeup'] ?? null, fn ($q, $id) => $q->whereKeyNot($id))
            ->whereBetween('makeup_date', [$from->toDateString(), $from->copy()->addDays(6)->toDateString()])
            ->when(! $all, fn ($q) => $q->where(fn ($q) => $q->where('teacher_id', $teacher)->orWhere('student_id', $student)))->get();
        foreach ($makeups as $m) {
            $who = $mine($m->teacher_id, $m->student_id);
            $out[] = $row($m->makeup_date->dayOfWeekIso, $m->start_time, $m->end_time, $who,
                __('Make-up').' '.$m->oneToOneClass?->subject.' · '.($who === 'teacher' && ! $all ? $m->student?->name : $m->teacher?->name), $m->makeup_date->toDateString()) + ['teacher_id' => (int) $m->teacher_id];
        }
        foreach ($secondary as $r) {
            $date = $from->copy()->addDays(($r['day'] - $from->dayOfWeekIso + 7) % 7);
            $out[] = $r + ['date' => $date->toDateString()];
        }
        $leaves = \App\Models\LeaveApplication::when(! $all, fn ($q) => $q->where('user_id', $teacher))->where('status', 'approved')
            ->whereDate('start_date', '<=', $from->copy()->addDays(6))->whereDate('end_date', '>=', $from)->get();
        foreach ($leaves as $l) {
            for ($d = $from->copy(); $d->lte($from->copy()->addDays(6)); $d->addDay()) {
                if ($d->betweenIncluded($l->start_date, $l->end_date)) {
                    $out[] = $row($d->dayOfWeekIso, $l->half === 'pm' ? \App\Models\LeaveApplication::NOON_ENDS : '00:00', $l->half === 'am' ? \App\Models\LeaveApplication::NOON_ENDS : '23:59', $all ? 'teacher' : 'leave', __('On leave'), $d->toDateString()) + ['teacher_id' => (int) $l->user_id];
                }
            }
        }

        return response()->json($out);
    }

    public function create(Request $request)
    {
        return view('one_to_one.form', $this->formData(new OneToOneClass([
            // From the student's page: that student is already chosen.
            'student_id' => $request->integer('student_id') ?: null,
            'start_date' => now()->startOfMonth(),
            // Fee Setting: used unless changed here.
            'monthly_fee' => \App\Models\Setting::oneToOneFee(),
            'commission_percent' => \App\Models\Setting::oneToOneCommission(),
            'is_active' => true,
        ])));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        // A new class can be on several days a week: one class is saved for each ticked day.
        $days = $request->validate([
            'days' => ['nullable', 'array', 'min:1'],
            'days.*' => ['integer', Rule::in(array_keys(OneToOneClass::DAYS))],
        ])['days'] ?? [$data['day']];
        $days = array_values(array_unique(array_map('intval', $days)));
        sort($days);
        ClassClash::stopUnlessConfirmed($request, $this->clashes($data, null, $days));
        foreach ($days as $day) {
            $class = OneToOneClass::create(['day' => $day] + $data);
            $class->teacher->notify(new OneToOneAssigned($class));
        }

        $back = (string) $request->input('back');   // e.g. back to the student's page it was added from

        return redirect(str_starts_with($back, url('/')) ? $back : route('one_to_one.index'))->with('success', count($days) > 1
            ? __('1-to-1 class saved: :count times a week.', ['count' => count($days)])
            : __('1-to-1 class saved.'));
    }

    public function edit(OneToOneClass $one_to_one)
    {
        return view('one_to_one.form', $this->formData($one_to_one));
    }

    public function update(Request $request, OneToOneClass $one_to_one)
    {
        $data = $this->validated($request);
        $one_to_one->changeFrom = $request->validate(['change_from' => ['nullable', 'date', 'before_or_equal:tomorrow']])['change_from'] ?? null;
        ClassClash::stopUnlessConfirmed($request, $this->clashes($data, $one_to_one));
        $one_to_one->fill($data);
        ClassSessions::stopSwitchOffMidMonth($one_to_one);
        $notifyTeacher = $one_to_one->isDirty(['teacher_id', 'day', 'start_time', 'end_time', 'student_id']);
        $teacherChanged = $one_to_one->isDirty('teacher_id');
        $one_to_one->save();

        if ($notifyTeacher && $one_to_one->is_active) {
            $one_to_one->teacher->notify(new OneToOneAssigned($one_to_one, updated: ! $teacherChanged));
        }

        $back = (string) $request->input('back');

        return redirect(str_starts_with($back, url('/')) ? $back : route('one_to_one.index'))->with('success', __('1-to-1 class saved.'));
    }

    public function destroy(OneToOneClass $one_to_one)
    {
        if (ClassTermChange::hasTaughtLessons($one_to_one)) {
            return back()->with('error', __('This class has lessons already taught, so it cannot be deleted: the teacher would lose the commission. Set an end date instead.'));
        }
        $one_to_one->delete();

        return redirect()->route('one_to_one.index')->with('success', __('1-to-1 class deleted.'));
    }

    /** Time clashes for the teacher and the student (only for a class that is active and not over). */
    private function clashes(array $data, ?OneToOneClass $class = null, ?array $days = null): array
    {
        $over = ! empty($data['end_date']) && $data['end_date'] < today()->toDateString();
        if (! $data['is_active'] || $over) {
            return [];
        }
        $lines = [];
        $args = [$days ?? [(int) $data['day']], $data['start_time'], $data['end_time'], $class];
        $teacher = User::allBranches()->find($data['teacher_id']);
        foreach (ClassClash::forTeacher($teacher?->id, ...$args) as $line) {
            $lines[] = $teacher->name.': '.$line;
        }
        $student = Student::allBranches()->find($data['student_id']);
        foreach (ClassClash::forStudent($student?->id, ...$args) as $line) {
            $lines[] = $student->name.': '.$line;
        }

        return $lines;
    }

    private function teachers()
    {
        return User::teachers()->where('is_active', 1)->orderBy('name')->get(['id', 'name']);
    }

    private function formData(OneToOneClass $class): array
    {
        return [
            'class' => $class,
            'lessons' => \App\Models\Setting::oneToOneLessons(),
            'teachers' => $this->teachers(),
            'students' => Student::active()->orderBy('name')->get(['id', 'name', 'c_name']),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'teacher_id' => ['required', 'exists:users,id'],
            'subject' => ['required', 'string', 'max:100'],
            'day' => [$request->filled('days') ? 'nullable' : 'required', 'integer', Rule::in(array_keys(OneToOneClass::DAYS))],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'monthly_fee' => ['required', 'numeric', 'min:0'],
            'commission_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $data['day'] = $data['day'] ?? (int) collect($request->input('days'))->first();

        return $data;
    }
}
