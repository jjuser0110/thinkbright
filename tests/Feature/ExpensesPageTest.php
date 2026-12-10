<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\RecurringExpense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Expenses page: month on top (branch from the top bar), summary cards, monthly bills explained; the boss picks a branch. */
class ExpensesPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_layout_and_branch_choice(): void
    {
        $boss = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'superadmin', 'is_active' => 1, 'password' => 'x']);
        $boss->save();
        $this->actingAs($boss);
        $kepong = Branch::orderBy('id')->first();
        $other = Branch::where('id', '!=', $kepong->id)->first() ?? Branch::create(['name' => 'Cheras']);

        $this->get(route('payment.index', ['month' => '2026-12']))->assertOk()
            ->assertSeeInOrder(['Expenses 12/2026', 'Spent this month', 'Monthly bills', 'Add your first monthly bill', 'All expenses this month']);

        // A monthly bill saved into the branch chosen on the form.
        $this->get(route('recurring_expense.create'))->assertOk()->assertSee('name="branch_id"', false);
        $this->post(route('recurring_expense.store'), ['branch_id' => $other->id, 'title' => 'Shoplot rent', 'category' => 'rent', 'amount' => 1500, 'day' => 1, 'every_months' => 1, 'start_ym' => '2026-12', 'is_active' => 1])->assertRedirect();
        $this->assertSame($other->id, RecurringExpense::allBranches()->where('title', 'Shoplot rent')->value('branch_id'));

        // Switching branch on the page: Kepong does not see the other branch's rent; the other branch does.
        $this->get(route('payment.index', ['month' => '2026-12', 'branch' => $kepong->id]))->assertOk()->assertDontSee('Shoplot rent');
        $this->get(route('payment.index', ['month' => '2026-12', 'branch' => $other->id]))->assertOk()->assertSee('Shoplot rent')->assertSee('0 of 1 done');
        $this->get(route('payment.index', ['branch' => 'all']))->assertOk()->assertSee('Shoplot rent');
    }
}
