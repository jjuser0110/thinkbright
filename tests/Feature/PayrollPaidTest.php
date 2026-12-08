<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Payment;
use App\Models\Salary;
use App\Models\Transaction;
use App\Models\User;
use App\Support\BankLedger;
use App\Support\BranchPerformance;
use App\Support\Payroll;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollPaidTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $amy;
    private BankAccount $account;
    private Salary $salary;

    protected function setUp(): void
    {
        parent::setUp();
        $branch = Branch::orderBy('id')->value('id');
        foreach (['admin' => 'admin', 'amy' => 'teacher'] as $prop => $role) {
            $this->$prop = new User(['name' => ucfirst($prop), 'username' => $prop.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
            $this->$prop->branch_id = $branch;
            $this->$prop->save();
        }
        $this->actingAs($this->admin);
        $this->account = BankAccount::create(['bank_id' => 1, 'account_name' => 'Centre', 'capital' => 0, 'amount' => 5000]);
        Transaction::create(['date' => '2026-11-01', 'bank_account_id' => $this->account->id, 'type' => 'deposit', 'description' => 'Deposit', 'amount' => 5000]);
        $this->salary = Salary::create(['user_id' => $this->amy->id, 'year_month' => '2026-11', 'month' => '11', 'year' => '2026',
            'payment_date' => '2026-11-30', 'net_pay' => 2200, 'employer_total_paid' => 2500]);
    }

    public function test_mark_paid_shows_payslip_and_records_expense_and_bank_debit(): void
    {
        // Not paid yet: the teacher does not see the payslip.
        $this->actingAs($this->amy)->post(route('my_salary.pdf'), ['salary_id' => $this->salary->id])->assertNotFound();

        $this->actingAs($this->admin)->get(route('salary.pay', $this->salary))->assertOk()->assertSee('Mark as paid');
        $this->post(route('salary.mark_paid', $this->salary), ['paid_date' => '2026-11-30', 'bank_account_id' => $this->account->id])
            ->assertRedirect(route('salary.pay', $this->salary));

        $salary = $this->salary->fresh();
        $this->assertTrue($salary->isPaid());
        $expense = Payroll::expense($salary);
        $this->assertSame('salary', $expense->category);
        $this->assertSame(2500.0, (float) $expense->amount);
        $this->assertSame(-2500.0, (float) BankLedger::for($salary)->amount);
        $this->assertSame(2500.0, (float) $this->account->fresh()->amount);

        $this->actingAs($this->amy)->post(route('my_salary.pdf'), ['salary_id' => $salary->id])->assertOk();

        // Branch performance does not count the salary twice (salary + its expense row).
        $total = (new BranchPerformance([$salary->branch_id], 202611, 202611))->total();
        $this->assertSame(2500.0, (float) $total['salary']);
        $this->assertSame(0.0, (float) $total['expenses']);
    }

    public function test_editing_a_paid_salary_updates_expense_and_bank_and_undo_removes_them(): void
    {
        Payroll::markPaid($this->salary, $this->account->id, '2026-11-30');

        $this->post(route('salary.update', $this->salary), ['user_id' => $this->amy->id, 'year_month' => '2026-11', 'net_pay' => 2300, 'employer_total_paid' => 2600])->assertRedirect();
        $this->assertSame(2600.0, (float) Payroll::expense($this->salary)->amount);
        $this->assertSame(2400.0, (float) $this->account->fresh()->amount);

        $this->post(route('salary.mark_unpaid', $this->salary))->assertRedirect();
        $this->assertFalse($this->salary->fresh()->isPaid());
        $this->assertNull(Payroll::expense($this->salary));
        $this->assertSame(5000.0, (float) $this->account->fresh()->amount);
    }

    public function test_paid_without_bank_and_deleting_a_paid_salary(): void
    {
        $this->post(route('salary.mark_paid', $this->salary), ['paid_date' => '2026-11-30'])->assertRedirect();
        $this->assertNull(BankLedger::for($this->salary));
        $this->assertSame(1, Payment::where('category', 'salary')->count());

        $this->get(route('salary.destroy', $this->salary))->assertRedirect();
        $this->assertSame(0, Payment::where('category', 'salary')->count());
    }
}
