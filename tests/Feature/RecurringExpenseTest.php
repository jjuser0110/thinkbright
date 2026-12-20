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
            'start_ym' => '2027-01', 'is_active' => 1])->assertRedirect(route('recurring_expense.index'));
        $this->post(route('recurring_expense.store'), ['title' => 'TNB', 'category' => 'electricity', 'amount_varies' => 1,
            'start_ym' => '2027-01', 'is_active' => 1]);
        $this->post(route('recurring_expense.store'), ['title' => 'Insurance', 'category' => 'other', 'amount' => 1200,
            'start_ym' => '2027-03', 'is_active' => 1]);
        [$rent, $tnb, $insurance] = RecurringExpense::orderBy('id')->get()->all();
        $this->get(route('recurring_expense.index'))->assertOk()->assertSee('Shop rent')->assertDontSee('How often');

        // January: rent and TNB to do; insurance only from March, then every month.
        $this->get(route('payment.index', ['month' => '2027-01']))->assertOk()
            ->assertSee('Monthly bills')->assertSee('0 of 2 done')->assertSee('Shop rent')->assertSee('TNB')->assertDontSee('Insurance');
        $this->assertTrue(! $insurance->isDue('2027-02') && $insurance->isDue('2027-03') && $insurance->isDue('2027-04'));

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
        $this->post(route('recurring_expense.update', $tnb), ['title' => 'TNB', 'category' => 'electricity', 'start_ym' => '2027-01']);
        $this->get(route('payment.index', ['month' => '2027-02']))->assertDontSee('TNB')->assertSee('0 of 1 done');
    }

    public function test_every_unpaid_bill_is_found_and_none_is_on_the_dashboard(): void
    {
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);
        \Carbon\Carbon::setTestNow('2027-01-03 10:00');
        $unpaid = fn () => RecurringExpense::unpaid()->map(fn ($u) => $u['bill']->title.' '.$u['month']->format('Y-m').' '.($u['amount'] ?? '-'))->sort()->values()->all();
        $base = ['category' => 'other', 'is_active' => true];
        $rent = RecurringExpense::create(['title' => 'Shop rent', 'amount' => 2500, 'start_ym' => '2026-09'] + $base);
        RecurringExpense::create(['title' => 'Paused', 'amount' => 10, 'start_ym' => '2026-09', 'is_active' => false] + $base);
        RecurringExpense::create(['title' => 'Later', 'amount' => 10, 'start_ym' => '2027-02'] + $base);
        $other = Branch::create(['name' => 'Other', 'code' => 'OTH']);
        $theirs = new RecurringExpense(['title' => 'Their rent', 'amount' => 900, 'start_ym' => '2027-01'] + $base);
        $theirs->branch_id = $other->id;
        $theirs->save();

        // Sep to Jan, this month included. The dashboard is about today: nothing to pay there.
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Shop rent');
        $this->assertSame(['Shop rent 2026-09 2500', 'Shop rent 2026-10 2500', 'Shop rent 2026-11 2500', 'Shop rent 2026-12 2500', 'Shop rent 2027-01 2500'], $unpaid());

        // Paying or skipping a month removes only that month.
        $this->post(route('recurring_expense.pay', $rent), ['month' => '2026-10', 'amount' => 2500, 'paid_date' => '2026-10-15'])->assertSessionHas('success');
        $this->assertSame(['Shop rent 2026-09 2500', 'Shop rent 2026-11 2500', 'Shop rent 2026-12 2500', 'Shop rent 2027-01 2500'], $unpaid());
        $this->post(route('recurring_expense.skip', $rent), ['month' => '2026-11']);
        $this->assertSame(['Shop rent 2026-09 2500', 'Shop rent 2026-12 2500', 'Shop rent 2027-01 2500'], $unpaid());

        // A bill with no usual amount still shows.
        RecurringExpense::create(['title' => 'TNB', 'amount_varies' => true, 'start_ym' => '2027-01'] + $base);
        $this->assertContains('TNB 2027-01 -', $unpaid());

        $boss = new User(['name' => 'Super', 'username' => 'super_'.uniqid(), 'role' => 'superadmin', 'is_active' => 1, 'password' => 'x']);
        $boss->save();
        $this->actingAs($boss);
        $this->assertContains('Their rent 2027-01 900', $unpaid());
    }
}
