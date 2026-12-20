<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Student;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ticking Paid: when, into which bank account, a receipt, and the money in the bank account. */
class BillPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_paid_into_a_bank_account_makes_a_receipt_and_a_linked_deposit(): void
    {
        Carbon::setTestNow('2026-12-09 10:00');
        $branch = Branch::orderBy('id')->value('id');
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = $branch;
        $admin->save();
        $this->actingAs($admin);
        $maybank = BankAccount::create(['bank_id' => 1, 'account_name' => 'Centre', 'capital' => 0, 'amount' => 0]);
        $month = AccountMonth::create(['month' => '11', 'year' => '2026', 'is_active' => 1]);   // a past month: amounts stay as typed
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1]);
        $bill = Account::create(['student_id' => $ali->id, 'account_month_id' => $month->id, 'deposit' => 350, 'total' => 350]);

        $this->get(route('account_month.edit', $month))->assertOk()->assertSee('Payment received')->assertSee('Centre')->assertSee('Cash (kept, not in a bank account)');

        $this->postJson(route('account_month.pay', $month), ['account_id' => $bill->id, 'paid_date' => '2026-12-05', 'bank_account_id' => $maybank->id,
            'paid_method' => 'transfer', 'paid_ref' => 'IBG 123'])
            ->assertOk()->assertJsonPath('receipt_no', '2026120001')->assertJsonPath('paid', '05 Dec 2026')->assertJsonPath('paid_into', 'Centre · Bank transfer')->assertJsonPath('paid_into_short', 'Centre');
        $tx = Transaction::where('source_type', Account::class)->where('source_id', $bill->id)->firstOrFail();
        $this->assertSame(350.0, (float) $tx->amount);
        $this->assertSame('2026-12-05', Carbon::parse($tx->date)->toDateString());
        $this->assertSame(350.0, (float) $maybank->fresh()->amount);
        $this->assertSame([__('Bill payment'), route('account_month.edit', $month).'#row-'.$bill->id], $tx->sourceLink());

        // Changing an amount on the paid bill moves the deposit with it.
        $this->postJson(route('account_month.cell', $month), ['account_id' => $bill->id, 'field' => 'material', 'value' => '50'])->assertOk();
        $this->assertSame(400.0, (float) $maybank->fresh()->amount);

        // Listed under Reports > Payments received, with where the money went.
        $this->asSuperadmin(function () {
        $this->get(route('report.index', ['type' => 'receipts', 'from' => '2026-12', 'to' => '2026-12']))->assertOk()
            ->assertSee('2026120001')->assertSee('Ali')->assertSee('Centre · Bank transfer')->assertSee('IBG 123')->assertSee('400.00');
        $this->get(route('report.index', ['type' => 'receipts', 'from' => '2026-12', 'to' => '2026-12', 'into' => 'cash']))->assertOk()->assertDontSee('2026120001');
        });

        // Not paid after all: the deposit goes, the receipt number stays for next time.
        $this->postJson(route('account_month.cell', $month), ['account_id' => $bill->id, 'field' => 'paid', 'value' => 'no'])->assertOk();
        $this->assertSame(0, Transaction::where('source_type', Account::class)->count());
        $this->assertSame(0.0, (float) $maybank->fresh()->amount);
        $this->assertNull($bill->fresh()->paid_bank_account_id);

        // Cash: paid with a receipt, no bank deposit.
        $this->postJson(route('account_month.pay', $month), ['account_id' => $bill->id, 'paid_date' => '2026-12-09', 'bank_account_id' => '', 'paid_method' => 'cash'])
            ->assertOk()->assertJsonPath('receipt_no', '2026120001')->assertJsonPath('paid_into', 'Cash')->assertJsonPath('paid_into_short', 'Cash');
        $this->assertSame(0, Transaction::where('source_type', Account::class)->count());

        // A future date is refused.
        $this->postJson(route('account_month.pay', $month), ['account_id' => $bill->id, 'paid_date' => '2026-12-10'])->assertStatus(422);
    }
}
