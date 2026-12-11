<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Models\User;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = RouteServiceProvider::HOME;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    
    
    public function username()
    {
        return 'username';
    }

    /** Only active accounts may log in (is_active 0 = staff who left). */
    protected function credentials(Request $request)
    {
        return $request->only($this->username(), 'password') + [
            fn ($query) => $query->where('is_active', '!=', 0),
        ];
    }

    /** Say plainly when the password is right but the account was turned off. */
    protected function sendFailedLoginResponse(Request $request)
    {
        $user = User::allBranches()->where($this->username(), $request->input($this->username()))->first();
        $inactive = $user && (int) $user->is_active === 0 && Hash::check((string) $request->input('password'), $user->password);

        throw ValidationException::withMessages([
            $this->username() => [$inactive ? __('This account is inactive. Please ask the admin.') : trans('auth.failed')],
        ]);
    }
}
