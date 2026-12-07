<?php

namespace App\Models;

use App\Models\Scopes\BranchScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** A teacher's monthly comment on a student (progress, things to work on). Parents see it. */
class StudentComment extends Model
{
    use Concerns\BelongsToBranch;

    protected $fillable = ['student_id', 'teacher_id', 'year', 'month', 'comment'];

    protected static function booted(): void
    {
        static::created(fn (StudentComment $c) => \App\Support\ParentNotifier::send($c->student_id, ':student: new comment from :teacher for :month',
            ['teacher' => $c->teacher?->name, 'month' => $c->monthLabel()]));
    }

    public function student()
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(BranchScope::class);
    }

    public function teacher()
    {
        return $this->belongsTo(User::class, 'teacher_id')->withoutGlobalScope(BranchScope::class);
    }

    public function inheritedBranchId(): ?int
    {
        return $this->student_id ? Student::allBranches()->whereKey($this->student_id)->value('branch_id') : null;
    }

    /**
     * A student's monthly comments and anytime notes, newest first: the last 12 months, or all.
     * Each item: date (for sorting), label, teacher, text, kind (comment | note).
     *
     * @return array{0: \Illuminate\Support\Collection, 1: bool}  items, and whether older ones exist
     */
    public static function forStudent(int $studentId, bool $all = false): array
    {
        $from = now()->subMonths(11)->startOfMonth();
        $fromYm = $from->year * 100 + $from->month;
        $comments = self::allBranches()->with('teacher')->where('student_id', $studentId);
        $notes = StudentNote::allBranches()->with('teacher')->where('student_id', $studentId);
        $older = ! $all && ((clone $comments)->whereRaw('year * 100 + month < ?', [$fromYm])->exists()
            || (clone $notes)->where('created_at', '<', $from)->exists());

        $items = $comments->when(! $all, fn ($q) => $q->whereRaw('year * 100 + month >= ?', [$fromYm]))->get()
            ->map(fn ($c) => ['date' => \Carbon\Carbon::create($c->year, $c->month, 1)->endOfMonth(), 'label' => $c->monthLabel(),
                'teacher' => $c->teacher?->name, 'text' => $c->comment, 'kind' => 'comment'])
            ->concat($notes->when(! $all, fn ($q) => $q->where('created_at', '>=', $from))->get()
                ->map(fn ($n) => ['date' => $n->created_at, 'label' => $n->created_at->format('d M Y'),
                    'teacher' => $n->teacher?->name, 'text' => $n->note, 'kind' => 'note']))
            ->sortByDesc(fn ($i) => $i['date']->timestamp)->values();

        return [$items, $older];
    }

    public function monthLabel(): string
    {
        return Carbon::create($this->year, $this->month, 1)->translatedFormat('F Y');
    }
}
