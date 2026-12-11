<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Daycare menu: Attendance, Lunch, Transport, Timetable. Enrolments live on the Students page. Lunch charges per meal without Bath & Lunch. */
class DaycareMenuTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);

        return $admin;
    }

    public function test_daycare_menu_and_students_page_tiles_filter_and_switches(): void
    {
        $this->admin();
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1, 'daycare' => 1, 'bath_lunch' => 1]);
        $abu = Student::create(['name' => 'Abu', 'is_active' => 1]);

        $this->get(route('dashboard'))->assertSeeInOrder([route('daycare_attendance.index'), route('lunch.index'), route('transport.driver'), route('timetable.index')])
            ->assertDontSee('Enrolments');
        $this->get(route('enrolment.index'))->assertRedirect(route('student.index'));
        $this->get(route('student.index'))->assertOk()->assertSee('Daycare students')->assertSee('Monthly total')->assertSee('Ali')->assertSee('Abu');
        $this->get(route('student.index', ['service' => 'bath_lunch']))->assertOk()->assertSee('Ali')->assertDontSee('>Abu<', false);

        // Quick switch: transport on for Abu, then off again.
        $this->post(route('student.service', $abu), ['service' => 'transport'])->assertRedirect();
        $this->assertTrue((bool) $abu->fresh()->transport);
        $this->post(route('student.service', $abu), ['service' => 'transport']);
        $this->assertFalse((bool) $abu->fresh()->transport);

        foreach (['lunch.index', 'transport.daily', 'transport.index'] as $page) {
            $this->get(route($page))->assertOk()->assertDontSee('Enrolled students');
        }
    }

    public function test_lunch_list_shows_bath_and_lunch_students_and_charges_others_per_meal(): void
    {
        $this->admin();
        \Carbon\Carbon::setTestNow('2026-12-08 10:00');
        Setting::set('lunch_meal_price', 6);
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1, 'daycare' => 1, 'bath_lunch' => 1]);
        $abu = Student::create(['name' => 'Abu', 'is_active' => 1, 'daycare' => 1]);
        $month = AccountMonth::create(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $bill = Account::create(['student_id' => $abu->id, 'account_month_id' => $month->id, 'tuition' => 350, 'total' => 350]);

        // Abu (no Bath & Lunch) is not ticked, only offered under "Someone else eats today".
        $this->get(route('lunch.index', ['date' => '2026-12-08']))->assertOk()
            ->assertSeeInOrder(['Ali', 'Someone else eats today', 'Abu'])->assertSee('RM 6.00 a meal', false);

        // He eats twice: RM 12 on his December bill; taken off again when unticked.
        foreach (['2026-12-07', '2026-12-08'] as $d) {
            $this->post(route('lunch.store'), ['date' => $d, 'student_ids' => [$ali->id, $abu->id], 'extra_sets' => 0, 'price_per_set' => 5]);
        }
        $this->assertEquals(12, (float) $bill->fresh()->food);
        $this->assertEquals(362, (float) $bill->fresh()->total);
        $this->get(route('lunch.index', ['date' => '2026-12-08']))->assertSee('per meal');
        $this->post(route('lunch.store'), ['date' => '2026-12-08', 'student_ids' => [$ali->id], 'extra_sets' => 0, 'price_per_set' => 5])->assertRedirect();
        $this->assertEquals(6, (float) $bill->fresh()->food);
    }
}
