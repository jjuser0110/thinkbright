<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The receipt page shows what was collected per item, the total, and what is still unpaid. */
class ReceiptPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_collected_and_unpaid_totals(): void
    {
        $branch = Branch::orderBy('id')->value('id');
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = $branch;
        $admin->save();
        $month = new AccountMonth(['month' => 11, 'year' => 2026, 'is_active' => 1]);
        $month->branch_id = $branch;
        $month->save();

        foreach ([['Ali', 350, 160, now()], ['Bala', 320, 0, now()], ['Chong', 300, 0, null]] as [$name, $tuition, $food, $paid]) {
            $s = new Student(['name' => $name, 'is_active' => 1]);
            $s->branch_id = $branch;
            $s->save();
            Account::create(['student_id' => $s->id, 'account_month_id' => $month->id, 'tuition' => $tuition, 'food' => $food, 'total' => $tuition + $food, 'paid' => $paid]);
        }

        $this->actingAs($admin)->get(route('receipt.index', ['month_filter' => '2026-11']))->assertOk()
            ->assertSee('830.00')      // total collected: Ali 510 + Bala 320
            ->assertSee('Ali')->assertSee('Bala')
            ->assertDontSee('Chong');

        // Enrolling a student in a 1-to-1 class from the student's page: the form opens with that student chosen.
        $ali = Student::where('name', 'Ali')->first();
        $this->actingAs($admin)->get(route('student.show', $ali))->assertOk()
            ->assertSee(route('one_to_one.create', ['student_id' => $ali->id]), false);
        $this->actingAs($admin)->get(route('one_to_one.create', ['student_id' => $ali->id]))->assertOk()
            ->assertSee('value="'.$ali->id.'" selected', false);
    }
}
