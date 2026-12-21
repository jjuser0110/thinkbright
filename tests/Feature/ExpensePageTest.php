<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Expenses: one list per month with tabs, category totals, and locked automatic rows. */
class ExpensePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_month_tabs_totals_and_locked_auto_rows(): void
    {
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);
        \Carbon\Carbon::setTestNow('2026-12-08 18:00');
        $bank = BankAccount::create(['bank_id' => 1, 'account_name' => 'Centre', 'capital' => 0, 'amount' => 0]);

        $this->post(route('payment.store'), ['month_year' => '2026-12', 'title' => 'Rent December', 'amount' => 2000, 'category' => 'rent', 'bank_account_id' => $bank->id, 'paid_date' => '2026-12-05']);
        $this->post(route('payment.store'), ['month_year' => '2026-12', 'title' => 'Petrol van', 'amount' => 150, 'category' => 'transport']);
        $this->post(route('payment.store'), ['month_year' => '2026-11', 'title' => 'Old rent', 'amount' => 1900, 'category' => 'rent']);
        $this->post(route('lunch.store'), ['date' => '2026-12-08', 'extra_sets' => 10, 'price_per_set' => 6, 'bank_account_id' => '']);
        $lunch = Payment::where('category', 'lunch')->sole();

        $this->get(route('payment.index', ['month' => '2026-12']))->assertOk()
            ->assertSeeInOrder(['Spent this month', 'RM 2,210.00'])->assertSee('Rent · RM 2,000.00')->assertSee('Lunch · RM 60.00')
            ->assertSee('Rent December')->assertSee('Centre')->assertDontSee('Old rent')
            ->assertSee('All (3)')->assertSee('Lunch (1)')
            ->assertSee(route('lunch.index', ['date' => '2026-12-08']))->assertDontSee(route('payment.edit', $lunch));

        $this->get(route('payment.index', ['month' => '2026-12', 'tab' => 'transport']))->assertSee('Petrol van')->assertDontSee('Rent December')
            ->assertSee('Transport total: RM 150.00');

        // Automatic rows are changed on their own page only.
        $this->get(route('payment.edit', $lunch))->assertRedirect(route('lunch.index', ['date' => '2026-12-08']));
        $this->post(route('payment.destroy', $lunch))->assertForbidden();
        $this->assertNotNull($lunch->fresh());
        \Carbon\Carbon::setTestNow();
    }
}
