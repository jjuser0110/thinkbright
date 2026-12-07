<?php

namespace App\Http\Controllers;

use App\Models\Salary;
use Illuminate\Http\Request;

/** Teacher: my own payslips (read-only), with the same PDF payslip as the admin's. */
class MySalaryController extends Controller
{
    public function index(Request $request)
    {
        $salaries = Salary::allBranches()->with('branch')->where('user_id', $request->user()->id)
            ->orderByDesc('year_month')->orderByDesc('payment_date')->get();

        return view('my_salary.index', ['salaries' => $salaries]);
    }

    /** Data for the PDF payslip: only the teacher's own. */
    public function pdfDetails(Request $request)
    {
        $salary = Salary::allBranches()->with(['user', 'branch'])->where('user_id', $request->user()->id)
            ->findOrFail($request->integer('salary_id'));

        return $salary->toArray() + ['header' => ($salary->branch ?? new \App\Models\Branch)->documentHeader()];
    }
}
