<?php

namespace App\Support;

use App\Http\Controllers\SecondaryClassController;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\MakeupLesson;
use App\Models\Scopes\BranchScope;
use App\Models\SecondaryClass;
use App\Models\SecondaryMakeup;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * A student made Inactive stops their classes (history kept); made Active again, the admin is told what was
 * stopped so they can add it back (nothing is added back by itself).
 */
class StudentStatus
{
    /** Stop every running or coming 1-to-1 class and secondary place. Returns lines for the message. */
    public static function stopClasses(Student $student): array
    {
        $today = today();
        $lines = [];
        foreach ($student->oneToOneClasses()->with('teacher')->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today))->get() as $c) {
            // Not started yet: switched off. Running: ends today (today's lesson stays).
            $c->start_date && $c->start_date->gt($today) ? $c->update(['is_active' => false]) : $c->update(['end_date' => $today->toDateString()]);
            $lines[] = __('1-to-1').' '.$c->subject.($c->teacher ? ' ('.$c->teacher->name.')' : '');
        }
        if (SecondaryClass::ready()) {
            foreach ($student->secondaryEnrolments()->allBranches()->with('secondaryClass')
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>', $today))->get() as $e) {
                SecondaryClassController::stop($e);
                $lines[] = __('Secondary').' '.($e->secondaryClass ? $e->secondaryClass->label() : '');
            }
        }

        return $lines;
    }

    /** Make-ups still booked after today for the student: left alone, the admin decides. */
    public static function bookedMakeups(Student $student): array
    {
        $after = today()->toDateString();
        $lines = MakeupLesson::allBranches()->with('oneToOneClass')->where('student_id', $student->id)->where('status', 'scheduled')
            ->whereDate('makeup_date', '>', $after)->get()
            ->map(fn ($m) => ($m->oneToOneClass->subject ?? __('1-to-1')).' '.$m->makeup_date->format('d/m'));
        if (SecondaryMakeup::ready()) {
            $lines = $lines->concat(SecondaryMakeup::allBranches()->with('secondaryClass')->where('student_id', $student->id)
                ->where('status', 'scheduled')->whereDate('makeup_date', '>', $after)->get()
                ->map(fn ($m) => ($m->secondaryClass->subject ?? __('Secondary')).' '.$m->makeup_date->format('d/m')));
        }

        return $lines->all();
    }

    /** Unpaid bills of the months after this one, earliest first (this month's bill always stays). */
    public static function laterBills(Student $student): Collection
    {
        return self::afterThisMonth(Account::allBranches()->where('student_id', $student->id)->whereNull('paid'));
    }

    /** Take the later unpaid bills away. They come back when the student is made Active again. */
    public static function cancelLaterBills(Student $student): array
    {
        $bills = self::laterBills($student);
        $bills->each->delete();

        return self::billNames($bills);
    }

    /** Active again: the later bills taken away since the student was made Inactive. */
    public static function restoreLaterBills(Student $student): array
    {
        if (! $log = self::inactiveLog($student)) {
            return [];
        }
        $have = self::afterThisMonth(Account::allBranches()->where('student_id', $student->id))->map(fn ($a) => self::monthOf($a));
        $bills = self::afterThisMonth(Account::allBranches()->onlyTrashed()->where('student_id', $student->id)->whereNull('paid')
            ->where('deleted_at', '>=', $log->created_at))->reject(fn ($a) => $have->contains(self::monthOf($a)))->unique(fn ($a) => self::monthOf($a));
        $bills->each->restore();

        return self::billNames($bills);
    }

    /** "Jan 2027 (RM 350.00)" */
    public static function billNames(Collection $bills): array
    {
        return $bills->map(fn ($a) => Carbon::parse(self::monthOf($a).'-01')->format('M Y').' (RM '.number_format((float) $a->total, 2).')')->values()->all();
    }

    private static function afterThisMonth($query): Collection
    {
        return $query->with(['month' => fn ($q) => $q->withoutGlobalScope(BranchScope::class)])->get()
            ->filter(fn ($a) => $a->month && self::monthOf($a) > now()->format('Y-m'))->sortBy(fn ($a) => self::monthOf($a))->values();
    }

    private static function monthOf(Account $a): string
    {
        return sprintf('%04d-%02d', (int) $a->month->year, (int) $a->month->month);
    }

    /** The log line of the last time the student was made Inactive. */
    private static function inactiveLog(Student $student): ?ActivityLog
    {
        return ActivityLog::query()->where('subject_type', Student::class)->where('subject_id', $student->id)
            ->where('action', 'updated')->where('changes', 'like', '%"is_active"%')->latest('id')->get()
            ->first(fn ($l) => ! ($l->changes['is_active'][1] ?? true));
    }

    /** Classes stopped since the student was last made Inactive. */
    public static function stoppedSinceInactive(Student $student): array
    {
        if (! $log = self::inactiveLog($student)) {
            return [];
        }
        $from = $log->created_at->toDateString();
        $lines = $student->oneToOneClasses()->with('teacher')
            ->where(fn ($q) => $q->whereDate('end_date', '>=', $from)->orWhere(fn ($w) => $w->where('is_active', false)->whereDate('updated_at', '>=', $from)))
            ->get()->map(fn ($c) => __('1-to-1').' '.$c->subject.($c->teacher ? ' ('.$c->teacher->name.')' : ''));
        if (SecondaryClass::ready()) {
            $lines = $lines->concat($student->secondaryEnrolments()->allBranches()->with('secondaryClass')->whereDate('end_date', '>=', $from)->get()
                ->map(fn ($e) => __('Secondary').' '.($e->secondaryClass ? $e->secondaryClass->label() : '')));
        }

        return $lines->unique()->values()->all();
    }
}
