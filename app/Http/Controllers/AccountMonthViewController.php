<?php

namespace App\Http\Controllers;

use App\Models\AccountMonth;

/**
 * Read-only monthly account: for looking at and copying bills (e.g. into a message to a parent).
 * Nothing is edited here: a student's name or an amount links to the place where it comes from.
 */
class AccountMonthViewController extends Controller
{
    public function show(AccountMonth $account_month)
    {
        $account_month->load(['accounts.student', 'branch']);
        $accounts = $account_month->accounts->sortBy(fn ($a) => mb_strtolower($a->student?->name ?? ''))->values();
        $items = ReceiptController::ITEMS;
        // Only the columns used this month.
        $columns = array_filter($items, fn ($col) => $accounts->contains(fn ($a) => (float) $a->{$col} != 0), ARRAY_FILTER_USE_KEY);

        return view('account_month.view', [
            'month' => $account_month,
            'accounts' => $accounts,
            'columns' => $columns,
            'label' => \Carbon\Carbon::create((int) $account_month->year, (int) $account_month->month, 1)->format('F Y'),
        ]);
    }

    /** Where an amount comes from, to edit it at its source. */
    public static function sourceUrl(string $column, $account): string
    {
        $student = $account->student_id;

        return match ($column) {
            'tuition', 'food', 'transport' => route('student.edit', $student),
            'one_to_one' => route('student.show', $student),
            default => route('account_month.edit', $account->account_month_id).'#row-'.$account->id,
        };
    }
}
