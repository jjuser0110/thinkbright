<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Which branch the logged-in user is working in.
 *
 * - Teachers are always locked to their own branch (users.branch_id).
 * - An admin works in one of the branches given to them (User::branchIds) and, with more than one, picks it
 *   in the top bar; a branch that is not theirs is never used, whatever is in the session.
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

        $mine = $user->branchIds();
        $picked = $user->isAdmin() ? self::selectedId() : null;
        if ($picked && in_array($picked, $mine, true)) {
            return $picked;
        }

        return in_array((int) $user->branch_id, $mine, true) ? (int) $user->branch_id : ($mine[0] ?? 0);
    }

    /** Branch picked in the top bar (null = none picked: all branches for the superadmin). */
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

    /** Branches offered in the top bar: all for the superadmin, their own for an admin with more than one. */
    public static function switchable(): \Illuminate\Support\Collection
    {
        $user = self::user();
        if ($user?->isSuperadmin()) {
            return Branch::options(self::filterId());
        }
        $ids = $user?->isAdmin() ? $user->branchIds() : [];

        return count($ids) > 1 ? Branch::whereIn('id', $ids)->orderBy('name')->get() : collect();
    }

    /** True when the user may look at any branch or all of them (only the superadmin). */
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
     * admin / teacher -> the branch they are working in;
     * superadmin -> the "branch_id" chosen on the form, else the branch picked in the top bar;
     * nobody logged in (seeders) or nothing chosen -> the first branch.
     */
    public static function forNewRecord(): ?int
    {
        $user = self::user();
        if ($user && ! $user->isSuperadmin()) {
            return self::filterId() ?: null;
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
