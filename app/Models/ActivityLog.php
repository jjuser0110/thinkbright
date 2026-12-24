<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One change made by a logged-in user: who, what (created / updated / deleted, with old and
 * new values), which record and when. Written by App\Support\ActivityRecorder; never edited.
 * Not branch-scoped: only the superadmin reads it, across all branches.
 */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = ['created' => 'Created', 'updated' => 'Updated', 'deleted' => 'Deleted'];

    protected $guarded = ['id'];

    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class)->withoutGlobalScopes();
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    /** "Student", "Leave Application", ... from the model class. */
    public function subjectName(): string
    {
        return self::typeName($this->subject_type);
    }

    /** A column as people read it: "monthly_fee" => "Monthly fee", "teacher_id" => "Teacher". */
    public static function fieldName(string $column): string
    {
        return __(ucfirst(str_replace('_', ' ', preg_replace('/(?<=.)_id$/', '', $column))));
    }

    public static function typeName(string $class): string
    {
        return trim(preg_replace('/(?<!^)[A-Z]/', ' $0', class_basename($class)));
    }
}
