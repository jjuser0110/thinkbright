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

    public function test_income_goes_only_into_a_bank_account_of_its_own_branch(): void
    {
        $here = Branch::orderBy('id')->first();
        $there = Branch::create(['name' => 'Puchong', 'is_active' => true]);
        $user = function (string $role) use ($here) {
            $u = new User(['name' => $role, 'username' => $role.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
            $u->branch_id = $role === 'admin' ? $here->id : null;
            $u->save();

            return $u;
        };
        [$mine, $theirs] = collect([[$here, 'Centre'], [$there, 'Puchong bank']])->map(function ($b) {
            $a = new BankAccount(['bank_id' => 1, 'account_name' => $b[1], 'capital' => 0, 'amount' => 0]);
            $a->branch_id = $b[0]->id;
            $a->save();

            return $a;
        })->all();
        $row = fn ($bank, $more = []) => $more + ['received_date' => '2026-12-03', 'title' => 'Rent', 'amount' => 100, 'bank_account_id' => $bank->id];

        // Admin: another branch's account is neither offered nor accepted, on a new or a saved income.
        $this->actingAs($user('admin'))->get(route('extra_received.create'))->assertSee('Centre')->assertDontSee('Puchong bank');
        $this->post(route('extra_received.store'), $row($theirs))->assertSessionHasErrors(['bank_account_id' => 'Choose a bank account of the same branch.']);
        $this->assertSame(0, ExtraReceived::count());
        $this->post(route('extra_received.store'), $row($mine))->assertSessionHasNoErrors();
        $income = ExtraReceived::sole();
        $this->post(route('extra_received.update', $income), $row($theirs))->assertSessionHasErrors('bank_account_id');

        // The boss: the account must be of the branch picked on the form, or of the saved income's branch.
        $this->actingAs($user('superadmin'))->get(route('extra_received.create'))->assertSee('Centre')->assertSee('Puchong bank');
        $this->get(route('extra_received.edit', $income))->assertSee('Centre')->assertDontSee('Puchong bank');
        $this->post(route('extra_received.store'), $row($mine, ['branch_id' => $there->id]))->assertSessionHasErrors('bank_account_id');
        $this->post(route('extra_received.store'), $row($theirs, ['branch_id' => $there->id]))->assertSessionHasNoErrors();
        $this->assertSame([100.0, 100.0], [(float) $mine->fresh()->amount, (float) $theirs->fresh()->amount]);
    }
}
