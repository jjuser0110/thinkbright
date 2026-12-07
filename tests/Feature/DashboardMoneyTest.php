<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\Payment;
use App\Models\Salary;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardMoneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_boss_dashboard_shows_money_this_month(): void
    {
        $branch = Branch::orderBy('id')->value('id');
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = $branch;
        $admin->save();
        $this->actingAs($admin);

        $month = AccountMonth::create(['month' => now()->format('m'), 'year' => now()->format('Y'), 'is_active' => 1]);
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1]);
        Account::create(['student_id' => $ali->id, 'account_month_id' => $month->id, 'tuition' => 510, 'total' => 510, 'paid' => now()]);
        Account::create(['student_id' => $ali->id, 'account_month_id' => $month->id, 'tuition' => 300, 'total' => 300]);
        Payment::create(['month' => now()->format('m'), 'year' => now()->format('Y'), 'title' => 'Rent', 'amount' => 120]);
        Salary::create(['user_id' => $admin->id, 'year_month' => now()->format('Y-m'), 'month' => now()->format('m'), 'year' => now()->format('Y'),
            'payment_date' => now()->toDateString(), 'employer_total_paid' => 200]);

        // A branch admin does not see it; the superadmin (boss) does.
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Money this month');
        $boss = new User(['name' => 'Owner', 'username' => 'owner_'.uniqid(), 'role' => 'superadmin', 'is_active' => 1, 'password' => 'x']);
        $boss->save();
        $this->actingAs($boss)->get(route('dashboard'))->assertOk()
            ->assertSee('Money this month')
            ->assertSeeInOrder(['Collected', 'RM 510.00', 'Expenses', 'RM 120.00', 'Salaries', 'RM 200.00', 'Income', 'RM 190.00', 'Outstanding', 'RM 300.00']);
    }
}
