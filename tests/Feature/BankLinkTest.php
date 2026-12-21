<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Payment;
use App\Models\Transaction;
use App\Models\User;
use App\Support\BankLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BankLinkTest extends TestCase
{
    use RefreshDatabase;

    private BankAccount $maybank;
    private BankAccount $public;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = new User(['name' => 'Admin', 'username' => 'admin_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);
        $this->maybank = BankAccount::create(['bank_id' => 1, 'account_name' => 'Centre', 'capital' => 0, 'amount' => 1000]);
        $this->public = BankAccount::create(['bank_id' => 1, 'account_name' => 'Second', 'capital' => 0, 'amount' => 500]);
        Transaction::create(['date' => '2026-12-01', 'bank_account_id' => $this->maybank->id, 'type' => 'deposit', 'description' => 'Deposit', 'amount' => 1000]);
        Transaction::create(['date' => '2026-12-01', 'bank_account_id' => $this->public->id, 'type' => 'deposit', 'description' => 'Deposit', 'amount' => 500]);
    }

    public function test_expense_paid_from_bank_creates_one_linked_debit_that_follows_edits_and_delete(): void
    {
        $this->post(route('payment.store'), ['month_year' => '2026-12', 'title' => 'Electric', 'amount' => 120, 'category' => 'utilities',
            'bank_account_id' => $this->maybank->id, 'paid_date' => '2026-12-05'])->assertRedirect();
        $payment = Payment::where('title', 'Electric')->firstOrFail();

        $debit = BankLedger::for($payment);
        $this->assertSame(-120.0, (float) $debit->amount);
        $this->assertSame('withdraw', $debit->type);
        $this->assertTrue($debit->source->is($payment));
        $this->assertSame(880.0, (float) $this->maybank->fresh()->amount);

        // Amount changes: the same debit follows. Moving to another account fixes both balances.
        $this->post(route('payment.update', $payment), ['month_year' => '2026-12', 'title' => 'Electric', 'amount' => 150])->assertRedirect();
        $this->assertSame(850.0, (float) $this->maybank->fresh()->amount);
        $this->post(route('payment.update', $payment), ['month_year' => '2026-12', 'title' => 'Electric', 'amount' => 150, 'bank_account_id' => $this->public->id]);
        $this->assertSame(1000.0, (float) $this->maybank->fresh()->amount);
        $this->assertSame(350.0, (float) $this->public->fresh()->amount);
        $this->assertSame(1, Transaction::where('source_type', Payment::class)->count());

        $this->post(route('payment.destroy', $payment))->assertRedirect();
        $this->assertNull(BankLedger::for($payment));
        $this->assertSame(500.0, (float) $this->public->fresh()->amount);
    }

    public function test_expense_without_bank_has_no_transaction(): void
    {
        $this->post(route('payment.store'), ['month_year' => '2026-12', 'title' => 'Cash buy', 'amount' => 20]);
        $this->assertNull(BankLedger::for(Payment::where('title', 'Cash buy')->firstOrFail()));
        $this->assertSame(1000.0, (float) $this->maybank->fresh()->amount);
    }
}
