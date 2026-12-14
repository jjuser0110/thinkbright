<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\Setting;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\User;
use App\Support\ClassClash;
use Illuminate\Support\Facades\DB;
use App\Support\ParentLogin;
use Illuminate\Http\Request;

class StudentController extends Controller
{
    /** All students, with what each takes and pays; tiles on top count and filter by service. */
    public function index(Request $request)
    {
        $student = Student::with(['school', 'branch', 'oneToOneClasses' => fn ($q) => $q->currentlyActive()])->orderByDesc('is_active')->orderBy('name')->get()
            ->each(fn ($s) => $s->charges = $s->monthlyCharges());
        $active = $student->where('is_active', true);
        $service = in_array($request->query('service'), ['daycare', 'bath_lunch', 'transport', 'one_to_one'], true) ? $request->query('service') : null;

        return view('student.index', [
            'student' => $service ? $active->filter(fn ($s) => $service === 'one_to_one' ? $s->oneToOneClasses->isNotEmpty() : $s->{$service}) : $student,
            'service' => $service,
            'totals' => [
                'students' => $active->count(),
                'inactive' => $student->count() - $active->count(),
                'daycare' => $active->where('daycare', true)->count(),
                'bath_lunch' => $active->where('bath_lunch', true)->count(),
                'transport' => $active->where('transport', true)->count(),
                'one_to_one' => $active->filter(fn ($s) => $s->oneToOneClasses->isNotEmpty())->count(),
                'amount' => $active->sum(fn ($s) => $s->charges['total']),
            ],
        ]);
    }

    /** Quick switch on the Students list: Daycare, Bath & Lunch or Transport on / off (custom amounts kept). */
    public function toggleService(Request $request, Student $student)
    {
        $service = $request->validate(['service' => ['required', 'in:daycare,bath_lunch,transport']])['service'];
        $student->{$service} = ! $student->{$service};
        $student->save();
        \App\Support\BillRefresh::student($student);

        return back()->with('success', __(':name: :service :state.', ['name' => $student->name,
            'service' => __(['daycare' => 'Daycare', 'bath_lunch' => 'Bath & lunch', 'transport' => 'Transport'][$service]),
            'state' => $student->{$service} ? __('on') : __('off')]));
    }

    public function create()
    {
        return view('student.create', $this->formData());
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $classes = $this->newClasses($request, null);
        $student = DB::transaction(function () use ($data, $classes, $request) {
            $student = Student::create($data);
            $this->saveClasses($student, $classes, $request);

            return $student;
        });

        return $this->saved($student, count($classes));
    }

    /** Everything about one student on one page: details, classes, attendance and bills. */
    /** Print-friendly weekly timetable of one student. */
    public function timetable(Request $request, Student $student)
    {
        $monday = \App\Support\WeekTimetable::monday($request->query('week'));

        return view('student.timetable', ['student' => $student, 'week' => \App\Support\StudentTimetable::week($student, $monday),
            'back' => route('student.show', $student), 'weekStart' => $monday]);
    }

    public function show(Student $student)
    {
        $student->load(['school', 'branch']);
        $since = today()->subMonths(3)->startOfDay();
        $attendance = \App\Models\ClassAttendance::with('attendable')->where('student_id', $student->id)
            ->whereDate('date', '>=', $since)->orderByDesc('date')->get();
        $counts = $attendance->countBy('status');
        $bills = \App\Models\Account::with(['month', 'branch'])->where('student_id', $student->id)->get()
            ->sortByDesc(fn ($a) => sprintf('%04d%02d', $a->month?->year, $a->month?->month))->values();

        return view('student.show', [
            'student' => $student,
            'charges' => $student->monthlyCharges(),
            'oneToOne' => $student->oneToOneClasses()->allBranches()->with('teacher')->orderByDesc('start_date')->get(),
            'since' => $since,
            'comments' => ($comments = \App\Models\StudentComment::forStudent($student->id, request()->boolean('older_comments')))[0],
            'olderComments' => $comments[1],
            'attendanceCounts' => $counts,
            'attendanceRate' => \App\Models\ClassAttendance::rateOf($counts),
            'missed' => $attendance->whereIn('status', ['absent', 'leave', 'cancelled'])->take(10),
            'bills' => $bills,
            'unpaid' => $bills->filter(fn ($b) => ! $b->paid && $b->total > 0)->sum('total'),
            'leaves' => \App\Models\StudentLeave::allBranches()->with('appliedBy')->where('student_id', $student->id)
                ->whereDate('end_date', '>=', today()->subYear())->orderByDesc('start_date')->get(),
            'transfers' => \App\Models\BranchTransfer::with(['fromBranch', 'toBranch'])
                ->where('transferable_type', $student->getMorphClass())->where('transferable_id', $student->id)->latest()->get(),
        ]);
    }

