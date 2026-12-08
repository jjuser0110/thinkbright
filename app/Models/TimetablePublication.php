<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The published copy of one week of the 1-to-1 timetable for one branch.
 * version 1 = Published, 2+ = Updated (published again after changes).
 */
class TimetablePublication extends Model
{
    protected $fillable = ['branch_id', 'week_start', 'version', 'sessions', 'published_by', 'published_at'];

    protected $casts = ['week_start' => 'date', 'sessions' => 'array', 'published_at' => 'datetime'];

    public function publisher()
    {
        return $this->belongsTo(User::class, 'published_by')->withoutGlobalScopes();
    }

    public function statusLabel(): string
    {
        return $this->version > 1 ? __('Updated') : __('Published');
    }

    /**
     * Published sessions of a week for a teacher or a student (any branch), or null when
     * nothing is published for that week yet.
     */
    public static function rowsFor(CarbonInterface $weekStart, ?int $teacherId = null, ?int $studentId = null): ?Collection
    {
        $pubs = self::whereDate('week_start', $weekStart->toDateString())->get();
        if ($pubs->isEmpty()) {
            return null;
        }

        return $pubs->flatMap(fn ($p) => $p->sessions)
            ->when($teacherId, fn ($c) => $c->where('teacher_id', $teacherId))
            ->when($studentId, fn ($c) => $c->where('student_id', $studentId))
            ->sortBy(fn ($r) => $r['date'].' '.$r['start'])->values();
    }
}
