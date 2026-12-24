<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\Salary;
use App\Models\Student;
use App\Models\User;
use App\Support\Payroll;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlyAccountViewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = new User(['name' => 'Admin', 'username' => 'admin_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $this->admin->branch_id = Branch::orderBy('id')->value('id');
        $this->admin->save();
        $this->actingAs($this->admin);
    }

    public function test_account_page_is_read_only_with_links_to_where_amounts_are_set(): void
    {
        \Carbon\Carbon::setTestNow('2026-12-08 09:00');   // December 2026 is this month
        $month = AccountMonth::create(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1]);
        $acc = Account::create(['student_id' => $ali->id, 'account_month_id' => $month->id, 'tuition' => 350, 'food' => 120, 'one_to_one' => 220, 'deposit' => 50, 'total' => 740]);

        $this->get(route('account_month.edit', $month))->assertOk()
            ->assertSee(route('student.edit', $ali).'#services', false)        // daycare / bath & lunch: the student's services
            ->assertSee(route('student.edit', $ali).'#one-to-one', false)      // 1-to-1: the student's classes
            ->assertSee('data-edit', false)                                     // deposit: click to change here
            ->assertSee('class="tb-stick tb-num text-center"', false)           // narrow # column
            ->assertDontSee('Copy table')
            ->assertDontSee('type="number"', false)                            // no amount boxes
            ->assertDontSee('Read-only view');

        // The old read-only page now opens this page.
        $this->get(route('account_month.view', $month))->assertRedirect(route('account_month.edit', $month));

        // Clicking an extra amount saves it through the same cell save.
        $this->postJson(route('account_month.cell', $month), ['account_id' => $acc->id, 'field' => 'deposit', 'value' => '80'])->assertOk()->assertJson(['total' => 80]);   // Ali takes no services now, so opening the page cleared those amounts
    }

    public function test_a_paid_salary_is_not_counted_twice_and_the_balance_is_only_in_reports(): void
    {
        AccountMonth::create(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $salary = Salary::create(['user_id' => $this->admin->id, 'year_month' => '2026-12', 'month' => '12', 'year' => '2026', 'payment_date' => '2026-12-31', 'employer_total_paid' => 900]);
        Payroll::markPaid($salary, null, '2026-12-31');

        // The salary's expense row is not added to the salary again.
        $total = (new \App\Support\BranchPerformance([$salary->branch_id], 202612, 202612))->total();
        $this->assertSame([900.0, 0.0, -900.0], [$total['salary'], $total['expenses'], $total['net']]);
        // Monthly Account lists the bills only: no second balance worked out another way.
        $this->get(route('account_month.index'))->assertOk()->assertDontSee('900.00');
    }
}
