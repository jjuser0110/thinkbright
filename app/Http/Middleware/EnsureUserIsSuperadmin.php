<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureUserIsSuperadmin
{
    /** Only the superadmin (the owner, who sees all branches) may continue. */
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user() || ! $request->user()->isSuperadmin()) {
            abort(403, __('You do not have permission to access this page.'));
        }

        return $next($request);
    }
}
