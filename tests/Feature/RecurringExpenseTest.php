<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Payment;
use App\Models\RecurringExpense;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Regular expenses: set up once, then confirmed (or skipped) month by month on the Expenses page. */
class RecurringExpenseTest extends TestCase
{
    use RefreshDatabase;

    public function test_set_up_once_then_pay_or_skip_each_month(): void
    {
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);
        \Carbon\Carbon::setTestNow('2027-01-03 10:00');
        $bank = BankAccount::create(['bank_id' => 1, 'account_name' => 'Centre', 'capital' => 0, 'amount' => 0]);

        $this->post(route('recurring_expense.store'), ['title' => 'Shop rent', 'category' => 'rent', 'amount' => 2500, 'bank_account_id' => $bank->id,
            'day' => 1, 'every_months' => 1, 'start_ym' => '2027-01', 'is_active' => 1])->assertRedirect(route('recurring_expense.index'));
        $this->post(route('recurring_expense.store'), ['title' => 'TNB', 'category' => 'electricity', 'amount_varies' => 1,
            'day' => 15, 'every_months' => 1, 'start_ym' => '2027-01', 'is_active' => 1]);
        $this->post(route('recurring_expense.store'), ['title' => 'Insurance', 'category' => 'other', 'amount' => 1200,
            'day' => 10, 'every_months' => 12, 'start_ym' => '2027-03', 'is_active' => 1]);
        [$rent, $tnb, $insurance] = RecurringExpense::orderBy('id')->get()->all();
        $this->get(route('recurring_expense.index'))->assertOk()->assertSee('Shop rent')->assertSee('Every year');

        // January: rent and TNB to do; insurance only from March, once a year.
        $this->get(route('payment.index', ['month' => '2027-01']))->assertOk()
            ->assertSee('Regular expenses this month')->assertSee('0 of 2 done')->assertSee('Shop rent')->assertSee('TNB')->assertDontSee('Insurance');
        $this->assertTrue($insurance->isDue('2027-03') && ! $insurance->isDue('2027-04') && $insurance->isDue('2028-03'));

        // Pay rent as usual; TNB with this month's bill; it becomes a normal expense and leaves the bank.
        $this->post(route('recurring_expense.pay', $rent), ['month' => '2027-01', 'amount' => 2500, 'paid_date' => '2027-01-01', 'bank_account_id' => $bank->id])->assertRedirect();
        $this->post(route('recurring_expense.pay', $tnb), ['month' => '2027-01', 'amount' => 386.40, 'paid_date' => '2027-01-15', 'bank_account_id' => ''])->assertRedirect();
        $this->post(route('recurring_expense.pay', $rent), ['month' => '2027-01', 'amount' => 2500, 'paid_date' => '2027-01-01'])->assertSessionHas('error');
        $p = Payment::where('recurring_expense_id', $rent->id)->sole();
        $this->assertSame(['01', '2027', 'rent', 2500.0], [$p->month, $p->year, $p->category, (float) $p->amount]);
        $this->assertSame(1, Transaction::where('source_type', Payment::class)->where('source_id', $p->id)->where('bank_account_id', $bank->id)->count());
        $this->assertEquals(386.40, Payment::where('recurring_expense_id', $tnb->id)->value('amount'));
        $this->get(route('payment.index', ['month' => '2027-01']))->assertSee('2 of 2 done')->assertSee('Recorded');

        // February: skip TNB (no bill), undo works; pausing hides it.
        $this->post(route('recurring_expense.skip', $tnb), ['month' => '2027-02']);
        $this->get(route('payment.index', ['month' => '2027-02']))->assertSee('Skipped this month')->assertSee('1 of 2 done');
        $this->post(route('recurring_expense.unskip', $tnb), ['month' => '2027-02']);
        $this->assertFalse($tnb->fresh()->isSkipped('2027-02'));
        $this->post(route('recurring_expense.update', $tnb), ['title' => 'TNB', 'category' => 'electricity', 'day' => 15, 'every_months' => 1, 'start_ym' => '2027-01']);
        $this->get(route('payment.index', ['month' => '2027-02']))->assertDontSee('TNB')->assertSee('0 of 1 done');
    }
}
