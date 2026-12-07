<?php

namespace App\Models;

use App\Models\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Model;

/** A teacher's short note on a student, any time (e.g. "Big improvement in this week's test"). */
class StudentNote extends Model
{
    use Concerns\BelongsToBranch;

    protected $fillable = ['student_id', 'teacher_id', 'note'];

    protected static function booted(): void
    {
        static::created(fn (StudentNote $n) => \App\Support\ParentNotifier::send($n->student_id, ':student: new note from :teacher', ['teacher' => $n->teacher?->name]));
    }

    public function teacher()
    {
        return $this->belongsTo(User::class, 'teacher_id')->withoutGlobalScope(BranchScope::class);
    }

    public function inheritedBranchId(): ?int
    {
        return $this->student_id ? Student::allBranches()->whereKey($this->student_id)->value('branch_id') : null;
    }
}
