<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LogOutInactiveUser
{
    /**
     * A user who is set to inactive while logged in is logged out on their next page.
     */
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::guard()->user();
        if ($user && (int) $user->is_active === 0) {
            Auth::guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['username' => __('This account is inactive. Please ask the admin.')]);
        }

        return $next($request);
    }
}
