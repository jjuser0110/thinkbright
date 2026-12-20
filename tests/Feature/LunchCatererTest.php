<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\LunchSettlement;
use App\Models\Payment;
use App\Models\Transaction;
use App\Models\User;
use App\Support\BankLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Pay caterer" pays all unpaid lunches up to a date at once; the daily lunches stay as the expense. */
class LunchCatererTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private BankAccount $bank;

    protected function setUp(): void
    {
        parent::setUp();
        \Carbon\Carbon::setTestNow('2026-12-18 18:00');
        $this->admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $this->admin->branch_id = Branch::orderBy('id')->value('id');
        $this->admin->save();
        $this->actingAs($this->admin);
        \App\Models\Setting::set('lunch_auto', 0);
        $this->bank = BankAccount::create(['bank_id' => 1, 'account_name' => 'Centre', 'capital' => 0, 'amount' => 0]);
    }

    protected function tearDown(): void
    {
        \Carbon\Carbon::setTestNow();
        parent::tearDown();
    }

    private function lunch(string $date, int $sets): void
    {
        $this->post(route('lunch.store'), ['date' => $date, 'extra_sets' => $sets, 'price_per_set' => 6])->assertRedirect();
    }

    private function pay(string $upTo, array $with = [])
    {
        return $this->post(route('lunch.caterer.pay'), $with + ['branch_id' => $this->admin->branch_id, 'up_to' => $upTo, 'paid_on' => '2026-12-18', 'bank_account_id' => $this->bank->id]);
    }

    private function expenses(string $tab = 'lunch', string $month = '2026-12')
    {
        return $this->get(route('payment.index', ['month' => $month, 'tab' => $tab]))->assertOk();
    }

    private function superadmin(): User
    {
        $boss = new User(['name' => 'Super', 'username' => 'super_'.uniqid(), 'role' => 'superadmin', 'is_active' => 1, 'password' => 'x']);
        $boss->save();

        return $boss;
    }

    /** The rows of the expense table, as HTML. */
    private function rows(string $tab = 'lunch', string $month = '2026-12'): array
    {
        $html = $this->expenses($tab, $month)->getContent();
        $table = substr($html, strpos($html, 'id="expense-table"'));
        preg_match('/<tbody>(.*?)<\/tbody>/s', $table, $body);
        preg_match_all('/<tr>.*?<\/tr>/s', $body[1], $rows);

        return $rows[0];
    }

    public function test_pays_up_to_a_date_then_the_rest_then_undo(): void
    {
        $this->lunch('2026-11-30', 9);   // before the start date
        $this->lunch('2026-12-01', 10);
        $this->lunch('2026-12-07', 5);
        $this->lunch('2026-12-08', 2);
        $this->assertSame(0, Transaction::count());   // saving lunch takes no money out
        $this->expenses()->assertSee('Unpaid since 1 Dec 2026')->assertSee('RM 102.00')->assertSee('(3 days)');

        $this->pay('2026-12-07')->assertRedirect(route('payment.index', ['month' => '2026-12', 'tab' => 'lunch']))->assertSessionHas('success');
        $first = LunchSettlement::sole();
        $this->assertSame([90.0, '2026-12-07'], [(float) $first->amount, $first->up_to->toDateString()]);
        $this->assertSame(2, $first->payments()->count());
        $tx = Transaction::sole();
        $this->assertSame([-90.0, 'Lunch caterer 1 Dec – 7 Dec 2026', '2026-12-18'], [(float) $tx->amount, $tx->description, substr((string) $tx->date, 0, 10)]);
        $this->assertSame(-90.0, (float) $this->bank->fresh()->amount);
        $this->assertSame(4, Payment::count());   // no extra expense
        $this->expenses()->assertSee('Unpaid since 8 Dec 2026')->assertSee('Lunch total: RM 102.00');
        $this->asSuperadmin(fn () => $this->get(route('bank_account.transaction', $this->bank))->assertOk()->assertSee('Lunch caterer 1 Dec – 7 Dec 2026'));

        // The same days again: nothing to pay. Later days: a second payment for the rest only.
        $this->pay('2026-12-07')->assertSessionHas('error');
        $this->pay('2026-12-18', ['bank_account_id' => ''])->assertSessionHas('success');   // cash: no bank payment
        $this->assertSame([12.0, 1], [(float) LunchSettlement::orderByDesc('id')->first()->amount, Transaction::count()]);
        $this->expenses()->assertSee('All lunches are paid.')->assertDontSee('Unpaid');

        $this->post(route('lunch.caterer.destroy', $first))->assertSessionHas('success');
        $this->assertSame([1, 0, 4], [LunchSettlement::count(), Transaction::count(), Payment::count()]);
        $this->assertSame(0.0, (float) $this->bank->fresh()->amount);
        $this->assertSame(1, Payment::whereNotNull('lunch_settlement_id')->count());
        $this->expenses()->assertSee('Unpaid since 1 Dec 2026')->assertSee('RM 90.00');
    }

    public function test_lunches_paid_together_are_one_row_with_the_days_folded_away(): void
    {
        $this->lunch('2026-12-08', 5);
        $this->lunch('2026-12-07', 10);
        $this->lunch('2026-12-17', 1);
        $this->assertCount(3, $this->rows());
        $this->expenses()->assertDontSee('Show days');

        $this->pay('2026-12-08')->assertSessionHas('success');
        foreach (['lunch', 'all'] as $tab) {
            $list = $this->rows($tab);
            $this->assertCount(2, $list, $tab);   // the payment, and the unpaid day
            [$shown, $folded] = explode('class="collapse"', $list[0]);
            $this->assertStringContainsString('Lunch 7 Dec – 8 Dec 2026 (2 days)', $shown);
            $this->assertStringContainsString('Show days', $shown);
            $this->assertStringNotContainsString('07/12/2026', $shown);
            $this->assertStringContainsString('07/12/2026', $folded);
            $this->assertStringContainsString('08/12/2026', $folded);
            $this->assertStringContainsString('>90.00<', $folded);   // the row's amount column
            $this->assertStringContainsString('Paid on 18 Dec 2026 (', $folded);
            $this->assertStringContainsString('17/12/2026', $list[1]);
            $this->assertStringContainsString('Unpaid', $list[1]);
        }
        $this->expenses()->assertSee('Lunch total: RM 96.00');
        $this->expenses('all')->assertSee('Total: RM 96.00');

        $this->post(route('lunch.caterer.destroy', LunchSettlement::sole()));
        $this->assertCount(3, $this->rows());   // unpaid again: day by day
    }

    public function test_a_payment_over_two_months_shows_each_month_its_own_days(): void
    {
        \Carbon\Carbon::setTestNow('2027-01-06 18:00');
        $this->lunch('2026-12-30', 10);
        $this->lunch('2027-01-04', 5);
        $this->lunch('2027-01-05', 1);
        $this->pay('2027-01-05', ['paid_on' => '2027-01-06'])->assertSessionHas('success');
        $this->assertSame('Lunch caterer 30 Dec 2026 – 5 Jan 2027', Transaction::sole()->description);

        $this->assertStringContainsString('Lunch 30 Dec 2026 (1 day)', $this->rows()[0]);
        $this->assertStringContainsString('>60.00<', $this->rows()[0]);
        $this->assertStringContainsString('Lunch 4 Jan – 5 Jan 2027 (2 days)', $this->rows('lunch', '2027-01')[0]);
        $this->assertStringContainsString('>36.00<', $this->rows('lunch', '2027-01')[0]);
        $this->expenses()->assertSee('Lunch total: RM 60.00')->assertDontSee('since paid');
    }

    public function test_a_day_changed_after_paying_shows_the_difference(): void
    {
        $this->lunch('2026-12-07', 10);
        $this->pay('2026-12-07')->assertSessionHas('success');
        $this->expenses()->assertDontSee('since paid');
        $this->lunch('2026-12-07', 12);
        $this->expenses()->assertSee('RM 12.00 more since paid.')->assertDontSee('Unpaid');
        $this->lunch('2026-12-07', 9);
        $this->expenses()->assertSee('RM 6.00 less since paid.');
        $this->assertSame(-60.0, (float) $this->bank->fresh()->amount);   // what was paid stays

        // A day added later, before the date already paid up to, is still owed.
        $this->lunch('2026-12-04', 1);
        $this->expenses()->assertSee('Unpaid since 4 Dec 2026');
    }

    public function test_lunches_typed_in_by_hand(): void
    {
        $hand = fn (string $month, string $title) => Payment::create(['month' => $month, 'year' => '2026', 'title' => $title, 'amount' => 20, 'category' => 'lunch']);
        $dated = $hand('12', 'Lunch: Bread (02/12/2026)');   // its date is in the title
        $plain = $hand('12', 'Party lunch');                 // added today
        $hand('11', 'Old lunch');                            // November: never asked for
        $this->expenses('lunch', '2026-11')->assertSee('Old lunch')->assertSee('Unpaid since 2 Dec 2026');
        $this->assertStringNotContainsString('Unpaid', $this->rows('lunch', '2026-11')[0]);

        $this->pay('2026-12-17')->assertSessionHas('success');
        $this->assertNotNull($dated->fresh()->lunch_settlement_id);
        $this->assertNull($plain->fresh()->lunch_settlement_id);

        // Editing a paid one cannot take the money from the bank a second time.
        $this->post(route('payment.update', $dated), ['month_year' => '2026-12', 'title' => 'Lunch: Bread (02/12/2026)', 'amount' => 20, 'category' => 'lunch', 'bank_account_id' => $this->bank->id]);
        $this->assertSame(1, Transaction::count());
    }

    public function test_days_already_paid_from_the_bank_are_not_paid_twice(): void
    {
        $this->lunch('2026-12-07', 10);
        $this->lunch('2026-12-08', 5);
        $old = Payment::where('amount', 60)->sole();   // as saved when each day was paid from the bank
        BankLedger::debit($old, $this->bank->id, 60, '2026-12-07', $old->title);

        $this->expenses()->assertSee('Unpaid since 8 Dec 2026')->assertSee('RM 30.00');
        $this->pay('2026-12-18')->assertSessionHas('success');
        $this->assertSame(30.0, (float) LunchSettlement::sole()->amount);
        $this->assertNull($old->fresh()->lunch_settlement_id);
        $this->assertSame(-90.0, (float) $this->bank->fresh()->amount);
    }

    public function test_refuses_nothing_to_pay_future_dates_and_other_branches(): void
    {
        $this->lunch('2026-11-30', 10);
        $this->pay('2026-12-18')->assertSessionHas('error');
        $this->lunch('2026-12-07', 10);
        $this->pay('2026-12-06')->assertSessionHas('error');
        $this->pay('2026-12-19')->assertSessionHasErrors('up_to');
        $other = Branch::create(['name' => 'Other', 'code' => 'OTH']);
        $this->pay('2026-12-18', ['branch_id' => $other->id])->assertNotFound();

        $foreign = new BankAccount(['bank_id' => 1, 'account_name' => 'Theirs', 'capital' => 0, 'amount' => 0]);
        $foreign->branch_id = $other->id;
        $foreign->save();
        $this->pay('2026-12-18', ['bank_account_id' => $foreign->id])->assertSessionHas('error');
        $this->assertSame(0, LunchSettlement::count());

        $theirs = new LunchSettlement(['up_to' => '2026-12-18', 'amount' => 5, 'paid_on' => '2026-12-18']);
        $theirs->branch_id = $other->id;
        $theirs->save();
        $this->post(route('lunch.caterer.destroy', $theirs))->assertNotFound();
    }

    public function test_unpaid_lunches_add_up_and_are_not_on_the_dashboard(): void
    {
        $sum = function () {
            $this->get(route('dashboard'))->assertOk()->assertDontSee('caterer');   // the dashboard is about today only
            $s = \App\Support\LunchCaterer::sum(\App\Support\LunchCaterer::unpaid(today()->toDateString()));

            return $s ? [$s['since']->format('j M Y'), (float) $s['amount'], $s['days']] : null;
        };
        $this->lunch('2026-11-30', 9);
        $this->assertNull($sum());   // before 1 Dec 2026: never counted

        \Carbon\Carbon::setTestNow('2027-01-06 18:00');
        $this->lunch('2026-12-07', 10);
        $this->lunch('2027-01-05', 5);
        $this->lunch('2027-01-07', 5);   // ordered ahead: not owed yet
        $this->assertSame(['7 Dec 2026', 90.0, 2], $sum());

        $this->pay('2026-12-31')->assertSessionHas('success');
        $this->assertSame(['5 Jan 2027', 30.0, 1], $sum());
        $this->pay('2027-01-06')->assertSessionHas('success');
        $this->assertNull($sum());
    }

    public function test_superadmin_viewing_all_branches_pays_each_branch(): void
    {
        $this->lunch('2026-12-07', 10);
        $other = Branch::create(['name' => 'Other', 'code' => 'OTH']);
        $theirs = new Payment(['month' => '12', 'year' => '2026', 'title' => 'Lunch (03/12/2026)', 'amount' => 20, 'category' => 'lunch']);
        $theirs->branch_id = $other->id;
        $theirs->save();

        $this->actingAs($this->superadmin());
        $this->assertSame(2, substr_count($this->expenses()->getContent(), 'name="up_to"'));
        $this->pay('2026-12-18')->assertSessionHas('success');
        $this->assertSame([$this->admin->branch_id, 60.0], [LunchSettlement::sole()->branch_id, (float) LunchSettlement::sole()->amount]);
        $this->assertSame(1, substr_count($this->expenses()->assertSee('Paid on 18 Dec 2026')->getContent(), 'name="up_to"'));
    }
}
