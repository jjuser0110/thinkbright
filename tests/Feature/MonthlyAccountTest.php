<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlyAccountTest extends TestCase
{
    use RefreshDatabase;

    private function admin(Branch $branch): User
    {
        $user = new User(['name' => 'Admin', 'username' => 'admin_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $user->branch_id = $branch->id;
        $user->save();

        return $user;
    }

    private function bill(AccountMonth $month, string $name, array $amounts = []): Account
    {
        $student = new Student(['name' => $name, 'is_active' => 1, 'parent_contact' => '012-345 6789']);
        $student->branch_id = $month->branch_id;
        $student->save();

        return Account::create(['student_id' => $student->id, 'account_month_id' => $month->id] + $amounts);
    }

    public function test_students_are_listed_a_to_z_and_cells_save(): void
    {
        $branch = Branch::orderBy('id')->first();
        $month = new AccountMonth(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $month->branch_id = $branch->id;
        $month->save();
        $zara = $this->bill($month, 'Zara Lim', ['deposit' => 300, 'total' => 300]);   // typed on the bill, not from enrolment
        $this->bill($month, 'Ali Tan');
        $admin = $this->admin($branch);

        $this->actingAs($admin)->get(route('account_month.edit', $month))->assertOk()
            ->assertSeeInOrder(['Ali Tan', 'Zara Lim'])
            ->assertSee('data-phone="60123456789"', false);

        $this->actingAs($admin)->postJson(route('account_month.cell', $month), ['account_id' => $zara->id, 'field' => 'material', 'value' => '160'])
            ->assertOk()->assertJson(['total' => 460]);
        $this->actingAs($admin)->postJson(route('account_month.cell', $month), ['account_id' => $zara->id, 'field' => 'remarks', 'value' => 'Pays 15th / cash'])->assertOk();
        $this->actingAs($admin)->postJson(route('account_month.cell', $month), ['account_id' => $zara->id, 'field' => 'paid', 'value' => 'yes'])
            ->assertOk()->assertJsonPath('paid', now()->format('d M Y'));
        $this->actingAs($admin)->postJson(route('account_month.cell', $month), ['account_id' => $zara->id, 'field' => 'deposit', 'value' => ''])
            ->assertOk()->assertJson(['total' => 160]);

        $zara->refresh();
        $this->assertSame('Pays 15th / cash', $zara->remarks);
        $this->assertNotNull($zara->paid);
        $this->assertNull($zara->deposit);

        $this->actingAs($admin)->postJson(route('account_month.cell', $month), ['account_id' => $zara->id, 'field' => 'total', 'value' => '1'])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('account_month.cell', $month), ['account_id' => $zara->id, 'field' => 'food', 'value' => 'abc'])->assertStatus(422);
    }

    public function test_cannot_save_a_bill_of_another_month_or_branch(): void
    {
        $kepong = Branch::orderBy('id')->first();
        $puchong = Branch::create(['name' => 'Puchong', 'is_active' => true]);
        $mine = new AccountMonth(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $mine->branch_id = $kepong->id;
        $mine->save();
        $theirs = new AccountMonth(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $theirs->branch_id = $puchong->id;
        $theirs->save();
        $other = $this->bill($theirs, 'Bala');

        $admin = $this->admin($kepong);
        $this->actingAs($admin)->postJson(route('account_month.cell', $mine), ['account_id' => $other->id, 'field' => 'food', 'value' => '1'])->assertNotFound();
        $this->actingAs($admin)->postJson(route('account_month.cell', $theirs), ['account_id' => $other->id, 'field' => 'food', 'value' => '1'])->assertNotFound();
    }
}
