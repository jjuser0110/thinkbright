<?php

namespace App\Http\Controllers;

use App\Models\SecondaryClass;
use App\Models\SecondaryMakeup;
use App\Models\User;
use App\Support\ClassClash;
use App\Support\ClassSessions;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Admin: arrange a missed secondary lesson (whole class: cover / new date / none; one student: join another class / none). */
class SecondaryMakeupController extends Controller
{
    public function edit(int $secondaryMakeup)
    {
        $m = $this->find($secondaryMakeup);

        return view('makeup.secondary_edit', [
            'm' => $m,
            'class' => $m->secondaryClass,
            'teachers' => User::teachers()->working()->orderBy('name')->get(['id', 'name']),
            'options' => $m->isWholeClass() ? collect() : $this->joinOptions($m),
        ]);
    }

    public function update(Request $request, int $secondaryMakeup)
    {
        $m = $this->find($secondaryMakeup);
        $class = $m->secondaryClass;
        $data = $request->validate([
            'plan' => ['required', Rule::in(array_keys($m->plans()))],
            'teacher_id' => ['nullable', Rule::requiredIf(in_array($request->input('plan'), ['cover', 'makeup'], true)), Rule::exists('users', 'id')->where('role', 'teacher')],
            'makeup_date' => ['nullable', 'required_if:plan,makeup', 'date'],
            'start_time' => ['nullable', 'required_if:plan,makeup', 'date_format:H:i'],
            'join' => ['nullable', 'required_if:plan,join', 'regex:/^\d+\|\d{4}-\d{2}-\d{2}$/'],
            'note' => ['nullable', 'string', 'max:255'],
            'apply_month' => ['nullable', 'date_format:Y-m'],
        ], [], ['join' => __('Class to join')]);

        $row = ['plan' => $data['plan'], 'note' => $data['note'] ?? null, 'status' => 'scheduled', 'join_class_id' => null,
            'teacher_id' => null, 'makeup_date' => null, 'start_time' => null, 'end_time' => null, 'deduct_amount' => null, 'apply_month' => null];
        $lines = [];
        if ($data['plan'] === 'none') {
            // No make-up: that lesson comes off a later bill (default the month after), for each student it was for.
            $row = array_merge($row, ['status' => 'skipped', 'deduct_amount' => \App\Support\Commission::lessonPrice($class, $m->missed_date->toDateString()),
                // One student's lesson: a month whose bill is already paid passes it on to the first unpaid one.
                // Never the lesson's own month (fees are paid in advance).
                'apply_month' => $m->student_id ? \App\Support\FeeBreakdown::firstUnpaidMonth($m->student_id, max((string) ($data['apply_month'] ?? ''), $m->nextMonth()))
                    : max((string) ($data['apply_month'] ?? ''), $m->nextMonth())]);
        } elseif ($data['plan'] === 'cover') {
            // Same day and time, another teacher.
            if ((int) $data['teacher_id'] === (int) $class->teacher_id && $m->reason === 'teacher_leave') {
                throw ValidationException::withMessages(['teacher_id' => __('Pick another teacher: the class teacher is on leave that day.')]);
            }
            $row = array_merge($row, ['teacher_id' => $data['teacher_id'], 'makeup_date' => $m->missed_date->toDateString(),
                'start_time' => substr($class->start_time, 0, 5), 'end_time' => substr($class->end_time, 0, 5)]);
            $lines = $this->clashes((int) $data['teacher_id'], [], $row, $class);
        } elseif ($data['plan'] === 'makeup') {
            // The whole class on another day (not one of its own lesson days), 2 hours.
            $day = Carbon::parse($data['makeup_date']);
            MakeupLessonController::stopTooEarly($data['makeup_date'], $m);
            if (ClassSessions::meetsOn($class, $day)) {
                throw ValidationException::withMessages(['makeup_date' => __('The class already has its own lesson that day. Pick another day.')]);
            }
            $row = array_merge($row, ['teacher_id' => $data['teacher_id'], 'makeup_date' => $day->toDateString(),
                'start_time' => $data['start_time'], 'end_time' => SecondaryClass::endOf($data['start_time'])]);
            $lines = $this->clashes((int) $data['teacher_id'], $class->studentsOn($m->missed_date)->pluck('id')->all(), $row, $class);
        } else {
            // Join another class of the same subject and form, on one of its lesson days with a free seat.
            [$joinId, $date] = explode('|', $data['join']);
            $join = SecondaryClass::find((int) $joinId);
            $day = Carbon::parse($date);
            if (! $join || ! $this->joinable($m, $join) || ! ClassSessions::meetsOn($join, $day)) {
                throw ValidationException::withMessages(['join' => __('That class cannot be picked.')]);
            }
            if (SecondaryMakeup::lessonOff($join, $day)) {
                throw ValidationException::withMessages(['join' => __('That lesson was moved or cancelled. Pick another one.')]);
            }
            if (SecondaryMakeup::freeSeats($join, $day, $m->id) < 1) {
                throw ValidationException::withMessages(['join' => __('This class is full (:n seats).', ['n' => $join->capacity])]);
            }
            $row = array_merge($row, ['join_class_id' => $join->id, 'teacher_id' => SecondaryMakeup::teacherOn($join, $day), 'makeup_date' => $day->toDateString(),
                'start_time' => substr($join->start_time, 0, 5), 'end_time' => substr($join->end_time, 0, 5)]);
            $lines = array_map(fn ($l) => $m->student?->name.': '.$l, array_filter(ClassClash::onDate(null, $m->student_id, $row['makeup_date'], $row['start_time'], $row['end_time']),
                fn ($l) => ! str_contains($l, $join->label()))); // this make-up itself, when changed
        }
        if ($row['teacher_id'] && $data['plan'] !== 'join' && \App\Models\LeaveApplication::teacherAway((int) $row['teacher_id'], Carbon::parse($row['makeup_date']), $row['start_time'], $row['end_time'])) {
            throw ValidationException::withMessages(['teacher_id' => __(':name is on leave then. Pick another teacher or day.', ['name' => User::allBranches()->find($row['teacher_id'])?->name])]);
        }
        ClassClash::stopUnlessConfirmed($request, $lines);
        if (! SecondaryMakeup::canDeduct()) {
            unset($row['deduct_amount'], $row['apply_month']); // before php artisan migrate adds them
        }
        $m->update($row);
        // Students of other classes who join this lesson for their own make-up.
        $again = $m->isWholeClass() ? SecondaryMakeup::followLesson($class, $m->missed_date) : 0;

        return redirect()->route('makeup.index', ['status' => $m->status])->with('success', __('Make-up saved.'))
            ->with('warning', $again ? __(':n make-up(s) of students joining this class no longer fit and are back in To arrange.', ['n' => $again]) : null);
    }

