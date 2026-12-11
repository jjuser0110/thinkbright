<?php

namespace App\Http\Controllers;

use App\Models\Salary;
use Illuminate\Http\Request;

/** Teacher: my own payslips (read-only), with the same PDF payslip as the admin's. */
class MySalaryController extends Controller
{
    public function index(Request $request)
    {
        // A payslip is only shown once the salary is marked paid.
        $salaries = Salary::allBranches()->with('branch')->where('user_id', $request->user()->id)->whereNotNull('paid_at')
            ->orderByDesc('year_month')->orderByDesc('payment_date')->get();

        return view('my_salary.index', ['salaries' => $salaries]);
    }

    /** Data for the PDF payslip: only the teacher's own. */
    public function pdfDetails(Request $request)
    {
        $salary = Salary::allBranches()->with(['user', 'branch'])->where('user_id', $request->user()->id)->whereNotNull('paid_at')
            ->findOrFail($request->integer('salary_id'));

        return $salary->toArray() + ['header' => ($salary->branch ?? new \App\Models\Branch)->documentHeader()];
    }
}
