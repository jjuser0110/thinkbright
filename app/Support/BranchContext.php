<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Which branch the logged-in user is working in.
 *
 * - Admins and teachers are always locked to their own branch (users.branch_id).
 * - The superadmin (the boss) sees every branch, or picks one branch in the top bar;
 *   that choice is kept in the session.
 * - With nobody logged in (console, seeders, login page) nothing is filtered.
 */
class BranchContext
{
    public const SESSION_KEY = 'branch_id';

    /** The logged-in user, but only once it is loaded, so the User scope never calls itself. */
    public static function user(): ?User
    {
        $guard = Auth::guard();

        return $guard->hasUser() ? $guard->user() : null;
    }

    /**
     * Branch id that queries are filtered by, or null for "do not filter".
     * A non-superadmin without a branch gets 0, which matches nothing.
     */
    public static function filterId(): ?int
    {
        $user = self::user();
        if (! $user) {
            return null;
        }
        if ($user->isSuperadmin()) {
            return self::selectedId();
        }

        return (int) ($user->branch_id ?? 0);
    }

    /** Branch the superadmin picked in the top bar (null = all branches). */
    public static function selectedId(): ?int
    {
        $id = app()->bound('session.store') && app('session.store')->isStarted()
            ? app('session.store')->get(self::SESSION_KEY)
            : null;

        return $id ? (int) $id : null;
    }

    public static function select(?int $branchId): void
    {
        $branchId
            ? session()->put(self::SESSION_KEY, $branchId)
            : session()->forget(self::SESSION_KEY);
    }

    /** True when the superadmin is looking at all branches at once. */
    public static function viewingAll(): bool
    {
        return self::filterId() === null && (bool) self::user()?->isSuperadmin();
    }

    /** True when the user may choose a branch (only the superadmin). */
    public static function canChoose(): bool
    {
        return (bool) self::user()?->isSuperadmin();
    }

    /** The branch now being viewed, or null for all branches. */
    public static function current(): ?Branch
    {
        $id = self::filterId();

        return $id ? Branch::find($id) : null;
    }

    /**
     * Branch for a new record when none was set:
     * admin / teacher -> their own branch;
     * superadmin -> the "branch_id" chosen on the form, else the branch picked in the top bar;
     * nobody logged in (seeders) or nothing chosen -> the first branch.
     */
    public static function forNewRecord(): ?int
    {
        $user = self::user();
        if ($user && ! $user->isSuperadmin()) {
            return $user->branch_id;
        }
        if ($user) {
            $chosen = (int) request()->input('branch_id');
            if ($chosen && Branch::whereKey($chosen)->exists()) {
                return $chosen;
            }
            if ($selected = self::selectedId()) {
                return $selected;
            }
        }

        return self::defaultId();
    }

    public static function defaultId(): ?int
    {
        return Branch::orderBy('id')->value('id');
    }
}
