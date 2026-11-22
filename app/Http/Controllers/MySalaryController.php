<?php

namespace App\Http\Controllers;

use App\Models\Salary;
use Illuminate\Http\Request;

class MySalaryController extends Controller
{
    /** Teacher: list of my own payslips, newest first. */
    public function index(Request $request)
    {
        $salaries = Salary::where('user_id', $request->user()->id)
            ->orderByDesc('year_month')->orderByDesc('payment_date')
            ->get();

        return view('my_salary.index', ['salaries' => $salaries]);
    }

    /** Printable payslip. Teachers may only open their own; admins may open any. */
    public function show(Request $request, Salary $salary)
    {
        abort_unless((string) $salary->user_id === (string) $request->user()->id || $request->user()->isAdmin(), 403);

        $salary->load('user.bank');

        return view('my_salary.show', ['salary' => $salary]);
    }
}
