<?php

namespace App\Support;

use App\Models\DaycareAttendance;
use App\Models\LeaveApplication;
use App\Models\LunchDay;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who eats lunch on a day. Suggested: active students with Bath & Lunch who are not on leave
 * or marked absent / on leave, and active teachers not on approved leave. The admin ticks the
 * final list; saving it records the day and its "lunch" expense (sets x price per set).
 */
class LunchList
{
    /** @return array{students: Collection, teachers: Collection} suggested people for $date */
    public static function suggested(Carbon $date): array
    {
        $d = $date->toDateString();
        $onLeave = StudentLeave::whereDate('start_date', '<=', $d)->whereDate('end_date', '>=', $d)->pluck('student_id');
        $away = DaycareAttendance::whereDate('date', $d)->whereIn('status', ['absent', 'leave'])->pluck('student_id');
        $students = Student::active()->where('bath_lunch', true)->orderBy('name')->get(['id', 'name'])
            ->reject(fn ($s) => $onLeave->contains($s->id) || $away->contains($s->id))->values();
        $teacherLeave = LeaveApplication::where('status', 'approved')->whereDate('start_date', '<=', $d)->whereDate('end_date', '>=', $d)->pluck('user_id');
        $teachers = User::teachers()->where('is_active', 1)->orderBy('name')->get(['id', 'name'])
            ->reject(fn ($t) => $teacherLeave->contains($t->id))->values();

        return ['students' => $students, 'teachers' => $teachers];
    }

    public static function forDate(Carbon $date): ?LunchDay
    {
        return LunchDay::whereDate('date', $date->toDateString())->first();
    }

    /** Head count for the dashboard: the saved day, or the suggestion. */
    public static function count(Carbon $date): int
    {
        if ($day = self::forDate($date)) {
            return $day->sets();
        }
        $s = self::suggested($date);

        return $s['students']->count() + $s['teachers']->count();
    }

    public static function save(Carbon $date, array $studentIds, array $teacherIds, int $extra, float $price, ?string $note): LunchDay
    {
        return DB::transaction(function () use ($date, $studentIds, $teacherIds, $extra, $price, $note) {
            $day = self::forDate($date) ?? new LunchDay(['date' => $date->toDateString()]);
            $day->fill(['student_ids' => array_values(array_map('intval', $studentIds)), 'teacher_ids' => array_values(array_map('intval', $teacherIds)),
                'extra_sets' => $extra, 'price_per_set' => $price, 'note' => $note]);
            $day->total = round($day->sets() * $price, 2);
            $day->save();

            $expense = Payment::where('source_type', $day->getMorphClass())->where('source_id', $day->id)->first() ?? new Payment();
            $expense->fill(['month' => $date->format('m'), 'year' => $date->format('Y'), 'category' => 'lunch', 'amount' => $day->total,
                'title' => __('Lunch').' '.$date->format('d/m/Y').' ('.$day->sets().' '.__('sets').')']);
            $expense->branch_id = $day->branch_id;
            $expense->source()->associate($day);
            $expense->save();

            return $day;
        });
    }
}
