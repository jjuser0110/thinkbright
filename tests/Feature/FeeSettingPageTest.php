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

    public function test_fee_page_is_hidden_and_its_saved_values_are_still_used(): void
    {
        Carbon::setTestNow('2026-12-09 10:00');
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'superadmin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);
        $this->withSession(['branch_id' => $admin->branch_id]);
        $school = School::create(['name' => 'SK Taman', 'transport_fee' => 70]);
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1, 'daycare' => 1, 'transport' => 1, 'transport_fee' => 80, 'school_id' => $school->id]);
        $bill = Account::create(['student_id' => $ali->id, 'account_month_id' => AccountMonth::create(['month' => '12', 'year' => '2026', 'is_active' => 1])->id, 'total' => 0]);

        // No menu line and no page, even for the superadmin.
        $this->get(route('dashboard'))->assertOk()->assertDontSee('fee-setting')->assertDontSee('Fees &amp; commission', false);
        $this->get('/fee-setting')->assertNotFound();
        $this->post('/fee-setting', ['daycare_fee' => 1])->assertNotFound();

        // The values saved there before are still the defaults.
        foreach (['daycare_fee' => 400, 'one_to_one_fee' => 230, 'one_to_one_commission' => 45, 'tt_add_fee' => 30, 'tt_add_mode' => 'month', 'daycare_daily_fee' => 18] as $key => $value) {
            Setting::set($key, $value);
        }
        \App\Support\BillRefresh::account($bill->fresh());
        $this->assertEquals(400, $bill->fresh()->tuition);
        $this->assertEquals(80, $bill->fresh()->transport);   // the student's own transport price
        $this->assertSame(['month', 30.0, 45.0, 18.0], [Setting::extraMode('tt_add'), Setting::extraFee('tt_add'), Setting::oneToOneCommission(), Setting::dailyFee('daycare')]);
        $this->get(route('student.create'))->assertOk()->assertSee('Default RM400.00')->assertSee('230');

        $this->get(route('user.index'))->assertOk()->assertDontSee('name="handling_commission_percent"', false);
        $this->post(route('user.handling_percent'), ['handling_commission_percent' => 12])->assertRedirect(route('user.index'));
        $this->assertSame(12.0, \App\Support\Commission::handlingPercent());
    }
}
