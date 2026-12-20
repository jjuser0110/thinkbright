<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\RunningNo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

/**
 * Records every create / update / delete of an App\Models model made by a logged-in user
 * (admin, teacher or parent) into activity_logs. Changes made without a login (artisan,
 * seeders) are not recorded.
 */
class ActivityRecorder
{
    /** Models not worth a log line (internal counters, the log itself). */
    private const SKIP_MODELS = [ActivityLog::class, RunningNo::class];

    /** Columns never logged. */
    private const IGNORED = ['updated_at', 'created_at', 'remember_token', 'last_login_at'];

    /** Columns logged as "***" only (so the log shows that they changed). */
    private const SECRET = ['password'];

    public static function register(): void
    {
        foreach (['created', 'updated', 'deleted'] as $action) {
            Event::listen('eloquent.'.$action.': *', function (string $event, array $data) use ($action) {
                if (($model = $data[0] ?? null) instanceof Model) {
                    self::record($action, $model);
                }
            });
        }
    }

    /** An update that is not a column of the row itself: ['field' => [old, new]]. */
    public static function note(Model $model, array $changes): void
    {
        if (Auth::user()) {
            self::write('updated', $model, $changes);
        }
    }

    public static function record(string $action, Model $model): void
    {
        $user = Auth::user();
        $class = get_class($model);
        if (! $user || ! str_starts_with($class, 'App\\Models\\') || in_array($class, self::SKIP_MODELS, true)) {
            return;
        }

        $changes = match ($action) {
            'created' => self::pairs([], $model->getAttributes()),
            'updated' => self::pairs(array_intersect_key($model->getOriginal(), $model->getChanges()), $model->getChanges()),
            'deleted' => self::pairs($model->getAttributes(), []),
        };
        if ($action === 'updated' && ! $changes) {
            return;
        }

        self::write($action, $model, $changes);
    }

    private static function write(string $action, Model $model, array $changes): void
    {
        $user = Auth::user();
        $class = get_class($model);
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        ActivityLog::create([
            'user_id' => $user->getKey(),
            'user_role' => $user->role,
            'branch_id' => $model->getAttribute('branch_id') ?? ($user->role === 'admin' ? BranchContext::filterId() : $user->branch_id),
            'action' => $action,
            'subject_type' => $class,
            'subject_id' => $model->getKey(),
            'subject_label' => self::label($model),
            'changes' => $changes ?: null,
            'ip' => $request?->ip(),
            'url' => $request ? Str::limit($request->path(), 250, '') : null,
        ]);
    }

    /** ['field' => [old, new]] for every field that differs. */
    private static function pairs(array $old, array $new): array
    {
        $out = [];
        foreach (array_keys($old + $new) as $key) {
            if (in_array($key, self::IGNORED, true)) {
                continue;
            }
            $before = $old[$key] ?? null;
            $after = $new[$key] ?? null;
            if (in_array($key, self::SECRET, true)) {
                $out[$key] = [$before === null ? null : '***', $after === null ? null : '***'];
                continue;
            }
            if ($before === null && $after === null) {
                continue;
            }
            // Lists (e.g. a lunch day's students) are compared as JSON.
            $before = is_array($before) ? json_encode($before) : $before;
            $after = is_array($after) ? json_encode($after) : $after;
            if ($before !== null && $after !== null && (string) $before === (string) $after) {
                continue;
            }
            $out[$key] = [self::short($before), self::short($after)];
        }

        return $out;
    }

    private static function short($value)
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return is_string($value) ? Str::limit($value, 300) : $value;
    }

    private static function label(Model $model): ?string
    {
        foreach (['name', 'title', 'subject', 'username'] as $field) {
            if (is_string($value = $model->getAttribute($field)) && $value !== '') {
                return Str::limit($value, 190);
            }
        }

        return null;
    }
}
