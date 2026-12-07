<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * A parent login only reaches the parent pages (and logout, language, password, notifications).
 * Every other page is for staff; the dashboard and home send a parent to their own page.
 */
class KeepParentsInParentArea
{
    private const ALLOWED = ['parent.*', 'logout', 'locale.switch', 'user.change_password', 'user.changePassword', 'notifications.*'];

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user || ! $user->isParent()) {
            return $next($request);
        }

        $route = $request->route();
        if ($route && $route->named(...self::ALLOWED)) {
            return $next($request);
        }
        if (! $route || ! $route->getName() || $route->named('dashboard', 'login')) {
            return redirect()->route('parent.home');
        }

        abort(403, __('You do not have permission to access this page.'));
    }
}
