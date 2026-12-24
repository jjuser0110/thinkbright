<?php

namespace App\Support;

use App\Models\Salary;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * 1-to-1 commission on a salary. While it is unpaid the two amounts follow the attendance
 * (App\Support\Commission); one typed by hand stays. Paid salaries never change.
 * Which ones were typed is kept in Setting "salary_typed_commission": salary id => fields.
 */
class SalaryCommission
{
    public const FIELDS = ['commission', 'handling_commission'];

    private const KEY = 'salary_typed_commission';

    /**
     * @param  Collection|null  $all  Commission::completedLessons() of the month, when already worked out
     * @return array<string, float> what the attendance of that month gives now
     */
    public static function auto(Salary $salary, ?Collection $all = null): array
    {
        if (! $salary->user) {
            return [];
        }
        $detail = Commission::forTeacher($salary->user, (int) $salary->year, (int) $salary->month, $all);

        return ['commission' => (float) $detail['teaching'], 'handling_commission' => (float) $detail['handling']];
    }

    /** @return string[] fields typed by hand */
    public static function typed(?int $salaryId): array
    {
        return self::all()[$salaryId] ?? [];
    }

    public static function setTyped(int $salaryId, array $fields): void
    {
        $all = self::all();
        $before = $all;
        unset($all[$salaryId]);
        if ($fields) {
            $all[$salaryId] = array_values($fields);
        }
        if ($all != $before) {
            Setting::set(self::KEY, json_encode($all));
        }
    }

    /** Sheet or form opened: bring an unpaid salary up to date (EPF, SOCSO and EIS follow, unless typed). */
    public static function refresh(Salary $salary, ?Collection $all = null): Salary
    {
        if ($salary->isPaid()) {
            return $salary;
        }
        $typed = self::typed($salary->id);
        $new = array_filter(self::auto($salary, $all), fn ($v, $k) => ! in_array($k, $typed, true) && Statutory::differs($salary->{$k}, $v), ARRAY_FILTER_USE_BOTH);
        if ($new) {
            $before = Statutory::for($salary);
            foreach ($new as $k => $v) {
                $salary->{$k} = $v;
            }
            Statutory::follow($salary, $before)->fillTotals()->save();
        } elseif ((float) $salary->total_additions > 0) {
            // Made before the company cost took in the bonus and claims: bring it up to date before it is paid.
            $was = $salary->employer_total_paid;
            if (Statutory::differs($was, $salary->fillTotals()->employer_total_paid)) {
                $salary->save();
            }
        }

        return $salary;
    }

    /**
     * Form saved: empty = automatic (type 0 for none); another amount than the automatic one is a typed one.
     * $was = the amounts the form was opened with: one left as it was is not "typed".
     *
     * @return string[] the typed fields, for setTyped() once the salary is saved
     */
    public static function settle(Salary $salary, array $was = []): array
    {
        $before = Statutory::for($salary);
        $already = self::typed($salary->id);
        $typed = [];
        foreach (self::auto($salary) as $k => $auto) {
            $value = $salary->{$k};
            $left = isset($was[$k]) && ! in_array($k, $already, true) && ! Statutory::differs($value, $was[$k]);
            if ($value !== null && ! $left && Statutory::differs($value, $auto)) {
                $typed[] = $k;
            } else {
                $salary->{$k} = $auto;
            }
        }
        Statutory::follow($salary, $before);

        return $typed;
    }

    /** A paid salary is opened again: keep what was paid, do not work it out anew. */
    public static function keep(Salary $salary): void
    {
        self::setTyped($salary->id, array_keys(array_filter(self::auto($salary),
            fn ($v, $k) => $salary->{$k} !== null && Statutory::differs($salary->{$k}, $v), ARRAY_FILTER_USE_BOTH)));
    }

    private static function all(): array
    {
        return json_decode((string) Setting::get(self::KEY, '{}'), true) ?: [];
    }
}
