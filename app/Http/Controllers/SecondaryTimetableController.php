<?php

namespace App\Http\Controllers;

use App\Models\ClassAttendance;
use App\Models\ClassTermChange;
use App\Models\OneToOneClass;
use App\Models\SecondaryClass;
use App\Models\SecondaryMakeup;
use App\Models\User;
use App\Support\ClassSessions;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Weekly grid of the secondary lessons as they really take place (covers, moved, cancelled), with seats. Admins see every teacher; a teacher their own classes. */
class SecondaryTimetableController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(SecondaryClass::ready(), 404);
        $user = $request->user();
        $teacherId = $user->isAdmin() ? ($request->integer('teacher_id') ?: null) : $user->id;
        $monday = \App\Support\WeekTimetable::monday($request->query('week'));
        $sunday = $monday->copy()->addDays(6);

        $classes = SecondaryClass::with('teacher')->where('is_active', true)
            ->whereDate('start_date', '<=', $sunday)->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $monday))
            ->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId))
            ->orderBy('start_time')->get()
            ->each(fn ($c) => $c->seats = $c->taken(today()->max($monday)));

        $slots = $this->slots($monday, $sunday, $teacherId);
        $week = [];
        foreach (OneToOneClass::DAYS as $day => $name) {
            $ofDay = $slots->where('day', $day)->sortBy('time')->values();
            if ($day <= 5 || $ofDay->isNotEmpty()) {
                $week[$day] = $ofDay;
            }
        }

        // Lessons this calendar month: moved ones on their new day, cancelled ones not counted.
        $first = today()->startOfMonth();
        $last = today()->endOfMonth();
        $month = ClassSessions::between($this->taught($teacherId)->get(), $first, $last);
        $thisMonth = SecondaryMakeup::adjust($teacherId ? ClassSessions::ofTeacher($month, $teacherId) : $month, $teacherId, $first, $last)->count();

        return view('secondary.timetable', [
            'weekLessons' => $slots->where('off', false)->count(),
            'thisMonth' => $thisMonth,
            'monthName' => today()->format('F Y'),
            'students' => $classes->sum('seats'),
            'week' => $week,
            'weekStart' => $monday,
            'count' => $classes->count(),
            'full' => $classes->filter(fn ($c) => $c->seats >= $c->capacity)->count(),
            'teachers' => $user->isAdmin() ? User::teachers()->where('is_active', 1)->orderBy('name')->get(['id', 'name']) : collect(),
            'teacherId' => $teacherId,
        ]);
    }

    /** Active classes: everyone's, or those this teacher has now or had before. */
    private function taught(?int $teacherId)
    {
        $query = SecondaryClass::with('teacher')->where('is_active', true);

        return $teacherId ? ClassTermChange::whereTaughtBy($query, $teacherId) : $query;
    }

    /**
     * The week's lessons: day, time, class, seats, teacher, and what changed ('label', 'tone').
     * 'off': not taught then, or not by this teacher (moved, cancelled, covered by someone else).
     */
    private function slots(CarbonInterface $monday, CarbonInterface $sunday, ?int $teacherId): Collection
    {
        $range = [$monday->toDateString(), $sunday->toDateString()];
        $makeups = SecondaryMakeup::ready() ? ($teacherId ? SecondaryMakeup::allBranches() : SecondaryMakeup::query())->with(['secondaryClass', 'teacher'])
            ->whereNull('student_id')->whereNotNull('plan')
            ->where(fn ($q) => $q->whereBetween('missed_date', $range)->orWhereBetween('makeup_date', $range))->get()->filter(fn ($m) => $m->secondaryClass) : collect();
        $cancelled = ClassAttendance::allBranches()->where('attendable_type', SecondaryClass::class)->where('status', 'cancelled')
            ->whereBetween('date', $range)->get()->map(fn ($a) => $a->attendable_id.':'.$a->date->toDateString());
        $names = User::allBranches()->pluck('name', 'id');
        $slot = fn (CarbonInterface $date, SecondaryClass $c, string $time, ?int $teacher, string $label = '', string $tone = '', bool $off = false) => [
            'day' => $date->dayOfWeekIso, 'time' => $time, 'class' => $c, 'seats' => $c->taken(today()->max($monday)),
            'teacher' => $names[$teacher] ?? null, 'label' => $label, 'tone' => $tone, 'off' => $off];

        $slots = collect();
        foreach (ClassSessions::between($this->taught($teacherId)->get(), $monday, $sunday) as ['date' => $date, 'class' => $c]) {
            $teacher = ClassTermChange::teacherOn($c, $date);
            if ($teacherId && $teacher !== $teacherId) {
                continue;
            }
            $m = $makeups->first(fn ($m) => $m->secondary_class_id === $c->id && $m->missed_date->isSameDay($date));
            if ($m?->plan === 'makeup') {
                $to = $m->makeup_date->format('d M').' '.substr($m->start_time, 0, 5);
                $slots->push($slot($date, $c, $c->timeRange(), $teacher, __('Moved to :date', ['date' => $to]), 'secondary', true));
            } elseif ($m?->plan === 'none' || ($m?->plan !== 'cover' && $cancelled->contains($c->id.':'.$date->toDateString()))) {
                $slots->push($slot($date, $c, $c->timeRange(), $teacher, __('Cancelled'), 'secondary', true));
            } elseif ($m && $teacherId && (int) $m->teacher_id !== $teacherId) {
                $slots->push($slot($date, $c, $c->timeRange(), $teacher, __('Covered by :name', ['name' => $m->teacher?->name]), 'info', true));
            } elseif (! $m) {
                $slots->push($slot($date, $c, $c->timeRange(), $teacher));
            }
        }
        // Cover and make-up lessons, with the teacher who teaches them.
        foreach ($makeups->whereIn('plan', ['cover', 'makeup']) as $m) {
            if ($m->makeup_date?->betweenIncluded($monday, $sunday) && (! $teacherId || (int) $m->teacher_id === $teacherId)) {
                $slots->push($slot($m->makeup_date, $m->secondaryClass, $m->timeRange(), $m->teacher_id,
                    $m->plan === 'cover' ? __('Cover teacher') : __('Make-up'), $m->plan === 'cover' ? 'info' : 'primary'));
            }
        }

        return $slots;
    }
}
