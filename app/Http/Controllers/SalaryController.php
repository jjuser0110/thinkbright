<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Spatie\Browsershot\Browsershot;
use Illuminate\Http\Request;
use App\Models\Salary;
use App\Models\User;
use App\Support\SalaryCommission;
use Carbon\Carbon;

class SalaryController extends Controller
{
    /** Admins have Payroll for their own branch, but never the salary of a superadmin or an admin (old ones stay for the superadmin). */
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $salary = $request->route('salary');
            if ($salary) {
                abort_unless($this->salaries()->whereKey($salary instanceof Salary ? $salary->getKey() : $salary)->exists(), 404);
            }

            return $next($request);
        });
    }

    /** The salaries this user may see. */
    private function salaries()
    {
        return Salary::query()->when(! auth()->user()->isSuperadmin(),
            fn ($q) => $q->whereNotIn('user_id', User::allBranches()->whereIn('role', ['superadmin', 'admin'])->select('id')));
    }

    /** The person a salary is made for: an admin can only choose staff of the own branch. */
    private function person(int $id): User
    {
        $user = (auth()->user()->isSuperadmin() ? User::allBranches() : User::query())->find($id);
        abort_unless($user && \App\Support\Statutory::canSet(auth()->user(), $user), 403);

        return $user;
    }

    /** A payroll month: not later than this month (its lessons are not taught yet). $keep = a month the salary already has. */
    private function monthRule(?string $keep = null): array
    {
        return ['required', 'date_format:Y-m', function ($attribute, $value, $fail) use ($keep) {
            if ($value > now()->format('Y-m') && $value !== $keep) {
                $fail(__('Payroll cannot be made for a month that has not started.'));
            }
        }];
    }

    /** Only the bank accounts offered in the form. */
    private function ownAccount(): \Illuminate\Validation\Rules\In
    {
        return \Illuminate\Validation\Rule::in(\App\Models\BankAccount::pluck('id')->all());
    }

    public function index(Request $request)
    {
        // One row per month, like Monthly Account; "Open" shows that month's sheet.
        $months = $this->salaries()->with('branch')->get(['branch_id', 'year', 'month', 'net_pay', 'paid_at'])
            // All branches at once: one row per month for the whole company; one branch: that branch's months.
            ->groupBy(fn ($s) => sprintf('%04d-%02d', (int) $s->year, (int) $s->month))
            ->map(fn ($rows, $key) => [
                'ym' => $key,
                'branches' => $rows->pluck('branch.name')->filter()->unique()->sort()->values(),
                'count' => $rows->count(),
                'total' => $rows->sum(fn ($s) => (float) $s->net_pay),
                'paid' => $rows->whereNotNull('paid_at')->sum(fn ($s) => (float) $s->net_pay),
                'unpaid' => $rows->whereNull('paid_at')->sum(fn ($s) => (float) $s->net_pay),
                'unpaidCount' => $rows->whereNull('paid_at')->count(),
            ])->sortKeysDesc()->values();
        // "New month": the one after the latest, up to this month. Later months made earlier by mistake do not count.
        $latest = $months->pluck('ym')->first(fn ($ym) => $ym <= now()->format('Y-m'));
        $next = $latest ? Carbon::createFromFormat('Y-m-d', $latest.'-01')->addMonth()->format('Y-m') : now()->subMonthNoOverflow()->format('Y-m');
        $next = $next > now()->format('Y-m') ? null : $next;

        return view('salary.index', ['months' => $months, 'next' => $next]);
    }

    public function create()
    {
        return view('salary.create', ['teacher' => $this->choices()]);
    }

    /** Staff for the salary form (parents have logins too, but no pay); always with the person the salary is for. */
    private function choices(?Salary $salary = null)
    {
        $staff = User::teachers()->orderByDesc('is_active')->orderBy('name')->get();
        $own = $salary ? User::allBranches()->find($salary->user_id) : null;

        return $own && ! $staff->contains('id', $own->id) ? $staff->prepend($own) : $staff;
    }

    public function store(Request $request)
    {
        $request->validate(['user_id' => ['required', 'integer'], 'year_month' => $this->monthRule()] + self::amountRules());
        $this->person((int) $request->user_id);
        $array = explode("-",$request->year_month);
        $request->merge(['month'=>$array[1],'year'=>$array[0]]);
        if ($this->existing((int) $request->user_id, (int) $array[0], (int) $array[1])) {
            return back()->withInput()->withErrors(['year_month' => __('This teacher already has a salary for this month.')]);
        }
        $salary = Salary::make($request->all());
        $typed = SalaryCommission::settle($salary);   // left empty = automatic
        $salary->fillTotals()->save();
        SalaryCommission::setTyped($salary->id, $typed);
        
        return redirect()->route('salary.run', ['month' => $request->year_month]);
    }

    /** The amounts typed on the form: numbers, never below 0. */
    private static function amountRules(): array
    {
        $amounts = ['basic', 'overtime', 'commission', 'handling_commission', 'allowances', 'extra', 'reimbursement', 'advance', 'income_tax',
            'epf', 'socso', 'employee_s_p', 'employer_epf', 'employer_socso', 'employer_s_p'];

        return ['payment_date' => ['nullable', 'date']] + array_fill_keys($amounts, ['nullable', 'numeric', 'min:0', 'max:9999999']);
    }

    private function existing(int $userId, int $year, int $month, ?int $except = null): ?Salary
    {
        return Salary::where('user_id', $userId)->when($except, fn ($q) => $q->whereKeyNot($except))->where('year', (string) $year)->whereIn('month', [(string) $month, sprintf('%02d', $month)])->first();
    }

    /** Staff to pay for the month: employed for part of it (also those who left since), or with lessons taught in it. */
    private function staff(int $year, int $month, ?\Illuminate\Support\Collection $all = null)
    {
        $taught = null;

        return User::teachers()->whereNotNull('branch_id')->orderBy('name')->get()->filter(function (User $t) use ($year, $month, $all, &$taught) {
            if (($t->is_active || $t->last_day) && $t->daysEmployed($year, $month)[0] > 0) {
                return true;
            }
            $taught ??= ($all ?? \App\Support\Commission::completedLessons($year, $month))->pluck('teacher_id')->map(fn ($id) => (int) $id)->unique();

            return $taught->contains($t->id);
        })->values();
    }

    /** What a teacher's salary for the month would be: basic, 1-to-1 commission, usual allowance and tax (EPF, SOCSO and EIS: App\Support\Statutory). */
    private function suggest(User $teacher, int $year, int $month, ?\Illuminate\Support\Collection $all = null): array
    {
        $detail = \App\Support\Commission::forTeacher($teacher, $year, $month, $all);

        return array_map(fn ($v) => $v === null ? null : round((float) $v, 2), [
            'basic' => $teacher->basicFor($year, $month), 'commission' => $detail['teaching'], 'handling_commission' => $detail['handling'],
            'allowances' => $teacher->allowances, 'income_tax' => $teacher->income_tax,
        ]);
    }

    /** Month-end: everyone's salary on one page, filled in; create the missing ones in one go. */
    public function run(Request $request)
    {
        $ym = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : now()->subMonthNoOverflow()->format('Y-m');
        // A month sheet belongs to one branch. The boss opening a row from the all-branches list switches to
        // that row's branch (like picking it in the top bar); admins stay in their own branch.
        if (\App\Support\BranchContext::canChoose() && $request->filled('branch')) {
            \App\Support\BranchContext::select(\App\Models\Branch::findOrFail((int) $request->query('branch'))->id);
        }
        $all = \App\Support\BranchContext::viewingAll();   // the boss looking at every branch: each salary goes to its teacher's branch
        [$year, $month] = array_map('intval', explode('-', $ym));
        $inMonth = fn () => $this->salaries()->with('user')->where('year', (string) $year)->whereIn('month', [(string) $month, sprintf('%02d', $month)]);

        $lessons = \App\Support\Commission::completedLessons($year, $month);   // once for the whole sheet

        // First time a month is opened: everyone gets a draft salary, worked out for them (no "Create" step).
        // After that a removed row is not brought back; staff without one get an "Add" button.
        if (! $inMonth()->exists()) {
            if ($ym > now()->format('Y-m')) {
                return redirect()->route('salary.run', ['month' => now()->format('Y-m')])->with('error', __('Payroll cannot be made for a month that has not started.'));
            }
            foreach ($this->staff($year, $month, $lessons) as $t) {
                $this->draft($t, $year, $month, $lessons);
            }
        }
        $salaries = $inMonth()->with('branch')->get()->sortBy(fn ($s) => [$s->branch?->name, $s->user?->name])->values();
        $salaries->each(fn ($s) => SalaryCommission::refresh($s, $lessons));   // unpaid ones follow the attendance
        $missing = $ym > now()->format('Y-m') ? collect() : $this->staff($year, $month, $lessons)->reject(fn ($t) => $salaries->contains('user_id', $t->id))->values();

        return view('salary.run', ['ym' => $ym, 'salaries' => $salaries, 'missing' => $missing,
            'accounts' => \App\Models\BankAccount::with('bank')->orderBy('account_name')->get()]);
    }

    private function draft(User $t, int $year, int $month, ?\Illuminate\Support\Collection $all = null): Salary
    {
        $salary = new Salary($this->suggest($t, $year, $month, $all));
        $salary->fill(['user_id' => $t->id, 'year_month' => sprintf('%04d-%02d', $year, $month), 'month' => sprintf('%02d', $month), 'year' => (string) $year,
            'payment_date' => today()->toDateString()]);
        $salary->branch_id = $t->branch_id ?? $salary->branch_id;   // a salary belongs to the teacher's own branch
        \App\Support\Statutory::fill($salary)->fillTotals()->save();

        return $salary;
    }

    /** Month sheet: add the worked-out salary for one staff member who has none this month. */
    public function addOne(Request $request, User $user)
    {
        $data = $request->validate(['year_month' => $this->monthRule()]);
        $this->person($user->id);
        [$year, $month] = array_map('intval', explode('-', $data['year_month']));
        if (! $this->existing($user->id, $year, $month)) {
            $this->draft($user, $year, $month);
        }

        return redirect()->route('salary.run', ['month' => $data['year_month']]);
    }

    /** Month sheet: change one amount of an unpaid salary (allowance, overtime, bonus, advance). */
    public function cell(Request $request, Salary $salary)
    {
        $data = $request->validate([
            'field' => ['required', \Illuminate\Validation\Rule::in(['allowances', 'overtime', 'extra', 'advance'])],
            'value' => ['nullable', 'numeric', 'min:0'],
        ]);
        abort_if($salary->isPaid(), 422, __('This salary is paid. Untick Paid first to change it.'));
        $before = \App\Support\Statutory::for($salary);
        $salary->{$data['field']} = $data['value'] === null || $data['value'] === '' ? null : $data['value'];
        \App\Support\Statutory::follow($salary, $before)->fillTotals()->save();   // automatic EPF, SOCSO and EIS follow; typed ones stay

        return response()->json(['net_pay' => (float) $salary->net_pay]);
    }

    /** Pay several salaries at once from one bank account (or cash) on one date. */
    public function paySelected(Request $request)
    {
        $data = $request->validate([
            'salary_ids' => ['required', 'array'], 'salary_ids.*' => ['integer'],
            'bank_account_id' => ['nullable', 'integer', $this->ownAccount()],
            'paid_date' => ['required', 'date'],
            'year_month' => ['required', 'date_format:Y-m'],
        ]);
        $paid = 0;
        foreach ($this->salaries()->whereIn('id', $data['salary_ids'])->whereNull('paid_at')->get() as $salary) {
            \App\Support\Payroll::markPaid($salary, $data['bank_account_id'] ?? null, $data['paid_date']);
            $paid++;
        }

        return redirect()->route('salary.run', ['month' => $data['year_month']])->with('success', __(':count salary(ies) paid. Payslips are ready.', ['count' => $paid]));
    }

    public function storeRun(Request $request)
    {
        $data = $request->validate([
            'year_month' => $this->monthRule(),
            'payment_date' => ['required', 'date'],
            'rows' => ['array'],
            'rows.*.include' => ['nullable'],
            'rows.*.overtime' => ['nullable', 'numeric', 'min:0'],
            'rows.*.allowances' => ['nullable', 'numeric', 'min:0'],
            'rows.*.extra' => ['nullable', 'numeric', 'min:0'],
            'rows.*.advance' => ['nullable', 'numeric', 'min:0'],
            'rows.*.remarks' => ['nullable', 'string', 'max:255'],
        ]);
        [$year, $month] = array_map('intval', explode('-', $data['year_month']));
        $made = 0;
        foreach ($this->staff($year, $month) as $t) {
            $row = $data['rows'][$t->id] ?? null;
            if (! $row || empty($row['include']) || $this->existing($t->id, $year, $month)) {
                continue;
            }
            $salary = new Salary($this->suggest($t, $year, $month));
            $salary->fill(['user_id' => $t->id, 'year_month' => $data['year_month'], 'month' => sprintf('%02d', $month), 'year' => (string) $year,
                'payment_date' => $data['payment_date'], 'remarks' => $row['remarks'] ?? null]);
            foreach (['overtime', 'allowances', 'extra', 'advance'] as $k) {
                if (($row[$k] ?? null) !== null && $row[$k] !== '') {
                    $salary->{$k} = $row[$k];
                }
            }
            \App\Support\Statutory::fill($salary)->fillTotals()->save();
            $made++;
        }

        return redirect()->route('salary.run', ['month' => $data['year_month']])->with('success', __(':count salary(ies) created. Press Pay on each when the money is sent.', ['count' => $made]));
    }

    public function edit(Salary $salary)
    {
        SalaryCommission::refresh($salary->load('user'));

        return view('salary.create', ['salary' => $salary, 'teacher' => $this->choices($salary)]);
    }

    public function update(Request $request, Salary $salary)
    {
        if ($request->filled('user_id') && (int) $request->user_id !== (int) $salary->user_id) {
            $this->person((int) $request->user_id);
        }
        $request->validate(['year_month' => $this->monthRule(sprintf('%04d-%02d', (int) $salary->year, (int) $salary->month))] + self::amountRules());
        $array = explode("-",$request->year_month);
        $other = $this->existing((int) ($request->user_id ?: $salary->user_id), (int) $array[0], (int) $array[1], $salary->id);
        if ($other) {
            return back()->withInput()->withErrors(['year_month' => __('This teacher already has a salary for this month.')]);
        }
        $request->merge(['month'=>$array[1],'year'=>$array[0]]);
        //dd($request->all());
        $was = $salary->only(SalaryCommission::FIELDS);
        $salary->fill($request->all());
        if (! $salary->isPaid()) {
            SalaryCommission::setTyped($salary->id, SalaryCommission::settle($salary->unsetRelation('user'), $was));   // left empty = automatic
        }
        $salary->fillTotals()->save();
        \App\Support\Payroll::sync($salary->fresh());
        
        return redirect()->route('salary.run', ['month' => $request->year_month]);
    }

    /** JSON: the teacher's basic salary and 1-to-1 commission for a month (YYYY-MM). */
    public function prefill(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'year_month' => ['required', 'date_format:Y-m'],
        ]);
        [$year, $month] = array_map('intval', explode('-', $data['year_month']));
        $teacher = $this->person((int) $data['user_id']);
        $classes = $teacher->oneToOneClasses()->activeInMonth($year, $month)->count();
        $detail = \App\Support\Commission::forTeacher($teacher, $year, $month);
        $commission = $detail['total'];
        [$days, $of] = $teacher->daysEmployed($year, $month);

        return response()->json([
            'basic' => number_format($teacher->basicFor($year, $month), 2, '.', ''),
            'commission' => number_format($detail['teaching'], 2, '.', ''),
            'handling_commission' => number_format($detail['handling'], 2, '.', ''),
            // The teacher's usual monthly amounts (empty = leave the box as it is).
            'fixed' => array_filter([
                'allowances' => $teacher->allowances, 'income_tax' => $teacher->income_tax,
            ], fn ($v) => $v !== null),
            'rates' => \App\Support\Statutory::config($teacher, \Carbon\Carbon::create($year, $month, 1)),
            'message' => __(':name: :count 1-to-1 class(es), commission RM:amount', [
                'name' => $teacher->name,
                'count' => $classes,
                'amount' => number_format($commission, 2),
            ]).' '.__(':done lesson(s) taught RM:teaching, handling RM:handling, :missed lesson(s) missed (RM:lost not earned).', [
                'done' => $detail['lessons']->count(),
                'teaching' => number_format($detail['teaching'], 2),
                'handling' => number_format($detail['handling'], 2),
                'missed' => $detail['missed']->count(),
                'lost' => number_format($detail['missed']->sum('commission'), 2),
            ]).($days < $of ? ' '.__('Basic for :days of :of days (joined or left this month).', ['days' => $days, 'of' => $of]) : ''),
            'commission_detail' => [
                'teaching' => $detail['teaching'],
                'handling' => $detail['handling'],
                'missed' => $detail['missed']->map(fn ($l) => ['date' => $l['date'], 'student' => $l['class']->student?->name, 'subject' => $l['class']->subject, 'commission' => $l['commission']])->values(),
            ],
        ]);
    }

    /** Mark as paid: choose the bank account the money left from. */
    public function pay(Salary $salary)
    {
        return view('salary.pay', [
            'salary' => $salary->load('user'),
            'accounts' => \App\Models\BankAccount::with('bank')->orderBy('account_name')->get(),
            'expense' => \App\Support\Payroll::expense($salary),
            'transaction' => \App\Support\BankLedger::for($salary),
        ]);
    }

    public function markPaid(Request $request, Salary $salary)
    {
        $data = $request->validate([
            'bank_account_id' => ['nullable', 'integer', $this->ownAccount()],
            'paid_date' => ['required', 'date'],
        ]);
        \App\Support\Payroll::markPaid($salary, $data['bank_account_id'] ?? null, $data['paid_date']);
        if ($request->input('to') === 'month') {
            return redirect()->route('salary.run', ['month' => sprintf('%04d-%02d', $salary->year, $salary->month)])->with('success', __('Salary marked as paid. The payslip, expense and bank record are ready.'));
        }

        return redirect()->route('salary.pay', $salary)->with('success', __('Salary marked as paid. The payslip, expense and bank record are ready.'));
    }

    public function markUnpaid(Request $request, Salary $salary)
    {
        if ($salary->isPaid()) {
            SalaryCommission::keep($salary);
        }
        \App\Support\Payroll::markUnpaid($salary);

        if ($request->input('to') === 'month') {
            return redirect()->route('salary.run', ['month' => sprintf('%04d-%02d', $salary->year, $salary->month)]);
        }

        return redirect()->route('salary.pay', $salary)->with('success', __('Salary marked as not paid. Its expense and bank record were removed.'));
    }

    public function destroy(Salary $salary)
    {
        \App\Support\Payroll::removeLinks($salary);
        $ym = sprintf('%04d-%02d', (int) $salary->year, (int) $salary->month);
        $salary->delete();
        SalaryCommission::setTyped($salary->id, []);

        return redirect()->route('salary.run', ['month' => $ym]);
    }
    /** Delete a whole month (branch being viewed), only while nobody in it has been paid. */
    public function destroyMonth(string $ym)
    {
        [$y, $m] = array_map('intval', explode('-', $ym));
        $salaries = $this->salaries()->where('year', $y)->where('month', $m)->get()
            ->merge($this->salaries()->where('year', (string) $y)->where('month', sprintf('%02d', $m))->get())->unique('id');
        if ($salaries->contains(fn ($s) => $s->isPaid())) {
            return redirect()->route('salary.index')->with('error', __('Some salaries in this month are already paid. Mark them not paid first, or delete single rows on the month sheet.'));
        }
        foreach ($salaries as $s) {
            \App\Support\Payroll::removeLinks($s);
            $s->delete();
            SalaryCommission::setTyped($s->id, []);
        }

        return redirect()->route('salary.index')->with('success', __('Payroll :month deleted.', ['month' => $ym]));
    }

    public function pdfDetails(Request $request){
        $salary = $this->salaries()->with(['user', 'branch'])->findOrFail($request->salary_id);
        // Like Monthly Account receipts: a payslip only once the salary is paid.
        abort_unless($salary->isPaid(), 422, __('The payslip is ready once the salary is marked as paid.'));

        // The payslip header is the name and address of the branch that pays the salary.
        return $salary->toArray() + ['header' => ($salary->branch ?? new \App\Models\Branch)->documentHeader()];
    }
}
