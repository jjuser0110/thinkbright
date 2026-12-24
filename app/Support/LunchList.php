<?php

namespace App\Support;

use App\Models\Account;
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
 * Who eats lunch on a day. Suggested: active students with Bath & Lunch or Lunch who are not on leave
 * (leave request, or marked on leave), and active teachers not on approved leave. The admin ticks the
 * final list; saving it records the day and its "lunch" expense (sets x price per set). No money leaves
 * the bank here: the caterer is paid for many days at once (LunchCaterer).
 */
class LunchList
{
    /** Students known to be on leave that day: asked for leave, or marked on leave. */
    private static function onLeave(Carbon $date): Collection
    {
        $d = $date->toDateString();

        // Lunch is ordered before the day starts: someone absent on the day still counts; only leave known ahead does not.
        return StudentLeave::forDaycare()->whereDate('start_date', '<=', $d)->whereDate('end_date', '>=', $d)->pluck('student_id')
            ->merge(DaycareAttendance::whereDate('date', $d)->where('status', 'leave')->pluck('student_id'));
    }

    /**
     * Who has a bath and who has tea break on a school day, less those on leave. The usual list: nothing to pay here.
     *
     * @return array{bath: Collection, tea_break: Collection}
     */
    public static function careFor(Carbon $date): array
    {
        $leave = $date->isWeekday() ? self::onLeave($date) : collect();
        $students = $date->isWeekday() ? Student::active()->orderBy('name')->get()->reject(fn ($s) => $leave->contains($s->id)) : collect();

        return ['bath' => $students->filter(fn ($s) => $s->takes('bath'))->values(), 'tea_break' => $students->filter(fn ($s) => $s->takes('tea_break'))->values()];
    }

    /** @return array{students: Collection, teachers: Collection} suggested people for $date, one meal each */
    public static function suggested(Carbon $date): array
    {
        $onLeave = self::onLeave($date);
        $students = Student::active()->orderBy('name')->get()
            ->filter(fn ($s) => $s->eatsLunchOn($date))   // their usual lunch days only
            ->reject(fn ($s) => $onLeave->contains($s->id))->values();

        return ['students' => $students, 'teachers' => self::teachersIn($date)];
    }

    /** Active teachers not on approved leave that day. */
    private static function teachersIn(Carbon $date): Collection
    {
        $d = $date->toDateString();
        $leave = LeaveApplication::where('status', 'approved')->whereDate('start_date', '<=', $d)->whereDate('end_date', '>=', $d)->pluck('user_id');

        return User::teachers()->working($date)->orderBy('name')->get(['id', 'name'])->reject(fn ($t) => $leave->contains($t->id))->values();
    }

    /** Teachers who have tea break when the day is not saved yet: those ticked the last time it was saved by hand, less those on leave. */
    private static function teaTeachers(Carbon $date): Collection
    {
        if (! $date->isWeekday() || ! LunchDay::recordsTea()) {
            return collect();
        }
        $last = self::byHand($date)->whereNotNull('tea_break');
        // All branches together: the last time of each branch.
        $days = BranchContext::filterId() ? $last->limit(1)->get() : $last->get(['id', 'branch_id', 'date', 'tea_break'])->unique('branch_id');
        $ids = $days->flatMap(fn ($day) => $day->tea_break['teachers'] ?? []);

        return $ids->isEmpty() ? collect() : self::teachersIn($date)->whereIn('id', $ids)->values();
    }

    /** Days before $date saved by hand, latest first, to copy from. A day saved with nobody eating or having tea (a holiday) is no example. */
    private static function byHand(Carbon $date)
    {
        return LunchDay::whereDate('date', '<', $date->toDateString())->where('is_auto', false)->orderByDesc('date')
            ->where(fn ($q) => $q->where('extra_sets', '>', 0)->orWhereJsonLength('student_ids', '>', 0)->orWhereJsonLength('teacher_ids', '>', 0)
                ->when(LunchDay::recordsTea(), fn ($t) => $t->orWhereJsonLength('tea_break->students', '>', 0)->orWhereJsonLength('tea_break->teachers', '>', 0)->orWhere('tea_break_extra', '>', 0)));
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
            $students = Student::allBranches()->whereIn('id', $day->student_ids ?? [])->orderBy('name')->get();
            $teachers = User::allBranches()->whereIn('id', $day->teacher_ids ?? [])->orderBy('name')->get(['id', 'name']);

            return ['students' => $students, 'teachers' => $teachers, 'extra' => (int) $day->extra_sets, 'count' => $day->sets(), 'saved' => true, 'auto' => (bool) $day->is_auto];
        }
        $s = self::suggested($date);

