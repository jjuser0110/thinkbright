<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\ExtraReceived;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Other income (room rent...): covers several months, paid into a bank, counted in the month received. */
class OtherIncomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_rent_for_three_months_into_bank_and_next_payment_copied(): void
    {
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);
        $bank = BankAccount::create(['bank_id' => 1, 'account_name' => 'Centre', 'capital' => 0, 'amount' => 0]);

        $this->get(route('dashboard'))->assertSee(route('extra_received.index'));
        $this->get(route('extra_received.create'))->assertOk()->assertSee('Room rental');
        $this->post(route('extra_received.store'), ['received_date' => '2026-12-03', 'category' => 'Room rental', 'payer' => 'Mr Tan', 'title' => 'Room 2 rent',
            'amount' => 1500, 'covers_from' => '2026-12', 'covers_to' => '2027-02', 'bank_account_id' => $bank->id])
            ->assertSessionHasNoErrors()->assertRedirect(route('extra_received.index', ['month' => '2026-12']));
        $rent = ExtraReceived::sole();
        $this->assertSame('12', (string) $rent->month);
        $this->assertSame(1500.0, (float) $bank->fresh()->amount);

        $this->get(route('extra_received.index', ['month' => '2026-12']))->assertOk()
            ->assertSeeInOrder(['Received this month', 'RM 1,500.00', 'Into bank / cash', 'All income this month'])->assertSee('Mr Tan')->assertSee('Dec 2026 – Feb 2027 (3 months)')->assertSee('Centre');
        $this->post(route('extra_received.store'), ['received_date' => '2026-12-05', 'category' => 'Book sales', 'title' => 'Workbooks', 'amount' => 80, 'bank_account_id' => '']);
        $this->get(route('extra_received.index', ['month' => '2026-12']))->assertSee('Book sales · RM 80.00');
        $this->get(route('extra_received.create'))->assertDontSee('income-types', false);   // Type is free text, no suggestion list

        // Next payment: same renter, next three months, same bank.
        $this->get(route('extra_received.create', ['copy' => $rent->id]))->assertOk()
            ->assertSee('value="Mr Tan"', false)->assertSee('value="2027-03"', false)->assertSee('value="2027-05"', false)
            ->assertSee('<option value="'.$bank->id.'" selected', false);

        $this->post(route('extra_received.destroy', $rent))->assertRedirect();
        $this->assertSame(0.0, (float) $bank->fresh()->amount);
    }
}
