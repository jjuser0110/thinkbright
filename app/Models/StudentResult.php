<?php

namespace App\Models;

use App\Models\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * One exam of a student: month, name and [{subject, mark, grade}]. No branch of its own: it is always
 * reached through the student, so it moves with the student.
 */
class StudentResult extends Model
{
    protected $fillable = ['student_id', 'month', 'exam', 'subjects', 'note', 'entered_by'];

    protected $casts = ['month' => 'date', 'subjects' => 'array'];

    /** False until the table exists (database update not run yet): the pages stay hidden. */
    public static function ready(): bool
    {
        return \Illuminate\Support\Facades\Schema::hasTable('student_results');
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function enteredBy()
    {
        return $this->belongsTo(User::class, 'entered_by')->withoutGlobalScope(BranchScope::class);
    }

    /** A student's exams, oldest first (read from left to right). */
    public static function of(int $studentId): Collection
    {
        return self::with('enteredBy')->where('student_id', $studentId)->orderBy('month')->orderBy('id')->get();
    }

    /** "Jun 2026" */
    public function label(): string
    {
        return $this->month->translatedFormat('M Y');
    }

    /** subject => [mark, grade] */
    public function bySubject(): array
    {
        return collect($this->subjects)->mapWithKeys(fn ($s) => [$s['subject'] => [$s['mark'] ?? null, $s['grade'] ?? null]])->all();
    }

    /**
     * The students whose results a user sees and types in. Admins: all of their branch. A teacher: those in
     * their running 1-to-1 and secondary classes, and the daycare students (every teacher marks their attendance too).
     */
    public static function studentsFor(User $user)
    {
        if ($user->isAdmin()) {
            return Student::query();
        }

        return Student::where(fn ($q) => $q
            ->whereIn('id', OneToOneClass::where('teacher_id', $user->id)->currentlyActive()->select('student_id'))
            ->when(SecondaryClass::ready(), fn ($w) => $w->orWhereIn('id', SecondaryEnrolment::allBranches()
                ->whereIn('secondary_class_id', SecondaryClass::where('teacher_id', $user->id)->running()->select('id'))
                ->whereDate('start_date', '<=', today())->where(fn ($e) => $e->whereNull('end_date')->orWhereDate('end_date', '>=', today()))->select('student_id')))
            ->orWhere('daycare', true));
    }

    /** Admins delete any result, a teacher only those they typed in. */
    public function canDelete(User $user): bool
    {
        return $user->isAdmin() || (int) $this->entered_by === (int) $user->id;
    }
}
