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
    /** Teachers only. Admin logins are on the Admins page (AdminAccountController), so nothing here can open or make one. */
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $user = $request->route('user');
            abort_if($user instanceof User && ! $user->isTeacher(), 404);

            return $next($request);
        });
    }

    public function index()
    {
        $user = User::with(['branch', 'handlingTeacher'])->teachers()->orderBy('name')->get();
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
        $password = $request->validate(['password' => ['required', 'string', 'min:8', 'max:100', 'different:username']])['password'];
        $user = new User(['role' => 'teacher'] + $data);
        $user->password = Hash::make($password);
        $user->save();
        $this->saveContributions($request, $user);

        return redirect()->route('user.index')
            ->with('success', __('Teacher added.'));
    }

    /** Everything about one staff member on one page: details, pay, payslips, leave, classes, teachers handled. */
    public function show(User $user)
    {
        $classes = $user->oneToOneClasses()->with('student')->orderByDesc('is_active')->orderByDesc('start_date')->get();

        return view('user.show', [
            'user' => $user->load(['branch', 'bank', 'handlingTeacher']),
            // Pay: who may see it is the same as on the staff form and in Payroll.
            'salaries' => \App\Support\Statutory::canSet(auth()->user(), $user)
                ? \App\Models\Salary::where('user_id', $user->id)->orderByRaw('CAST(year AS UNSIGNED) DESC, CAST(month AS UNSIGNED) DESC')->limit(12)->get() : collect(),
            'leaves' => $user->leaveApplications()->whereDate('end_date', '>=', today()->subYear())->orderByDesc('start_date')->get(),
            'classes' => $classes,
            // Classes in another branch are listed, but only this branch's can be opened.
            'canOpen' => \App\Models\OneToOneClass::whereKey($classes->modelKeys())->pluck('id')->all(),
            'handled' => User::where('handling_teacher_id', $user->id)->orderBy('name')->get(),
        ]);
    }

    public function edit(User $user)
    {
        $banks = Bank::orderBy('name')->get();

        return view('user.create', compact('user', 'banks'));
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);
        $password = $request->validate(['password' => ['nullable', 'string', 'min:8', 'max:100', Rule::notIn([$user->username])]])['password'] ?? null;
        $before = clone $user;
        $user->fill($data);
        if (User::hasLastDay() && $user->isDirty('is_active')) {
            if (! $user->is_active) {
                $user->last_day ??= today();
            } elseif (! $user->isDirty('last_day')) {
                $user->last_day = null;   // back again
            }
        }
        if ($password) {
            // "Remember me" logins made with the old password end too.
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => \Illuminate\Support\Str::random(60)]);
        }
        $madeInactive = $user->isDirty('is_active') && ! $user->is_active;
        $user->save();
        if ($user->wasChanged(['join_date', 'last_day'])) {
            \App\Support\Payroll::followDays($user, $before);
        }
        $this->saveContributions($request, $user);
        $back = redirect()->route('user.index')->with('success', __('Teacher saved.'));
        // Made Inactive with classes still running: nothing is moved by itself, the admin picks the new teacher.
        if ($madeInactive && $user->role === 'teacher') {
            $left = \App\Support\TeacherStatus::classesToHandOver($user);
            $pickups = \App\Support\TeacherStatus::pickups($user);
            $todo = array_filter([$left->isNotEmpty() ? __(':name still teaches :n class(es): give them a new teacher: :list.', ['name' => $user->name, 'n' => $left->count(), 'list' => $left->pluck('label')->implode('; ')]) : null,
                $pickups ? __(':name still picks up :n student(s) in Transport: choose someone else.', ['name' => $user->name, 'n' => $pickups]) : null]);
            if ($todo) {
                $back->with('warning', implode(' ', $todo));
            }
        }

        return $back;
    }

    public function change_password()
    {
        return view('user.change_password');
    }

    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            // As on the forms where the admin sets it: 8, a parent 6 (the last 6 digits of the phone).
            'password' => ['required', 'string', 'min:'.($request->user()->isParent() ? 6 : 8), 'max:100', 'confirmed'],
            'password_confirmation' => 'required',
        ]);

        $user = Auth::user();

        if (! Hash::check($request->current_password, $user->password)) {
            return back()->with('error', __('Current password does not match!'));
        }

        if (Hash::check($request->password, $user->password)) {
            return back()->with('error', __('The new password must be different from the current one.'));
        }

        $user->password = Hash::make($request->password);
        $user->save();

        return redirect()->back()->withSuccess(__('Password Changed!'));
    }

    /** EPF, SOCSO and EIS on / off and the person's own %. */
    private function saveContributions(Request $request, User $user): void
    {
        if (! \App\Support\Statutory::canSet($request->user(), $user) || ! $request->has('contributions')) {
            return;
        }
        $own = [];
        foreach (array_keys(\App\Support\Statutory::GROUPS) as $g) {
            $own[$g] = $request->boolean("contributions.$g");
            foreach (["{$g}_employee", "{$g}_employer"] as $k) {
                $v = $request->input("contributions.$k");
                $own[$k] = $v === null || $v === '' ? null : (float) $v;
            }
        }
        \App\Support\Statutory::saveOwn($user->id, $own);
    }

    /** Monthly pay fields on the staff form: see Statutory::canSet. */
    public const PAY_FIELDS = ['basic_salary', 'allowances', 'income_tax'];

    /**
     * Teachers who can be this teacher's handling teacher: active teachers of the same branch (not the teacher).
     * A current handling teacher from another branch is kept in the list (flagged other_branch) so saving does not drop it.
     */
    public static function handlerOptions(?User $user): \Illuminate\Support\Collection
    {
        $branch = $user?->branch_id ?? \App\Support\BranchContext::forNewRecord();
        $list = User::allBranches()->teachers()->where('is_active', 1)->where('branch_id', $branch)
            ->when($user, fn ($q) => $q->whereKeyNot($user->id))->orderBy('name')->get(['id', 'name', 'branch_id']);
        if ($user?->handling_teacher_id && ! $list->contains('id', $user->handling_teacher_id)
            && $current = User::allBranches()->with('branch')->find($user->handling_teacher_id)) {
            $current->other_branch = true;
            $list->prepend($current);
        }

        return $list;
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'shortname' => ['nullable', 'string', 'max:50'],
            'ic' => ['nullable', 'string', 'max:50'],
            'contact' => ['nullable', 'string', 'max:50'],
            'basic_salary' => ['nullable', 'numeric', 'min:0'],
            'allowances' => ['nullable', 'numeric', 'min:0'],
            'income_tax' => ['nullable', 'numeric', 'min:0'],
            'contributions' => ['sometimes', 'array'],
            'contributions.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'no_of_annual_leave' => ['nullable', ...User::halfLeaveDays() ? ['numeric', 'multiple_of:0.5'] : ['integer'], 'min:0', 'max:365'],
            'no_of_sick_leave' => ['nullable', ...User::halfLeaveDays() ? ['numeric', 'multiple_of:0.5'] : ['integer'], 'min:0', 'max:365'],
            // Same branch only (a handling teacher already set from another branch may stay as it is).
            'handling_teacher_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'teacher'), Rule::notIn([$user?->id]),
                function ($attr, $value, $fail) use ($user) {
                    if ($value && (int) $value !== (int) $user?->handling_teacher_id && ! self::handlerOptions($user)->contains('id', (int) $value)) {
                        $fail(__('Pick a teacher of the same branch.'));
                    }
                }],
            'handling_commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'join_date' => ['nullable', 'date'],
            ...User::hasLastDay() ? ['last_day' => ['nullable', 'date', ...$request->filled('join_date') ? ['after_or_equal:join_date'] : []]] : [],
            'probation_months' => ['nullable', 'integer', 'min:0', 'max:24'],
            'company_al_per_month' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'al_carry_forward_limit' => ['nullable', 'numeric', 'min:0', 'max:60'],
            'al_carry_forward_expiry_month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'bank_id' => ['nullable', 'exists:banks,id'],
            'bank_account' => ['nullable', 'string', 'max:50'],
            'is_active' => ['required', 'boolean'],
        ];

        // Username is set once on create and shown read-only afterwards.
        if (! $user) {
            $rules['username'] = ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users')];
        }

        $data = $request->validate($rules);
        unset($data['contributions']);   // not columns: see saveContributions()
        if (array_key_exists('handling_teacher_id', $data) && ! $data['handling_teacher_id']) {
            $data['handling_commission_percent'] = null;   // nobody handles this teacher
        }
        // Not allowed: the form has no pay fields, and posted ones are ignored.
        if (! \App\Support\Statutory::canSet($request->user(), $user)) {
            $data = array_diff_key($data, array_flip([...self::PAY_FIELDS, 'handling_commission_percent']));
        }

        return $data;
    }
}
