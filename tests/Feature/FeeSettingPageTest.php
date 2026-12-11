<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\School;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeeSettingPageTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_fee_page_prices_and_handling_percent_on_teachers_page(): void
    {
        Carbon::setTestNow('2026-12-09 10:00');
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);
        $school = School::create(['name' => 'SK Taman', 'transport_fee' => 80]);
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1, 'daycare' => 1, 'transport' => 1, 'school_id' => $school->id]);
        $bill = Account::create(['student_id' => $ali->id, 'account_month_id' => AccountMonth::create(['month' => '12', 'year' => '2026', 'is_active' => 1])->id, 'total' => 0]);

        $this->get(route('fee_setting.edit'))->assertOk()->assertSee('Daycare')->assertSee('1-to-1 classes')
            ->assertDontSee('Transport fee by school')->assertSee('name="handling_commission_percent"', false)->assertSee(route('school.index'));
        $this->get(route('dashboard'))->assertSee(route('fee_setting.edit'));   // in the menu (Master Setting)

        $this->post(route('fee_setting.update'), ['daycare_fee' => 400, 'bath_lunch_fee' => 150, 'days_per_month' => 22, 'one_to_one_lessons' => 4, 'one_to_one_fee' => 220])
            ->assertSessionHasNoErrors()->assertRedirect(route('fee_setting.edit'));
        $this->assertSame(400.0, Setting::daycareFee());
        $this->assertEquals(400, $bill->fresh()->tuition);    // this month's unpaid bill follows
        $this->assertEquals(80, $bill->fresh()->transport);   // the school's transport fee

        // Handling commission is set on the Fee Setting page (moved from the Teachers page).
        $this->get(route('user.index'))->assertOk()->assertDontSee('name="handling_commission_percent"', false);
        $this->post(route('fee_setting.update'), ['daycare_fee' => 400, 'bath_lunch_fee' => 150, 'days_per_month' => 22, 'one_to_one_lessons' => 4, 'one_to_one_fee' => 220, 'handling_commission_percent' => 15])
            ->assertSessionHasNoErrors()->assertRedirect(route('fee_setting.edit'));
        $this->assertSame(15.0, \App\Support\Commission::handlingPercent());
        $this->post(route('user.handling_percent'), ['handling_commission_percent' => 12])->assertRedirect(route('user.index'));
        $this->assertSame(12.0, \App\Support\Commission::handlingPercent());
    }
}