        return ['students' => $s['students'], 'teachers' => $s['teachers'], 'extra' => 0,
            'count' => $s['students']->count() + $s['teachers']->count(), 'saved' => false, 'auto' => false];
    }

    /**
     * Who has tea break on a day and how many portions to prepare: as ticked when the day was saved, else
     * the students who pay for it and the teachers of the last time, not on leave. Anyone else is charged the price typed that day (charges).
     *
     * @return array{students: Collection, teachers: Collection, extra: int, count: int, saved: bool}
     */
    public static function tea(Carbon $date): array
    {
        $day = self::forDate($date);
        $saved = $day?->tea_break;
        $students = $saved ? Student::allBranches()->whereIn('id', $saved['students'] ?? [])->orderBy('name')->get() : self::careFor($date)['tea_break'];
        $teachers = $saved ? User::allBranches()->whereIn('id', $saved['teachers'] ?? [])->orderBy('name')->get(['id', 'name']) : self::teaTeachers($date);
        $extra = $saved ? (int) $day->tea_break_extra : 0;

        return ['students' => $students, 'teachers' => $teachers, 'extra' => $extra, 'count' => $students->count() + $teachers->count() + $extra, 'saved' => (bool) $saved];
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
     * to today that have no lunch yet, and the end of last month if nobody opened the system then, from the suggested people and the foods and prices of
     * the last day saved by hand. Once made, a day stays as ordered (absences later do not change it).
     * Runs when the Dashboard, Lunch or Expenses page opens (no server job needed).
     */
    public static function autoFill(?Carbon $today = null): int
    {
        $user = auth()->user();
        if (! $user || $user->role !== 'admin' || ! BranchContext::filterId() || ! \App\Models\Setting::get('lunch_auto', 1)) {
            return 0;   // superadmin has no branch of their own; switched off
        }
        $today = ($today ?? today())->copy()->startOfDay();
        $made = 0;
        $joined = User::teachers()->whereNotNull('join_date')->get(['id', 'join_date'])->pluck('join_date', 'id');
        $month = $today->copy()->startOfMonth();
        // Last month: only the days after the last one recorded in it.
        $last = LunchDay::whereDate('date', '>=', $month->copy()->subMonth())->whereDate('date', '<', $month)->max('date');
        for ($d = $last ? Carbon::parse($last)->addDay() : $month->copy(); $d->lte($today); $d->addDay()) {
            if ($d->isWeekend()) {
                continue;
            }
            if (self::forDate($d)) {
                continue;   // already there (auto or saved): it stays as ordered
            }
            // Copy the last day saved by hand (automatic days are copies themselves).
            $template = self::byHand($d)->first();
            if (! $template) {
                continue;   // nothing to copy yet: the first day is saved by hand
            }
            $s = self::suggested($d);
            $tea = self::careFor($d->copy())['tea_break'];
            if ($d->lt($month)) {   // not those who came since
                $since = fn ($p) => $p->created_at?->gt($d->copy()->endOfDay());
                $s = ['students' => $s['students']->reject($since), 'teachers' => $s['teachers']->reject(fn ($p) => $joined->get($p->id)?->gt($d))];
                $tea = $tea->reject($since);
            }
            $people = $s['students']->count() + $s['teachers']->count();
            $items = $template->items ?: [];
            if ($items) {
                $others = array_sum(array_column(array_slice($items, 1), 'sets'));
                $items[0]['sets'] = max(0, $people - $others);
                $items = array_values(array_filter($items, fn ($l) => $l['sets'] > 0));
            }
            self::save($d->copy(), $s['students']->pluck('id')->all(), $s['teachers']->pluck('id')->all(), 0, (float) $template->price_per_set, null, $items, true,
                ['students' => $tea->pluck('id')->all(), 'teachers' => self::teaTeachers($d->copy())->pluck('id')->all(), 'extra' => 0]);
            $made++;
        }

        return $made;
    }

    /**
     * Single lunches and tea breaks on one month's bill of a student: the prices typed on those days.
     *
     * @return array{lunch: list<array{date: string, price: float}>, tea_break: list<array{date: string, price: float}>}
     */
    public static function chargesOf(int $studentId, int $year, int $month): array
    {
        $out = ['lunch' => [], 'tea_break' => []];
        if (! LunchDay::recordsCharges()) {
            return $out;
        }
        $key = sprintf('%04d-%02d', $year, $month);
        $days = LunchDay::allBranches()->whereRaw("JSON_CONTAINS_PATH(charges, 'one', ?, ?)", ['$.lunch."'.$studentId.'"', '$.tea_break."'.$studentId.'"'])
            ->orderBy('date')->get(['id', 'date', 'charges']);
        foreach ($days as $day) {
            foreach (array_keys($out) as $kind) {
                $c = $day->charges[$kind][$studentId] ?? null;
                if ($c && $c['month'] === $key && $c['price'] > 0) {
                    $out[$kind][] = ['date' => $day->date->format('j/n'), 'price' => (float) $c['price']];
                }
            }
        }

        return $out;
    }

    /** A bill that does not change any more: paid, or of a month that is over. */
    public static function billClosed(int $studentId, string $month): bool
    {
        [$y, $m] = array_map('intval', explode('-', $month));

        return $month < now()->format('Y-m')
            || Account::allBranches()->where('student_id', $studentId)->whereNotNull('paid')
                ->whereHas('month', fn ($q) => $q->where('year', $y)->where('month', $m))->exists();
    }

    /**
     * The bill a new charge goes on: fees are paid in advance, so the month after the day, or the next one
     * that is still open.
     */
    private static function billMonth(int $studentId, Carbon $date): string
    {
        $m = $date->copy()->startOfMonth()->addMonth()->max(now()->startOfMonth());
        while (self::billClosed($studentId, $m->format('Y-m'))) {
            $m->addMonth();
        }

        return $m->format('Y-m');
    }

    /**
     * Who is charged for one day, and on which bill. Students who pay for it monthly are not; a charge already
     * made stays (also when they start paying monthly later), and once its bill is closed its price is fixed.
     *
     * @param  array  $old  student id => {price, month} as saved before
     * @param  array  $prices  student id => price typed
     */
    private static function charge(string $service, Carbon $date, array $ids, array $old, array $prices): array
    {
        $out = [];
        foreach (Student::allBranches()->whereIn('id', $ids)->get() as $s) {
            $was = $old[$s->id] ?? null;
            $price = $prices[$s->id] ?? null;
            if ($was && ($price === null || self::billClosed($s->id, $was['month']))) {
                $out[$s->id] = $was;
            } elseif ($price !== null && ($was || ! $s->takes($service))) {
                $out[$s->id] = ['price' => round((float) $price, 2), 'month' => $was['month'] ?? self::billMonth($s->id, $date)];
            }
        }

        return $out;
    }

    /**
     * $items: what was bought [{name, sets, price}]; none = everyone ticked x $price.
     * $tea: who has tea break {students, teachers, extra}; null = leave as it is.
     * $prices: {lunch: {student id: price}, tea_break: {...}} for those who do not pay for it monthly.
     */
    public static function save(Carbon $date, array $studentIds, array $teacherIds, int $extra, float $price, ?string $note, array $items = [], bool $auto = false, ?array $tea = null, array $prices = []): LunchDay
    {
        $before = LunchDay::recordsCharges() ? (self::forDate($date)?->charges ?? []) : [];
        $day = DB::transaction(function () use ($date, $studentIds, $teacherIds, $extra, $price, $note, $items, $auto, $tea, $prices, $before) {
            $day = self::forDate($date) ?? new LunchDay(['date' => $date->toDateString()]);
            $day->fill(['student_ids' => array_values(array_map('intval', $studentIds)), 'teacher_ids' => array_values(array_map('intval', $teacherIds)),
                'extra_sets' => $extra, 'price_per_set' => $price, 'note' => $note]);
            $day->items = $items ?: null;
            $day->is_auto = $auto;
            if ($tea !== null && LunchDay::recordsTea()) {
                $day->tea_break = ['students' => array_values(array_map('intval', $tea['students'])), 'teachers' => array_values(array_map('intval', $tea['teachers']))];
                $day->tea_break_extra = (int) $tea['extra'];
            }
            if (LunchDay::recordsCharges()) {
                $day->charges = [
                    'lunch' => self::charge('lunch', $date, $day->student_ids, $before['lunch'] ?? [], $prices['lunch'] ?? []),
                    'tea_break' => $tea === null ? ($before['tea_break'] ?? []) : self::charge('tea_break', $date, $day->tea_break['students'] ?? [], $before['tea_break'] ?? [], $prices['tea_break'] ?? []),
                ];
            }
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

        // Their unpaid bills follow the prices typed here.
        $charged = collect([$before, $day->charges ?? []])->flatMap(fn ($c) => [...array_keys($c['lunch'] ?? []), ...array_keys($c['tea_break'] ?? [])])->unique();
        Student::allBranches()->whereIn('id', $charged)->get()->each(fn ($s) => BillRefresh::student($s));

        return $day;
    }
}
