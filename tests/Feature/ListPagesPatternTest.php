<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Monthly Account works like Payroll (no refresh button: new students join when the month opens); list pages share one table style. */
class ListPagesPatternTest extends TestCase
{
    use RefreshDatabase;

    public function test_month_sheet_adds_new_students_and_lists_share_one_pattern(): void
    {
        Carbon::setTestNow('2026-12-10');
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);
        $month = AccountMonth::create(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1]);

        $this->get(route('account_month.index'))->assertOk()->assertDontSee('fa-refresh')
            ->assertSeeInOrder(['Month', 'Year', 'Students', 'Total billed', 'Paid', 'Not paid yet']);
        $this->get(route('salary.index'))->assertOk()->assertSeeInOrder(['Month', 'Year', 'Teachers', 'Total net pay', 'Paid', 'Not paid yet']);

        $this->get(route('account_month.edit', $month))->assertOk();
        $this->assertTrue(Account::where('account_month_id', $month->id)->where('student_id', $ali->id)->exists());

        foreach (['student.index', 'one_to_one.index', 'leave.index', 'makeup.index', 'transport.index', 'recurring_expense.index', 'school.index', 'user.index'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('table table-striped align-middle tb-list', false);
        }
    }
}