    public function edit(Student $student)
    {
        return view('student.create', $this->formData() + ['student' => $student]);
    }

    public function update(Request $request, Student $student)
    {
        $data = $this->validated($request);
        $classes = $this->newClasses($request, $student);
        DB::transaction(function () use ($student, $data, $classes, $request) {
            $student->update($data);
            $this->saveClasses($student, $classes, $request);
        });

        return $this->saved($student, count($classes));
    }

    /**
     * After saving: make parent logins for new parent phones and show them once, then go to
     * the student's page (everything about the student in one place).
     */
    private function saved(Student $student, int $newClasses = 0)
    {
        \App\Support\BillRefresh::student($student->fresh());
        [$logins, $warnings] = ParentLogin::forNewPhones($student);
        $message = $newClasses ? __('Student saved with :count new 1-to-1 class(es).', ['count' => $newClasses]) : __('Student saved.');
        $redirect = redirect()->route('student.show', $student)->with('success', $message);
        if ($logins) {
            $redirect->with('parent_logins', $logins);
        }

        return $warnings ? $redirect->with('error', __('Parent login not made').': '.implode(' ', $warnings)) : $redirect;
    }

    /**
     * New 1-to-1 classes typed in the student form: one class per ticked day, 1h30 long,
     * default fee and commission when left empty. Stops the save on a time clash unless
     * "Save anyway" is ticked. Empty rows are skipped.
     */
    private function newClasses(Request $request, ?Student $student): array
    {
        $rows = collect($request->input('new_classes', []))
            ->filter(fn ($r) => is_array($r) && (filled($r['subject'] ?? null) || filled($r['teacher_id'] ?? null)));
        if ($rows->isEmpty()) {
            return [];
        }
        $request->validate([
            'new_classes.*.subject' => ['required_with:new_classes.*.teacher_id', 'nullable', 'string', 'max:100'],
            'new_classes.*.teacher_id' => ['required_with:new_classes.*.subject', 'nullable', 'exists:users,id'],
            'new_classes.*.days' => ['required_with:new_classes.*.subject', 'array'],
            'new_classes.*.days.*' => ['integer', 'between:1,7'],
            'new_classes.*.start_time' => ['required_with:new_classes.*.subject', 'nullable', 'date_format:H:i'],
            'new_classes.*.start_date' => ['required_with:new_classes.*.subject', 'nullable', 'date'],
            'new_classes.*.monthly_fee' => ['nullable', 'numeric', 'min:0'],
            'new_classes.*.commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [], ['new_classes.*.days' => __('Days')]);

        $classes = [];
        $clashes = [];
        foreach ($rows as $r) {
            $start = $r['start_time'];
            $end = \Carbon\Carbon::createFromFormat('H:i', $start)->addMinutes(90)->format('H:i');
            $days = array_values(array_unique(array_map('intval', $r['days'])));
            $teacher = User::allBranches()->find($r['teacher_id']);
            foreach (ClassClash::forTeacher($teacher->id, $days, $start, $end) as $line) {
                $clashes[] = $teacher->name.': '.$line;
            }
            foreach (ClassClash::forStudent($student?->id, $days, $start, $end) as $line) {
                $clashes[] = $student->name.': '.$line;
            }
            foreach ($days as $day) {
                $classes[] = ['teacher_id' => $teacher->id, 'subject' => $r['subject'], 'day' => $day, 'start_time' => $start, 'end_time' => $end,
                    'monthly_fee' => filled($r['monthly_fee'] ?? null) ? $r['monthly_fee'] : Setting::oneToOneFee(),
                    'commission_percent' => filled($r['commission_percent'] ?? null) ? $r['commission_percent'] : 50,
                    'start_date' => $r['start_date'], 'is_active' => true];
            }
        }
        ClassClash::stopUnlessConfirmed($request, $clashes);

        return $classes;
    }

    /** Create the new classes (teacher is told) and stop the ticked ones from today. */
    private function saveClasses(Student $student, array $classes, Request $request): void
    {
        foreach ($classes as $data) {
            $class = OneToOneClass::create(['student_id' => $student->id] + $data);
            $class->teacher?->notify(new \App\Notifications\OneToOneAssigned($class));
        }
        $stop = array_map('intval', (array) $request->input('stop_classes', []));
        if ($stop) {
            $student->oneToOneClasses()->whereIn('id', $stop)->get()
                ->each(fn ($c) => $c->update(['end_date' => today()->max($c->start_date)->toDateString()]));
        }
    }

    public function destroy(Student $student)
    {
        $student->delete();

        return redirect()->route('student.index')->with('success', __('Student deleted.'));
    }

    private function formData(): array
    {
        return [
            'teachers' => User::whereIn('role', ['teacher', 'admin'])->where('is_active', 1)->orderBy('name')->get(['id', 'name']),
            'defaultOneToOneFee' => Setting::oneToOneFee(),
            'oneToOneLessons' => Setting::oneToOneLessons(),
            'school' => School::orderBy('name')->get(),
            'defaultDaycareFee' => Setting::daycareFee(),
            'defaultBathLunchFee' => Setting::bathLunchFee(),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'c_name' => ['nullable', 'string', 'max:255'],
            'dob' => ['nullable', 'date'],
            'ic' => ['nullable', 'string', 'max:50'],
            'deposit' => ['nullable', 'numeric', 'min:0'],
            'school_id' => ['nullable', 'exists:schools,id'],
            'level' => ['nullable', 'integer', 'min:0', 'max:20'],
            'class' => ['nullable', 'string', 'max:50'],
            'parent_name' => ['nullable', 'string', 'max:255'],
            'parent_relation' => ['nullable', 'string', 'max:50'],
            'parent_contact' => ['nullable', 'string', 'max:50'],
            'parent_name_2' => ['nullable', 'string', 'max:255'],
            'parent_relation_2' => ['nullable', 'string', 'max:50'],
            'parent_contact_2' => ['nullable', 'string', 'max:50'],
            'is_active' => ['required', 'boolean'],
            'daycare_fee' => ['nullable', 'numeric', 'min:0'],
            'bath_lunch_fee' => ['nullable', 'numeric', 'min:0'],
            'transport_fee' => ['nullable', 'numeric', 'min:0'],
            'lunch_days' => ['nullable', 'array'],
            'lunch_days.*' => ['integer', 'between:1,5'],
        ]);

        // Lunch days: all five (or none ticked) = every weekday, saved as empty.
        $lunchDays = collect($data['lunch_days'] ?? [])->map(fn ($d) => (int) $d)->unique()->sort()->values()->all();
        $data['lunch_days'] = count($lunchDays) === 0 || count($lunchDays) === 5 ? null : $lunchDays;

        // Unticked checkboxes are not submitted at all.
        foreach (['daycare', 'bath_lunch', 'transport'] as $service) {
            $data[$service] = $request->boolean($service);
        }

        return $data;
    }
}
