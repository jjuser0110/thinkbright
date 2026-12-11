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
 * (leave request, or marked on leave), and active teachers not on approved leave. The admin ticks the
 * final list; saving it records the day and its "lunch" expense (sets x price per set).
 */
class LunchList
{
    /** @return array{students: Collection, teachers: Collection} suggested people for $date */
    public static function suggested(Carbon $date): array
    {
        $d = $date->toDateString();
        $onLeave = StudentLeave::forDaycare()->whereDate('start_date', '<=', $d)->whereDate('end_date', '>=', $d)->pluck('student_id');
        // Lunch is ordered before the day starts: someone absent on the day still counts; only leave known ahead does not.
        $away = DaycareAttendance::whereDate('date', $d)->where('status', 'leave')->pluck('student_id');
        $students = Student::active()->where('bath_lunch', true)->orderBy('name')->get(['id', 'name', 'bath_lunch', 'lunch_days'])
            ->filter(fn ($s) => $s->eatsLunchOn($date))   // their usual lunch days only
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

    /**
     * Who eats on a day, for the week view and the cook: the saved list when there is one
     * (a change on that date only), else the usual list (suggested).
     *
     * @return array{students: Collection, teachers: Collection, extra: int, count: int, saved: bool, auto: bool}
     */
    public static function people(Carbon $date): array
    {
        if ($day = self::forDate($date)) {
            $students = Student::allBranches()->whereIn('id', $day->student_ids ?? [])->orderBy('name')->get(['id', 'name', 'c_name', 'bath_lunch']);
            $teachers = User::allBranches()->whereIn('id', $day->teacher_ids ?? [])->orderBy('name')->get(['id', 'name']);

            return ['students' => $students, 'teachers' => $teachers, 'extra' => (int) $day->extra_sets, 'count' => $day->sets(), 'saved' => true, 'auto' => (bool) $day->is_auto];
        }
        $s = self::suggested($date);

        return ['students' => $s['students'], 'teachers' => $s['teachers'], 'extra' => 0,
            'count' => $s['students']->count() + $s['teachers']->count(), 'saved' => false, 'auto' => false];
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

    /**
     * Lunch is the same every school day unless something changes: fill in Mon-Fri of this month up
     * to today that have no lunch yet, from the suggested people and the foods, prices and bank of
     * the last day saved by hand. Once made, a day stays as ordered (absences later do not change it).
     * Runs when the Dashboard, Lunch or Expenses page opens (no server job needed).
     */
    public static function autoFill(?Carbon $today = null): int
    {
        $user = auth()->user();
        if (! $user || ! $user->branch_id || ! $user->isAdmin() || ! \App\Models\Setting::get('lunch_auto', 1)) {
            return 0;   // superadmin has no branch of their own; switched off
        }
        $today = ($today ?? today())->copy()->startOfDay();
        $made = 0;
        for ($d = $today->copy()->startOfMonth(); $d->lte($today); $d->addDay()) {
            if ($d->isWeekend()) {
                continue;
            }
            if (self::forDate($d)) {
                continue;   // already there (auto or saved): it stays as ordered
            }
            // Copy the last day saved by hand (automatic days are copies themselves).
            $template = LunchDay::whereDate('date', '<', $d->toDateString())->where('is_auto', false)->orderByDesc('date')->first();
            if (! $template) {
                continue;   // nothing to copy yet: the first day is saved by hand
            }
            $s = self::suggested($d);
            $people = $s['students']->count() + $s['teachers']->count();
            $items = $template->items ?: [];
            if ($items) {
                $others = array_sum(array_column(array_slice($items, 1), 'sets'));
                $items[0]['sets'] = max(0, $people - $others);
                $items = array_values(array_filter($items, fn ($l) => $l['sets'] > 0));
            }
            $new = self::save($d->copy(), $s['students']->pluck('id')->all(), $s['teachers']->pluck('id')->all(), 0, (float) $template->price_per_set, null, $items, true);

            $from = Payment::where('source_type', $template->getMorphClass())->where('source_id', $template->id)->first();
            $bank = $from ? BankLedger::for($from)?->bank_account_id : null;
            $expense = Payment::where('source_type', $new->getMorphClass())->where('source_id', $new->id)->first();
            if ($expense && $bank && $new->total > 0) {
                BankLedger::debit($expense, $bank, (float) $new->total, $d->toDateString(), $expense->title);
            } elseif ($expense) {
                BankLedger::remove($expense);
            }
            $made++;
        }

        return $made;
    }

    /** $items: what was bought [{name, sets, price}]; none = everyone ticked x $price. */
    /** Lunches a student was on the list for between two dates (any branch). */
    public static function mealsOf(int $studentId, Carbon $from, Carbon $to): int
    {
        return LunchDay::allBranches()->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get(['student_ids'])
            ->filter(fn ($d) => in_array($studentId, array_map('intval', $d->student_ids ?? []), true))->count();
    }

    public static function save(Carbon $date, array $studentIds, array $teacherIds, int $extra, float $price, ?string $note, array $items = [], bool $auto = false): LunchDay
    {
        $before = self::forDate($date)?->student_ids ?? [];
        $day = DB::transaction(function () use ($date, $studentIds, $teacherIds, $extra, $price, $note, $items, $auto) {
            $day = self::forDate($date) ?? new LunchDay(['date' => $date->toDateString()]);
            $day->fill(['student_ids' => array_values(array_map('intval', $studentIds)), 'teacher_ids' => array_values(array_map('intval', $teacherIds)),
                'extra_sets' => $extra, 'price_per_set' => $price, 'note' => $note]);
            $day->items = $items ?: null;
            $day->is_auto = $auto;
            $day->total = $items ? round(array_sum(array_map(fn ($l) => $l['sets'] * $l['price'], $items)), 2) : round($day->sets() * $price, 2);
            $day->save();

            $expense = Payment::where('source_type', $day->getMorphClass())->where('source_id', $day->id)->first() ?? new Payment();
            $expense->fill(['month' => $date->format('m'), 'year' => $date->format('Y'), 'category' => 'lunch', 'amount' => $day->total,
                'title' => __('Lunch').' '.$date->format('d/m/Y').' ('.($items ? $day->linesText() : $day->sets().' '.__('sets')).')']);
            $expense->branch_id = $day->branch_id;
            $expense->source()->associate($day);
            $expense->save();

            return $day;
        });

        // Students without Bath & Lunch pay per meal: their unpaid bill follows the list.
        $changed = array_unique(array_merge(array_map('intval', $before), array_map('intval', $studentIds)));
        Student::allBranches()->whereIn('id', $changed)->where('bath_lunch', false)->get()->each(fn ($s) => BillRefresh::student($s));

        return $day;
    }
}
