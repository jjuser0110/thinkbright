<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Spatie\Browsershot\Browsershot;
use Illuminate\Http\Request;
use App\Models\Salary;
use App\Models\User;
use Carbon\Carbon;

class SalaryController extends Controller
{
    public function index(Request $request)
    {
        $salary = Salary::with(['branch', 'user'])->get();
        
        return view('salary.index')->with('salary',$salary);
    }

    public function create()
    {
        $teacher = User::where('role','!=','superadmin')->get();
        return view('salary.create')->with('teacher',$teacher);
    }

    public function store(Request $request)
    {
        //$now = Carbon::parse($request->year_month);
        
        $array = explode("-",$request->year_month);
        $request->merge(['month'=>$array[1],'year'=>$array[0]]);
        Salary::create($request->all());
        
        return redirect()->route('salary.index');
    }

    public function edit(Salary $salary)
    {
        $teacher = User::where('role','!=','superadmin')->get();
        return view('salary.create')->with('salary',$salary)->with('teacher',$teacher);
    }

    public function update(Request $request, Salary $salary)
    {
        $array = explode("-",$request->year_month);
        $request->merge(['month'=>$array[1],'year'=>$array[0]]);
        //dd($request->all());
        $salary->update($request->all());
        \App\Support\Payroll::sync($salary->fresh());
        
        return redirect()->route('salary.index');
    }

    /** JSON: the teacher's basic salary and 1-to-1 commission for a month (YYYY-MM). */
    public function prefill(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'year_month' => ['required', 'date_format:Y-m'],
        ]);
        [$year, $month] = array_map('intval', explode('-', $data['year_month']));
        $teacher = User::findOrFail($data['user_id']);
        $classes = $teacher->oneToOneClasses()->activeInMonth($year, $month)->count();
        $detail = \App\Support\Commission::forTeacher($teacher, $year, $month);
        $commission = $detail['total'];

        return response()->json([
            'basic' => number_format($teacher->monthlyBasic(), 2, '.', ''),
            'commission' => number_format($commission, 2, '.', ''),
            // The teacher's usual monthly amounts (empty = leave the box as it is).
            'fixed' => array_filter([
                'allowances' => $teacher->allowances, 'epf' => $teacher->epf, 'socso' => $teacher->socso,
                'employee_s_p' => $teacher->eis, 'income_tax' => $teacher->income_tax,
                'employer_epf' => $teacher->employer_epf, 'employer_socso' => $teacher->employer_socso, 'employer_s_p' => $teacher->employer_eis,
            ], fn ($v) => $v !== null),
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
            ]),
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
            'bank_account_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('bank_accounts', 'id')],
            'paid_date' => ['required', 'date'],
        ]);
        \App\Support\Payroll::markPaid($salary, $data['bank_account_id'] ?? null, $data['paid_date']);

        return redirect()->route('salary.pay', $salary)->with('success', __('Salary marked as paid. The payslip, expense and bank record are ready.'));
    }

    public function markUnpaid(Salary $salary)
    {
        \App\Support\Payroll::markUnpaid($salary);

        return redirect()->route('salary.pay', $salary)->with('success', __('Salary marked as not paid. Its expense and bank record were removed.'));
    }

    public function destroy(Salary $salary)
    {
        \App\Support\Payroll::removeLinks($salary);
        $salary->delete();

        return redirect()->route('salary.index');
    }
    public function pdfDetails(Request $request){
        $salary = Salary::with(['user', 'branch'])->findOrFail($request->salary_id);

        // The payslip header is the name and address of the branch that pays the salary.
        return $salary->toArray() + ['header' => ($salary->branch ?? new \App\Models\Branch)->documentHeader()];
    }
}
