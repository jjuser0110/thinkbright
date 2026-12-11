<?php

namespace App\Http\Controllers;

use App\Models\Bank;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    /** Password given to newly created teachers; they change it after first login. */
    public const DEFAULT_PASSWORD = '123456789';

    public function index()
    {
        $user = User::with(['branch', 'handlingTeacher'])->whereIn('role', ['teacher', 'admin'])->orderBy('name')->get();
        // The teachers each person handles, by name.
        $handles = User::allBranches()->whereNotNull('handling_teacher_id')->orderBy('name')->get(['name', 'handling_teacher_id'])
            ->groupBy('handling_teacher_id')->map(fn ($g) => $g->pluck('name'));

        return view('user.index', ['user' => $user, 'handles' => $handles]);
    }

    /** Admin: the teachers one person handles and their handling commission for a month. */
    /** The handling teacher's share: % of each completed lesson's teaching commission (one for everyone). */
    public function handlingPercent(Request $request)
    {
        $data = $request->validate(['handling_commission_percent' => ['required', 'numeric', 'min:0', 'max:100']]);
        \App\Models\Setting::set('handling_commission_percent', $data['handling_commission_percent']);

        return redirect()->route('user.index')->with('success', __('Handling commission saved.'));
    }

    public function handling(Request $request, User $user)
    {
        $month = self::month($request);

        return view('user.handling', ['person' => $user, 'month' => $month,
            'handled' => \App\Support\Commission::handlingSummary($user, $month->year, $month->month)]);
    }

    /** ?month=YYYY-MM, default this month. */
    public static function month(Request $request): \Carbon\Carbon
    {
        $value = $request->query('month');

        return is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value)
            ? \Carbon\Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay()
            : now()->startOfMonth();
    }

    public function create()
    {
        $banks = Bank::orderBy('name')->get();

        return view('user.create', compact('banks'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['role'] = $data['role'] ?? 'teacher';
        $data['password'] = Hash::make(self::DEFAULT_PASSWORD);

        User::create($data);

        return redirect()->route('user.index')
            ->with('success', __('Teacher added. Default password: :password', ['password' => self::DEFAULT_PASSWORD]));
    }

    public function edit(User $user)
    {
        $banks = Bank::orderBy('name')->get();

        return view('user.create', compact('user', 'banks'));
    }

    public function update(Request $request, User $user)
    {
        $user->update($this->validated($request, $user));

        return redirect()->route('user.index')->with('success', __('Teacher saved.'));
    }

    public function destroy(User $user)
    {
        if ($user->is(Auth::user()) || $user->role === 'superadmin') {
            return redirect()->route('user.index')->with('error', __('This account cannot be deleted.'));
        }

        $user->delete();

        return redirect()->route('user.index')->with('success', __('Teacher deleted.'));
    }

    public function change_password()
    {
        return view('user.change_password');
    }

    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            'password' => 'required|string|min:6|confirmed',
            'password_confirmation' => 'required',
        ]);

        $user = Auth::user();

        if (! Hash::check($request->current_password, $user->password)) {
            return back()->with('error', __('Current password does not match!'));
        }

        if (Hash::check($request->password, $user->password)) {
            return back()->with('error', __('The new password must be different from the current one.'));
        }

        $wasForced = (bool) $user->must_change_password;
        $user->password = Hash::make($request->password);
        $user->must_change_password = false;
        $user->save();

        if ($wasForced) {
            return redirect()->route($user->isParent() ? 'parent.home' : 'dashboard')->withSuccess(__('Password Changed!'));
        }

        return redirect()->back()->withSuccess(__('Password Changed!'));
    }

    /** Monthly pay fields on the staff form: superadmin only. */
    public const PAY_FIELDS = ['basic_salary', 'allowances', 'epf', 'socso', 'eis', 'income_tax', 'employer_epf', 'employer_socso', 'employer_eis'];

    private function validated(Request $request, ?User $user = null): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'shortname' => ['nullable', 'string', 'max:50'],
            'ic' => ['nullable', 'string', 'max:50'],
            'contact' => ['nullable', 'string', 'max:50'],
            'basic_salary' => ['nullable', 'numeric', 'min:0'],
            'allowances' => ['nullable', 'numeric', 'min:0'],
            'epf' => ['nullable', 'numeric', 'min:0'],
            'socso' => ['nullable', 'numeric', 'min:0'],
            'eis' => ['nullable', 'numeric', 'min:0'],
            'income_tax' => ['nullable', 'numeric', 'min:0'],
            'employer_epf' => ['nullable', 'numeric', 'min:0'],
            'employer_socso' => ['nullable', 'numeric', 'min:0'],
            'employer_eis' => ['nullable', 'numeric', 'min:0'],
            'no_of_annual_leave' => ['nullable', 'integer', 'min:0', 'max:365'],
            'no_of_sick_leave' => ['nullable', 'integer', 'min:0', 'max:365'],
            'handling_teacher_id' => ['nullable', 'integer', Rule::exists('users', 'id'), Rule::notIn([$user?->id])],
            'join_date' => ['nullable', 'date'],
            'probation_months' => ['nullable', 'integer', 'min:0', 'max:24'],
            'company_al_per_month' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'al_carry_forward_limit' => ['nullable', 'numeric', 'min:0', 'max:60'],
            'al_carry_forward_expiry_month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'bank_id' => ['nullable', 'exists:banks,id'],
            'bank_account' => ['nullable', 'string', 'max:50'],
            'is_active' => ['required', 'boolean'],
        ];

        // Only the superadmin may make someone a branch admin.
        if ($request->user()->isSuperadmin() && $user?->role !== 'superadmin') {
            $rules['role'] = ['required', Rule::in(['teacher', 'admin'])];
        }

        // Username is set once on create and shown read-only afterwards.
        if (! $user) {
            $rules['username'] = ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users')];
        }

        $data = $request->validate($rules);
        // Pay is set by the superadmin only: an admin's form has no salary fields, and posted ones are ignored.
        if (! $request->user()->isSuperadmin()) {
            $data = array_diff_key($data, array_flip(self::PAY_FIELDS));
        }

        return $data;
    }
}
