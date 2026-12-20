<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Payment;
use App\Models\Salary;
use App\Models\User;
use App\Support\BankLedger;
use App\Support\Payroll;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuAndLinksTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin', Branch::orderBy('id')->value('id'));
        $this->actingAs($this->admin);
    }

    private function user(string $role, ?int $branch): User
    {
        $u = new User(['name' => ucfirst($role), 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $u->branch_id = $branch;
        $u->save();

        return $u;
    }

    public function test_menu_has_new_pages_and_activity_log_only_for_superadmin(): void
    {
        $this->get(route('dashboard'))->assertOk()
            ->assertDontSee(route('report.index'))->assertSee(route('lunch.index'))->assertSee(route('transport.driver'))
            ->assertSee(route('one_to_one_timetable'))->assertDontSee('Publish Timetable')->assertDontSee(route('activity_log.index'));
        $this->actingAs($this->user('superadmin', null))->get(route('dashboard'))->assertOk()->assertSee(route('activity_log.index'))->assertSee(route('report.index'));
        $this->actingAs($this->user('teacher', $this->admin->branch_id))->get(route('dashboard'))->assertOk()->assertDontSee(route('report.index'));
    }

    public function test_salary_list_pay_button_expense_form_fields_and_bank_source_link(): void
    {
        $this->actingAs($this->user('superadmin', null));   // Payroll is superadmin only
        $account = BankAccount::create(['bank_id' => 1, 'account_name' => 'Centre', 'capital' => 0, 'amount' => 0]);
        $salary = Salary::create(['user_id' => $this->admin->id, 'year_month' => '2026-12', 'month' => '12', 'year' => '2026', 'payment_date' => '2026-12-31', 'employer_total_paid' => 900]);
        $this->get(route('salary.run', ['month' => '2026-12']))->assertOk()->assertSee(route('salary.pay', $salary))->assertSee('Pay')->assertSee('openPDF', false);

        Payroll::markPaid($salary, $account->id, '2026-12-31');
        $this->get(route('bank_account.transaction', $account))->assertOk()->assertSee('Salary payment')->assertSee(route('salary.pay', $salary))->assertSee('Linked');

        $this->get(route('payment.create'))->assertOk()->assertSee('name="category"', false)->assertSee('name="bank_account_id"', false)->assertSee('Centre');
        $this->post(route('payment.store'), ['month_year' => '2026-12', 'title' => 'Diesel', 'amount' => 50, 'category' => 'transport', 'bank_account_id' => $account->id, 'paid_date' => '2026-12-10']);
        $diesel = Payment::where('title', 'Diesel')->firstOrFail();
        $this->get(route('payment.edit', $diesel))->assertOk()->assertSee('value="'.$account->id.'" selected', false);
        $this->get(route('payment.index'))->assertOk()->assertSee('Diesel');

        // The salary's own expense row cannot get a second bank record from the expense form.
        $salaryExpense = Payroll::expense($salary);
        $this->get(route('payment.edit', $salaryExpense))->assertRedirect(route('salary.pay', $salary));   // changed on the salary itself
        $this->post(route('payment.update', $salaryExpense), ['month_year' => '2026-12', 'title' => $salaryExpense->title, 'amount' => 900, 'bank_account_id' => $account->id])->assertForbidden();
        $this->assertNull(BankLedger::for($salaryExpense));
    }
}
