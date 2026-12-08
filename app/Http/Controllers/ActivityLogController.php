<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;

/** Superadmin: who changed what, in which record and when, across all branches. */
class ActivityLogController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request)
    {
        $filters = $request->validate([
            'user' => ['nullable', 'integer'],
            'role' => ['nullable', 'string', 'max:20'],
            'branch' => ['nullable', 'integer'],
            'action' => ['nullable', 'in:'.implode(',', array_keys(ActivityLog::ACTIONS))],
            'type' => ['nullable', 'string', 'max:190'],
            'record' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $query = ActivityLog::with('user', 'branch')->orderByDesc('id')
            ->when($filters['user'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($filters['role'] ?? null, fn ($q, $v) => $q->where('user_role', $v))
            ->when($filters['branch'] ?? null, fn ($q, $v) => $q->where('branch_id', $v))
            ->when($filters['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('subject_type', $v))
            ->when($filters['record'] ?? null, fn ($q, $v) => $q->where('subject_id', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'));

        $page = max(1, (int) $request->query('page', 1));
        $logs = $query->skip(($page - 1) * self::PER_PAGE)->take(self::PER_PAGE + 1)->get();
        $hasMore = $logs->count() > self::PER_PAGE;

        return view('activity_log.index', [
            'logs' => $logs->take(self::PER_PAGE),
            'page' => $page,
            'hasMore' => $hasMore,
            'filters' => $filters,
            'users' => User::allBranches()->whereIn('id', ActivityLog::query()->distinct()->pluck('user_id')->filter())
                ->orderBy('name')->get(['id', 'name', 'role']),
            'types' => ActivityLog::query()->distinct()->orderBy('subject_type')->pluck('subject_type'),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
        ]);
    }
}
