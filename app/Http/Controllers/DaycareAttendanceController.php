<?php

namespace App\Http\Controllers;

use App\Models\DaycareAttendance;
use App\Models\Student;
use App\Support\ClassSessions;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Daily daycare attendance. Daycare and bath & lunch are billed by the days present. */
class DaycareAttendanceController extends Controller
{
    /** Mark one day: every active daycare student of the branch. */
    public function index(Request $request)
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = Carbon::parse($request->input('date', today()->toDateString()))->startOfDay();
        if ($date->isFuture()) {
            $date = today();
        }

        $students = $this->students($date);
        $marks = DaycareAttendance::with('markedBy')->whereDate('date', $date)->get()->keyBy('student_id');

        return view('daycare_attendance.index', [
            'date' => $date,
            'closed' => ClassSessions::closedFor($request->user(), $date),
            'students' => $students,
            'marks' => $marks,
            'counts' => $marks->countBy('status'),
        ]);
    }

    public function save(Request $request, string $date)
    {
        $day = Carbon::parse($date)->startOfDay();
        abort_if($day->isFuture(), 422, __('You cannot take attendance for a future date.'));

        // These marks set the bill: like class attendance, a teacher changes the last days only.
        if (ClassSessions::closedFor($request->user(), $day)) {
            return redirect()->route('daycare_attendance.index', ['date' => $day->toDateString()])
                ->with('error', __('Attendance older than :n days can only be changed by the admin.', ['n' => ClassSessions::TEACHER_DAYS]));
        }

        $data = $request->validate([
            'status' => ['required', 'array'],
            'status.*' => ['nullable', Rule::in(array_keys(DaycareAttendance::STATUSES))],
            'note' => ['nullable', 'array'],
            'note.*' => ['nullable', 'string', 'max:255'],
        ]);
        // Only students the user can see (their own branch).
        $allowed = Student::whereIn('id', array_keys($data['status']))->pluck('id')->all();

        DB::transaction(function () use ($data, $allowed, $day, $request) {
            foreach ($data['status'] as $studentId => $status) {
                if (! in_array((int) $studentId, $allowed, true)) {
                    continue;
                }
                $keys = ['student_id' => (int) $studentId, 'date' => $day->toDateString()];
                if (! $status) {
                    DaycareAttendance::where($keys)->delete();
                    continue;
                }
                $row = DaycareAttendance::firstOrNew($keys);
                $row->fill(['status' => $status, 'note' => $data['note'][$studentId] ?? null, 'marked_by' => $request->user()->id]);
                $row->save();
            }
        });

        return redirect()->route('daycare_attendance.index', ['date' => $day->toDateString()])
            ->with('success', __('Daycare attendance saved for :date.', ['date' => $day->format('d M Y')]));
    }

    /** Admin: the whole month, one row per student, and the days present used for billing. */
    public function month(Request $request)
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = Carbon::parse(($request->input('month') ?: now()->format('Y-m')).'-01');
        $days = collect(range(1, $month->daysInMonth))->map(fn ($d) => $month->copy()->day($d));
        $marks = DaycareAttendance::whereYear('date', $month->year)->whereMonth('date', $month->month)->get()
            ->groupBy('student_id')->map(fn ($rows) => $rows->keyBy(fn ($r) => $r->date->day));
        $students = Student::with('branch')
            ->where(fn ($q) => $q->where(fn ($w) => self::takesDaycareService($w)->where('is_active', 1))->orWhereIn('id', $marks->keys()))
            ->orderBy('name')->get();

        return view('daycare_attendance.month', compact('month', 'days', 'marks', 'students'));
    }

    /**
     * Students billed by these marks: daycare, bath & lunch, bath, lunch, tea break or transport
     * (a day off comes off each of them on a later bill).
     */
    private static function takesDaycareService($query)
    {
        return $query->where(fn ($w) => $w->where('daycare', 1)->orWhere('bath_lunch', 1)->orWhere('bath', 1)
            ->orWhere('lunch', 1)->orWhere('tea_break', 1)->orWhere('transport', 1));
    }

    /** Active students who take a daycare service, plus anyone already marked that day. */
    private function students(Carbon $date)
    {
        $marked = DaycareAttendance::whereDate('date', $date)->pluck('student_id');

        return Student::with('branch')
            ->where(fn ($q) => $q->where(fn ($w) => self::takesDaycareService($w)->where('is_active', 1))->orWhereIn('id', $marked))
            ->orderBy('name')->get();
    }
}