    /** Time clash warnings for the teacher (and the students of a whole-class make-up) on that day; this class itself is left out. */
    private function clashes(int $teacherId, array $studentIds, array $row, SecondaryClass $class): array
    {
        $teacher = User::allBranches()->find($teacherId);
        $lines = array_map(fn ($l) => $teacher?->name.': '.$l, array_filter(
            ClassClash::onDate($teacherId, null, $row['makeup_date'], $row['start_time'], $row['end_time']),
            // The class's own lesson that day is not a clash for its cover teacher.
            fn ($l) => ! str_contains($l, $class->label())));
        foreach (\App\Models\Student::allBranches()->whereIn('id', $studentIds)->get() as $s) {
            foreach (array_filter(ClassClash::onDate(null, $s->id, $row['makeup_date'], $row['start_time'], $row['end_time']), fn ($l) => ! str_contains($l, $class->label())) as $l) {
                $lines[] = $s->name.': '.$l;
            }
        }

        return array_values($lines);
    }

    private function joinable(SecondaryMakeup $m, SecondaryClass $c): bool
    {
        $own = $m->secondaryClass;

        return $c->id !== $own->id && $c->is_active && $c->level === $own->level && strcasecmp(trim($c->subject), trim($own->subject)) === 0
            && (int) $c->branch_id === (int) $own->branch_id;
    }

    /** Lessons the student could join in the next 4 weeks: other classes of the same subject and form, with free seats (full ones shown too). */
    private function joinOptions(SecondaryMakeup $m): \Illuminate\Support\Collection
    {
        $own = $m->secondaryClass;
        $classes = SecondaryClass::with('teacher')->running()->where('level', $own->level)->whereKeyNot($own->id)->get()
            ->filter(fn ($c) => $this->joinable($m, $c));

        return ClassSessions::between($classes, today(), today()->addDays(27))
            ->reject(fn ($s) => SecondaryMakeup::lessonOff($s['class'], $s['date']))
            ->map(fn ($s) => $s + ['teacher' => SecondaryMakeup::coverOn($s['class'], $s['date'])?->teacher ?? $s['class']->teacher, 'free' => SecondaryMakeup::freeSeats($s['class'], $s['date'], $m->id),
                'chosen' => $m->join_class_id === $s['class']->id && $m->makeup_date?->isSameDay($s['date'])]);
    }

    private function find(int $id): SecondaryMakeup
    {
        abort_unless(SecondaryMakeup::ready(), 404);

        return SecondaryMakeup::with(['secondaryClass.teacher', 'student', 'teacher', 'joinClass'])->findOrFail($id);
    }
}
