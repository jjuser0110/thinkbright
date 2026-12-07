<?php

namespace App\Http\Controllers;

use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\User;
use App\Notifications\OneToOneAssigned;
use App\Support\ClassClash;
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
        ])->filter(fn ($l) => $l->classes > 0 || $l->teacher->max_one_to_one !== null)->sortByDesc('classes')->values();

        return view('one_to_one.index', [
            'load' => $load,
            'classes' => $classes,
            'teachers' => $this->teachers(),
            'teacherId' => $teacherId,
            'status' => $status,
        ]);
    }

    public function create(Request $request)
    {
        return view('one_to_one.form', $this->formData(new OneToOneClass([
            // From the student's page: that student is already chosen.
            'student_id' => $request->integer('student_id') ?: null,
            'start_date' => now()->startOfMonth(),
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

        return redirect()->route('one_to_one.index')->with('success', count($days) > 1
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
        ClassClash::stopUnlessConfirmed($request, $this->clashes($data, $one_to_one));
        $one_to_one->fill($data);
        $notifyTeacher = $one_to_one->isDirty(['teacher_id', 'day', 'start_time', 'end_time', 'student_id']);
        $teacherChanged = $one_to_one->isDirty('teacher_id');
        $one_to_one->save();

        if ($notifyTeacher && $one_to_one->is_active) {
            $one_to_one->teacher->notify(new OneToOneAssigned($one_to_one, updated: ! $teacherChanged));
        }

        return redirect()->route('one_to_one.index')->with('success', __('1-to-1 class saved.'));
    }

    public function destroy(OneToOneClass $one_to_one)
    {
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
        // The teacher's weekly limit of 1-to-1 classes (set on the teacher's profile).
        if ($teacher && $teacher->max_one_to_one !== null) {
            $have = OneToOneClass::allBranches()->where('teacher_id', $teacher->id)->currentlyActive()
                ->when($class?->exists, fn ($q) => $q->whereKeyNot($class->id))->count();
            $adding = count($days ?? [1]);
            if ($have + $adding > $teacher->max_one_to_one) {
                $lines[] = __(':name: already has :have 1-to-1 class(es) a week, the most is :max. This makes :total.', [
                    'name' => $teacher->name, 'have' => $have, 'max' => $teacher->max_one_to_one, 'total' => $have + $adding,
                ]);
            }
        }
        $student = Student::allBranches()->find($data['student_id']);
        foreach (ClassClash::forStudent($student?->id, ...$args) as $line) {
            $lines[] = $student->name.': '.$line;
        }

        return $lines;
    }

    private function teachers()
    {
        return User::whereIn('role', ['teacher', 'admin'])->where('is_active', 1)->orderBy('name')->get(['id', 'name', 'max_one_to_one']);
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
