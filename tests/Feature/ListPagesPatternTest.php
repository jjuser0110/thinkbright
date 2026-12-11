<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Monthly Account works like Payroll (no refresh button: new students join when the month opens); list pages share one table style. */
class ListPagesPatternTest extends TestCase
{
    use RefreshDatabase;

    public function test_month_sheet_adds_new_students_and_lists_share_one_pattern(): void
    {
        Carbon::setTestNow('2026-12-10');
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'superadmin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);
        $month = AccountMonth::create(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1]);

        $this->get(route('account_month.index'))->assertOk()->assertDontSee('fa-refresh')
            ->assertSeeInOrder(['Month', 'Year', 'Students', 'Total billed', 'Paid', 'Not paid yet']);
        $this->get(route('salary.index'))->assertOk()->assertSeeInOrder(['Month', 'Year', 'Teachers', 'Total net pay', 'Paid', 'Not paid yet']);

        $this->get(route('account_month.edit', $month))->assertOk();
        $this->assertTrue(Account::where('account_month_id', $month->id)->where('student_id', $ali->id)->exists());
        // Deleted from the month on purpose: opening the sheet again does not bring the row back.
        Account::where('account_month_id', $month->id)->where('student_id', $ali->id)->first()->delete();
        $this->get(route('account_month.edit', $month))->assertOk();
        $this->assertFalse(Account::where('account_month_id', $month->id)->where('student_id', $ali->id)->exists());

        foreach (['student.index', 'one_to_one.index', 'leave.index', 'makeup.index', 'transport.index', 'recurring_expense.index', 'school.index', 'user.index'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('table table-striped align-middle tb-list', false);
        }
    }

    public function test_payroll_month_can_be_deleted_only_while_nobody_is_paid(): void
    {
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'superadmin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);
        $a = \App\Models\Salary::create(['user_id' => $admin->id, 'month' => '11', 'year' => '2026', 'year_month' => '2026-11', 'net_pay' => 100]);
        $b = \App\Models\Salary::create(['user_id' => $admin->id, 'month' => '10', 'year' => '2026', 'year_month' => '2026-10', 'net_pay' => 100]);
        $b->forceFill(['paid_at' => now()])->save();

        $this->get(route('salary.index'))->assertOk()->assertSee(route('salary.destroy_month', '2026-11'))->assertDontSee(route('salary.destroy_month', '2026-10'));
        $this->post(route('salary.destroy_month', '2026-10'))->assertRedirect()->assertSessionHas('error');
        $this->assertNotNull($b->fresh());
        $this->post(route('salary.destroy_month', '2026-11'))->assertRedirect()->assertSessionHas('success');
        $this->assertNull(\App\Models\Salary::find($a->id));
    }
}
