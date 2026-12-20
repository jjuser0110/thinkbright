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
        $service = in_array($request->query('service'), ['daycare', 'bath_lunch', 'bath', 'lunch', 'tea_break', 'transport', 'one_to_one'], true) ? $request->query('service') : null;

        return view('student.index', [
            'student' => $service ? $active->filter(fn ($s) => $service === 'one_to_one' ? $s->oneToOneClasses->isNotEmpty() : $s->takes($service)) : $student,
            'service' => $service,
            'totals' => [
                'students' => $active->count(),
                'inactive' => $student->count() - $active->count(),
                'daycare' => $active->where('daycare', true)->count(),
                // Bath and lunch: also those with Bath & Lunch.
                'bath' => $active->filter(fn ($s) => $s->takes('bath'))->count(),
                'lunch' => $active->filter(fn ($s) => $s->takes('lunch'))->count(),
                'tea_break' => $active->filter(fn ($s) => $s->takes('tea_break'))->count(),
                'transport' => $active->where('transport', true)->count(),
                'one_to_one' => $active->filter(fn ($s) => $s->oneToOneClasses->isNotEmpty())->count(),
                'amount' => $active->sum(fn ($s) => $s->charges['total']),
            ],
        ]);
    }

    /** Quick switch on the Students list: a service on / off (custom amounts kept). */
    public function toggleService(Request $request, Student $student)
    {
        $names = ['daycare' => __('Daycare')] + Student::foodServices() + ['transport' => __('Transport')];
        $service = $request->validate(['service' => ['required', 'in:'.implode(',', array_keys($names))]])['service'];
        $student->{$service} = ! $student->{$service};
        if ($student->feeMissing($service)) {
            return redirect()->route('student.edit', $student)->with('error', __('Tick :service here and type the price.', ['service' => $names[$service]]));
        }
        $student->save();
        \App\Support\BillRefresh::student($student);

        return back()->with('success', __(':name: :service :state.', ['name' => $student->name,
            'service' => $names[$service],
            'state' => $student->{$service} ? __('on') : __('off')]));
    }

    public function create()
    {
        return view('student.create', $this->formData());
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $typed = $this->parentLogins($request, null);
        $classes = $this->newClasses($request, null);
        $student = DB::transaction(function () use ($data, $classes, $request) {
            $student = Student::create($this->withSchool($data));
            $this->saveClasses($student, $classes, $request);

            return $student;
        });

        return $this->saved($student, count($classes), $typed);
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
            'results' => \App\Models\StudentResult::ready() ? \App\Models\StudentResult::of($student->id) : null,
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
        $typed = $this->parentLogins($request, $student);
        $classes = $this->newClasses($request, $student);
        DB::transaction(function () use ($student, $data, $classes, $request) {
            $student->update($this->withSchool($data));
            $this->saveClasses($student, $classes, $request);
        });

        return $this->saved($student, count($classes), $typed);
    }

    /**
     * After saving: make parent logins for new parent phones and show them once, then go to
     * the student's page (everything about the student in one place).
     */
    private function saved(Student $student, int $newClasses = 0, array $typed = [])
    {
        \App\Support\BillRefresh::student($student->fresh());
        [$logins, $warnings] = ParentLogin::forNewPhones($student, $typed);
        $message = $newClasses ? __('Student saved with :count new 1-to-1 class(es).', ['count' => $newClasses]) : __('Student saved.');
        $redirect = redirect()->route('student.show', $student)->with('success', $message);
        if ($logins) {
            $redirect->with('parent_logins', $logins);
        }

        return $warnings ? $redirect->with('error', __('Parent login not made').': '.implode(' ', $warnings)) : $redirect;
    }

    /** Username and password typed for parent 1 and 2: ['1' => [username, password], '2' => [...]] (see ParentLogin). */
    private function parentLogins(Request $request, ?Student $student): array
    {
        $typed = $rules = [];
        foreach (['1' => '', '2' => '_2'] as $which => $sfx) {
            $phone = $request->input('parent_contact'.$sfx);
            $digits = User::phoneUsername($phone);
            $same = $sfx !== '' && $digits === User::phoneUsername($request->input('parent_contact'));
            if (strlen($digits) < 9 || $same) {
                continue;   // no login is made
            }
            $login = ParentLogin::ofPhone($phone);
            if ($login && ! $student?->parents()->whereKey($login->id)->exists()) {
                continue;   // a brother's or sister's parent: linked to that login as it is
            }
            $rules['parent_username'.$sfx] = ['nullable', 'string', 'max:50', 'alpha_dash', \Illuminate\Validation\Rule::unique('users', 'username')->ignore($login?->id),
                ...$sfx !== '' ? ['different:parent_username'] : []];
            $rules['parent_password'.$sfx] = ['nullable', 'string', 'min:6', 'max:100'];
            $typed[$which] = [$request->input('parent_username'.$sfx), $request->input('parent_password'.$sfx)];
        }
        $request->validate($rules, [
            'parent_username.unique' => __('This username is already used.'), 'parent_username_2.unique' => __('This username is already used.'),
            'parent_username_2.different' => __('This username is already used.'),
        ], ['parent_username' => __('Username'), 'parent_username_2' => __('Username'), 'parent_password' => __('Password'), 'parent_password_2' => __('Password')]);

        return $typed;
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
                    'commission_percent' => filled($r['commission_percent'] ?? null) ? $r['commission_percent'] : Setting::oneToOneCommission(),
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

    private function formData(): array
    {
        return [
            'teachers' => User::teachers()->where('is_active', 1)->orderBy('name')->get(['id', 'name']),
            'defaultOneToOneFee' => Setting::oneToOneFee(),
            'oneToOneLessons' => Setting::oneToOneLessons(),
            'school' => School::orderBy('name')->get(),
            'defaultDaycareFee' => Setting::daycareFee(),
            'defaultBathLunchFee' => Setting::bathLunchFee(),
        ];
    }

    /**
     * "+ New school": a school typed on the student form is added by name only. A name that is in the list already is used, not added twice.
     */
    private function withSchool(array $data): array
    {
        $name = \Illuminate\Support\Str::squish($data['new_school'] ?? '');
        unset($data['new_school']);
        if ($name !== '') {
            $data['school_id'] = School::firstOrCreate(['name' => $name])->id;
        }

        return $data;
    }

    private function validated(Request $request): array
    {
        $services = ['daycare', ...array_keys(Student::foodServices()), 'transport'];
        $priced = array_intersect(Student::PRICED, $services);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'c_name' => ['nullable', 'string', 'max:255'],
            'dob' => ['nullable', 'date'],
            'ic' => ['nullable', 'string', 'max:50'],
            'deposit' => ['nullable', 'numeric', 'min:0'],
            'school_id' => ['nullable', 'exists:schools,id'],
            'new_school' => ['nullable', 'string', 'max:255'],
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
            // No default price: typed for each student who takes it.
            ...collect($priced)->mapWithKeys(fn ($k) => [$k.'_fee' => $request->boolean($k) ? ['required', 'numeric', 'gt:0'] : ['nullable', 'numeric', 'min:0']])->all(),
        ], collect($priced)->flatMap(fn ($k) => [$k.'_fee.required' => __('Type the price.'), $k.'_fee.gt' => __('Type the price.')])->all());

        // Bath & Lunch follows daycare (every Mon-Fri): no lunch days to pick any more.
        $data['lunch_days'] = null;

        // Unticked checkboxes are not submitted at all.
        foreach ($services as $service) {
            $data[$service] = $request->boolean($service);
        }

        return $data;
    }
}
