<?php

namespace App\Http\Controllers;

use App\Models\ClassAttendance;
use App\Models\ClassTermChange;
use App\Models\OneToOneClass;
use App\Models\User;
use App\Support\ClassSessions;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Attendance for 1-to-1 and secondary class sessions. */
class AttendanceController extends Controller
{
    /** Admin: sessions of the month (marked or not) and each student's attendance rate. */
    public function index(Request $request)
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'teacher_id' => ['nullable', 'integer']]);
        $month = Carbon::parse(($request->input('month') ?: now()->format('Y-m')).'-01');
        $teacherId = $request->integer('teacher_id') ?: null;
        if (! $request->user()->isAdmin()) {
            $teacherId = $request->user()->id; // a teacher: only their own classes
        }
        $show = $request->input('show') === 'all' ? 'all' : 'not_marked';   // opens on what is still to do
        // Two tabs: 1-to-1 (default) and Secondary.
        $type = $request->query('type') === 'secondary' && \App\Models\SecondaryClass::ready() ? 'secondary' : 'one-to-one';

        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth()->min(today());
        $classes = $this->classesOf($teacherId)->filter(fn ($c) => ClassSessions::typeOf($c) === $type)->values();
        $sessions = $to->gte($from) ? ClassSessions::between($classes, $from, $to) : collect();
        $sessions = $teacherId ? ClassSessions::ofTeacher($sessions, $teacherId) : $sessions;
        // Secondary make-ups: lessons moved / covered and the make-up days (a teacher: also lessons they cover).
        $sessions = $to->gte($from) ? \App\Models\SecondaryMakeup::adjust($sessions, $teacherId, $from, $to, $type) : $sessions;
        $marks = ClassSessions::marks($sessions);

        $rows = $sessions->map(function ($s) use ($marks) {
            $marked = $marks->get(ClassSessions::key(get_class($s['class']), $s['class']->id, $s['date']), collect());

            return $s + ['marked' => $marked, 'counts' => $marked->countBy('status')];
        });
        if ($type === 'one-to-one' && $to->gte($from)) {
            // 1-to-1 make-up and cover lessons (a teacher: also in other branches they help).
            $rows = \App\Models\MakeupLesson::addToAttendance($rows, $teacherId, $from, $to, ! $request->user()->isAdmin());
        }
        $notMarked = $rows->filter(fn ($r) => $r['marked']->isEmpty())->count();
        $all = $rows;   // the totals on top always count the whole month
        if ($show === 'not_marked') {
            $rows = $rows->filter(fn ($r) => $r['marked']->isEmpty());
        }

        $students = ClassAttendance::with('student')
            ->whereBetween('date', [$from->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->where('attendable_type', ClassSessions::TYPES[$type])
            ->when($teacherId, fn ($q) => $q->where(function ($w) use ($classes) {
                foreach ($classes->groupBy(fn ($c) => get_class($c)) as $type => $items) {
                    $w->orWhere(fn ($x) => $x->where('attendable_type', $type)->whereIn('attendable_id', $items->pluck('id')));
                }
            }))
            ->get()->groupBy('student_id')
            ->map(function ($marks) {
                $tally = ClassAttendance::tally($marks);

                return ['student' => $marks->first()->student, 'counts' => $marks->countBy('status'), 'marked' => $marks->count(),
                    'tally' => $tally, 'rate' => ClassAttendance::rate($tally['attended'], $tally['counted'])];
            })
            ->sortBy(fn ($r) => [$r['rate'] ?? 101, $r['student']?->name])->values();

        return view('attendance.index', [
            'month' => $month,
            'rows' => $rows->sortByDesc(fn ($r) => $r['date']->format('Y-m-d').' '.$r['class']->start_time)->values(),
            'all' => $all,
            'notMarked' => $notMarked,
            'students' => $students,
            'teachers' => User::teachers()->where('is_active', 1)->orderBy('name')->get(['id', 'name']),
            'teacherId' => $teacherId,
            'show' => $show,
            'type' => $type,
        ]);
    }

    public function take(Request $request, string $type, int $id, string $date)
    {
        [$class, $day] = $this->session($request, $type, $id, $date);
        $students = ClassSessions::students($class, $day);
        $marks = ClassAttendance::where('attendable_type', get_class($class))->where('attendable_id', $class->id)
            ->whereDate('date', $day)->with('markedBy')->get()->keyBy('student_id');

        // Someone marked earlier but no longer in the class still shows.
        $missing = $marks->keys()->diff($students->pluck('id'));
        if ($missing->isNotEmpty()) {
            $students = $students->concat($marks->only($missing->all())->pluck('student'))->filter()->values();
        }

        return view('attendance.take', [
            'class' => $class,
            'type' => $type,
            'date' => $day,
            'students' => $students,
            'marks' => $marks,
            'back' => $this->backUrl($request),
            'closed' => ClassSessions::closedFor($request->user(), $day),
            'start' => ClassSessions::startOn($class, $day),
        ]);
    }

    public function save(Request $request, string $type, int $id, string $date)
    {
        [$class, $day] = $this->session($request, $type, $id, $date);
        if (ClassSessions::closedFor($request->user(), $day)) {
            return redirect($this->backUrl($request))->with('error', __('Lessons older than :n days can only be changed by the admin.', ['n' => ClassSessions::TEACHER_DAYS]));
        }
        $allowed = ClassSessions::students($class, $day)->pluck('id')
            ->merge(ClassAttendance::where('attendable_type', get_class($class))->where('attendable_id', $class->id)->whereDate('date', $day)->pluck('student_id'))
            ->unique()->all();

        $data = $request->validate([
            'status' => ['required', 'array'],
            'status.*' => ['nullable', Rule::in(array_keys(ClassAttendance::STATUSES))],
            'note' => ['nullable', 'array'],
            'note.*' => ['nullable', 'string', 'max:255'],
        ]);

        // Before it starts a lesson can be On leave or Cancelled, not Attended or Absent (a mark made earlier may stay).
        if (! ClassSessions::begun($day, $start = ClassSessions::startOn($class, $day))) {
            $had = ClassAttendance::where('attendable_type', get_class($class))->where('attendable_id', $class->id)->whereDate('date', $day)->pluck('status', 'student_id');
            foreach ($data['status'] as $studentId => $status) {
                if (in_array($status, ['present', 'absent'], true) && $had->get($studentId) !== $status) {
                    return redirect($this->backUrl($request))->with('error', __('This lesson starts at :time. Mark Attended or Absent after that.', ['time' => substr($start, 0, 5)]));
                }
            }
        }

        DB::transaction(function () use ($data, $allowed, $class, $day, $request) {
            foreach ($data['status'] as $studentId => $status) {
                if (! in_array((int) $studentId, $allowed, true)) {
                    continue;
                }
                $keys = ['attendable_type' => get_class($class), 'attendable_id' => $class->id, 'date' => $day->toDateString(), 'student_id' => (int) $studentId];
                if (! $status) {
                    ClassAttendance::where($keys)->delete();
                    continue;
                }
                $row = ClassAttendance::firstOrNew($keys);
                $row->fill(['status' => $status, 'marked_by' => $request->user()->id]);
                // The one-tap buttons send no note: the one already there stays.
                if (array_key_exists($studentId, $data['note'] ?? [])) {
                    $row->note = $data['note'][$studentId];
                }
                $row->save();
            }
        });

        // Marked Cancelled: students of other classes joining this lesson for a make-up need another one.
        $again = $class instanceof \App\Models\SecondaryClass ? \App\Models\SecondaryMakeup::followLesson($class, $day) : 0;

        return redirect($this->backUrl($request))->with('warning', $again ? __(':n make-up(s) of students joining this class no longer fit and are back in To arrange.', ['n' => $again]) : null)
            ->with('success', __('Attendance saved for :class on :date.', [
            'class' => ClassSessions::title($class), 'date' => $day->format('d M Y'),
        ]));
    }

    /** Running 1-to-1 and secondary classes (of one teacher, or all), in the current branch. */
    private function classesOf(?int $teacherId)
    {
        return OneToOneClass::with(['teacher', 'student'])->where('is_active', true)
            ->when($teacherId, fn ($q) => ClassTermChange::whereTaughtBy($q, $teacherId))->get()
            ->concat(\App\Models\SecondaryClass::ready() ? \App\Models\SecondaryClass::with('teacher')->where('is_active', true)
                ->when($teacherId, fn ($q) => ClassTermChange::whereTaughtBy($q, $teacherId))->get() : []);
    }

    /** The class and date in the URL, after checking the user may mark it and it really meets that day. */
    private function session(Request $request, string $type, int $id, string $date): array
    {
        abort_if($type === 'secondary' && ! \App\Models\SecondaryClass::ready(), 404);
        $model = ClassSessions::TYPES[$type];
        $class = $model::findOrFail($id); // other branches are hidden, so 404
        $user = $request->user();
        $day = Carbon::parse($date)->startOfDay();
        // A secondary lesson may be taught by a cover / make-up teacher.
        $teacherOn = $class instanceof \App\Models\SecondaryClass ? \App\Models\SecondaryMakeup::teacherOn($class, $day) : ClassTermChange::teacherOn($class, $day);
        abort_unless($user->isAdmin() || (int) $class->teacher_id === $user->id || (int) $teacherOn === $user->id, 403);

        abort_if($day->isFuture(), 422, __('You cannot take attendance for a future date.'));
        abort_unless(ClassSessions::meetsOn($class, $day)
            || ($class instanceof \App\Models\SecondaryClass && \App\Models\SecondaryMakeup::classMakeupOn($class, $day)), 404);

        return [$class, $day];
    }

    private function backUrl(Request $request): string
    {
        $back = $request->input('back');
        if ($back && str_starts_with($back, url('/'))) {
            return $back;
        }

        return route('attendance.index', $request->route('type') === 'secondary' ? ['type' => 'secondary'] : []);
    }
}
