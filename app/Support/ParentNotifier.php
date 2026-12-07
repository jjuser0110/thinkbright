<?php

namespace App\Support;

use App\Models\Account;
use App\Models\Student;
use App\Notifications\ParentUpdate;
use Carbon\Carbon;
use Illuminate\Support\Facades\Notification;

/** Tells a student's parent logins about new bills, payments, and teachers' comments. */
class ParentNotifier
{
    public static function send(int $studentId, string $key, array $params): void
    {
        $student = Student::allBranches()->find($studentId);
        $parents = $student?->parents()->where('is_active', 1)->get();
        if ($parents && $parents->isNotEmpty()) {
            Notification::send($parents, new ParentUpdate($key, $params + ['student' => $student->name], $studentId));
        }
    }

    /** A bill was marked Sent (bill ready) or Paid (payment received, receipt ready). */
    public static function billChanged(Account $account): void
    {
        $month = $account->month;
        if (! $month) {
            return;
        }
        $label = Carbon::create((int) $month->year, (int) $month->month, 1)->format('M Y');
        $total = number_format((float) $account->total, 2);

        if ($account->wasChanged('sent') && $account->sent) {
            self::send($account->student_id, ':student: bill for :month is RM :total', ['month' => $label, 'total' => $total]);
        }
        if ($account->wasChanged('paid') && $account->paid) {
            self::send($account->student_id, ':student: payment for :month received (RM :total). The receipt is ready.', ['month' => $label, 'total' => $total]);
        }
    }
}
