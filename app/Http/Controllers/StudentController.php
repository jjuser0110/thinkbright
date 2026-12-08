<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Models\Setting;
use App\Models\Student;
use App\Support\ParentLogin;
use Illuminate\Http\Request;

class StudentController extends Controller
{
    public function index()
    {
        $student = Student::with(['school', 'branch'])->orderByDesc('is_active')->orderBy('name')->get();

        return view('student.index')->with('student', $student);
    }

    public function create()
    {
        return view('student.create', $this->formData());
    }

    public function store(Request $request)
    {
        $student = Student::create($this->validated($request));

        return $this->saved($student);
    }

    /** Everything about one student on one page: details, classes, attendance and bills. */
    /** Print-friendly weekly timetable of one student. */
    public function timetable(Student $student)
    {
        return view('student.timetable', ['student' => $student, 'week' => \App\Support\StudentTimetable::week($student),
            'back' => route('student.show', $student)]);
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
        $student->update($this->validated($request));

        return $this->saved($student);
    }

    /** Make parent logins for new parent phones; show them on the student page once. */
    private function saved(Student $student)
    {
        [$logins, $warnings] = ParentLogin::forNewPhones($student);
        if (! $logins && ! $warnings) {
            return redirect()->route('student.index')->with('success', __('Student saved.'));
        }
        $redirect = redirect()->route('student.show', $student)->with('success', __('Student saved.'))->with('parent_logins', $logins);

        return $warnings ? $redirect->with('error', __('Parent login not made').': '.implode(' ', $warnings)) : $redirect;
    }

    public function destroy(Student $student)
    {
        $student->delete();

        return redirect()->route('student.index')->with('success', __('Student deleted.'));
    }

    private function formData(): array
    {
        return [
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
        ]);

        // Unticked checkboxes are not submitted at all.
        foreach (['daycare', 'bath_lunch', 'transport'] as $service) {
            $data[$service] = $request->boolean($service);
        }

        return $data;
    }
}
