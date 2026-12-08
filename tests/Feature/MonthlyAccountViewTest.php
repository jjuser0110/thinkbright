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

    public function test_read_only_view_shows_used_columns_links_to_sources_and_copy_text(): void
    {
        $month = AccountMonth::create(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1]);
        $acc = Account::create(['student_id' => $ali->id, 'account_month_id' => $month->id, 'tuition' => 350, 'one_to_one' => 220, 'total' => 570]);

        $this->get(route('account_month.view', $month))->assertOk()
            ->assertSee('December 2026')
            ->assertSee('1-to-1 Class')->assertDontSee('Registration')        // only used columns
            ->assertSee(route('student.edit', $ali->id))                      // daycare fee: edit enrolment
            ->assertSee(route('student.show', $ali->id))
            ->assertSee('Ali - December 2026: Tuition RM350.00, 1-to-1 Class RM220.00. Total RM570.00 (Unpaid)', false)
            ->assertDontSee('name="tuition"', false);                         // nothing to edit here
        $this->get(route('account_month.edit', $month))->assertOk()->assertSee(route('account_month.view', $month));
        $this->assertSame(570.0, (float) $acc->fresh()->total);
    }

    public function test_month_list_does_not_count_a_paid_salary_twice(): void
    {
        AccountMonth::create(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $salary = Salary::create(['user_id' => $this->admin->id, 'year_month' => '2026-12', 'month' => '12', 'year' => '2026', 'payment_date' => '2026-12-31', 'employer_total_paid' => 900]);
        Payroll::markPaid($salary, null, '2026-12-31');

        $this->get(route('account_month.index'))->assertOk()->assertViewHas('account_month', fn ($months) => (float) $months->first()->payment === 0.0
            && (float) $months->first()->salary === 900.0);
    }
}
