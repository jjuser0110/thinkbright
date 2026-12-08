<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * A login flagged "must change password" (a parent's first login, or after an admin reset)
 * only reaches the change-password page (and logout, language) until the password is changed.
 */
class ForcePasswordChange
{
    private const ALLOWED = ['user.change_password', 'user.changePassword', 'logout', 'locale.switch'];

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user || ! $user->must_change_password) {
            return $next($request);
        }

        $route = $request->route();
        if ($route && $route->named(...self::ALLOWED)) {
            return $next($request);
        }

        return redirect()->route('user.change_password')
            ->with('warning', __('Please change your password before you continue. Your first password is the last 6 digits of your phone number.'));
    }
}
