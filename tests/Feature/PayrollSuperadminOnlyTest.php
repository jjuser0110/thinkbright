<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Salary;
use App\Models\User;
use App\Support\Payroll;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Payroll and per-person pay are for the superadmin; branch admins still see salary totals. */
class PayrollSuperadminOnlyTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, ?int $branch, array $extra = []): User
    {
        $u = new User(['name' => ucfirst($role).' Person', 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $u->forceFill($extra)->branch_id = $branch;
        $u->save();

        return $u;
    }

    public function test_payroll_pages_and_report_are_superadmin_only(): void
    {
        $branch = Branch::orderBy('id')->value('id');
        $admin = $this->user('admin', $branch);

        $this->actingAs($admin)->get(route('salary.index'))->assertForbidden();
        $this->get(route('report.index', ['type' => 'payroll']))->assertForbidden();
        $this->get(route('report.index'))->assertOk()->assertDontSee('type=payroll', false);
        $this->get(route('dashboard'))->assertOk()->assertDontSee(route('salary.index'));

        $this->actingAs($this->user('superadmin', null))->get(route('salary.index'))->assertOk();
        $this->get(route('report.index', ['type' => 'payroll']))->assertOk();
        $this->get(route('dashboard'))->assertOk()->assertSee(route('salary.index'));
    }

    public function test_admin_sees_salary_expense_without_the_persons_name(): void
    {
        $branch = Branch::orderBy('id')->value('id');
        $amy = $this->user('teacher', $branch, ['name' => 'Amy Zhang']);
        $account = BankAccount::create(['bank_id' => 1, 'account_name' => 'Centre', 'capital' => 0, 'amount' => 0]);
        $salary = Salary::create(['user_id' => $amy->id, 'year_month' => '2026-12', 'month' => '12', 'year' => '2026', 'payment_date' => '2026-12-31', 'employer_total_paid' => 900]);
        $salary->branch_id = $branch;
        $salary->save();
        Payroll::markPaid($salary, $account->id, '2026-12-31');

        $this->actingAs($this->user('admin', $branch));
        $this->get(route('payment.index', ['month' => '2026-12']))->assertOk()->assertSee('Salaries')->assertSee('900')
            ->assertDontSee('Amy Zhang')->assertDontSee(route('salary.pay', $salary));
        $this->get(route('bank_account.transaction', $account))->assertOk()->assertDontSee('Amy Zhang')->assertDontSee(route('salary.pay', $salary));
        $this->get(route('payment.edit', Payroll::expense($salary)))->assertRedirect(route('payment.index'));

        $this->actingAs($this->user('superadmin', null));
        $this->get(route('payment.index', ['month' => '2026-12']))->assertOk()->assertSee('Amy Zhang')->assertSee(route('salary.pay', $salary));
    }

    public function test_admin_saving_staff_does_not_change_pay(): void
    {
        $branch = Branch::orderBy('id')->value('id');
        $amy = $this->user('teacher', $branch, ['basic_salary' => 2000, 'epf' => 100]);

        $this->actingAs($this->user('admin', $branch));
        $this->get(route('user.edit', $amy))->assertOk()->assertDontSee('name="basic_salary"', false);
        $this->get(route('user.index'))->assertOk()->assertDontSee('Basic salary');
        $this->post(route('user.update', $amy), ['name' => 'Amy New', 'basic_salary' => 9999, 'epf' => 1, 'is_active' => 1, 'no_of_annual_leave' => 14])->assertRedirect();
        $amy->refresh();
        $this->assertSame('Amy New', $amy->name);
        $this->assertSame(14, (int) $amy->no_of_annual_leave);
        $this->assertEquals(2000, $amy->basic_salary);
        $this->assertEquals(100, $amy->epf);

        $this->actingAs($this->user('superadmin', null));
        $this->get(route('user.edit', $amy))->assertOk()->assertSee('name="basic_salary"', false);
        $this->post(route('user.update', $amy), ['name' => 'Amy New', 'role' => 'teacher', 'basic_salary' => 2500, 'is_active' => 1])->assertRedirect();
        $this->assertEquals(2500, $amy->fresh()->basic_salary);
    }
}
