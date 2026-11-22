<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Support\Captcha;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    use AuthenticatesUsers;

    /** Where to redirect users after login. */
    protected $redirectTo = RouteServiceProvider::HOME;

    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    public function username()
    {
        return 'username';
    }

    /** Fresh captcha image (a new code each time it is requested). */
    public function captcha(Captcha $captcha)
    {
        return response($captcha->image(), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    /** Username, password and captcha are required; the captcha is checked before the password. */
    protected function validateLogin(Request $request)
    {
        $request->validate([
            $this->username() => 'required|string',
            'password' => 'required|string',
            'captcha' => 'required|string',
        ], [
            'captcha.required' => __('Please enter the code shown in the picture.'),
        ]);

        // Report a lockout before looking at the captcha, so a locked-out user sees why.
        if ($this->hasTooManyLoginAttempts($request)) {
            $this->fireLockoutEvent($request);
            $this->sendLockoutResponse($request);
        }

        if (! app(Captcha::class)->check($request->input('captcha'))) {
            // A wrong code also counts towards the 5-attempts-per-minute lockout.
            $this->incrementLoginAttempts($request);

            throw ValidationException::withMessages([
                'captcha' => __('The code is incorrect or has expired. Please try the new code.'),
            ]);
        }
    }
}
