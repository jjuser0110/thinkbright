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

/** Daycare menu: Attendance, Lunch, Transport. Enrolments live on the Students page. Lunch charges per meal without Bath & Lunch. */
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

        $this->get(route('dashboard'))->assertSeeInOrder([route('daycare_attendance.index'), route('lunch.index'), route('transport.driver'), route('one_to_one_timetable')])
            ->assertDontSee('/daycare/timetable')->assertDontSee(route('transport.driver').'?')->assertDontSee('"'.route('transport.daily').'"', false)
            ->assertDontSee('Enrolments');
        $this->get(route('enrolment.index'))->assertRedirect(route('student.index'));
        $this->get(route('student.index'))->assertOk()->assertSee('Daycare students')->assertSee('Monthly total')->assertSee('Ali')->assertSee('Abu');
        $this->get(route('student.index', ['service' => 'bath_lunch']))->assertOk()->assertSee('Ali')->assertDontSee('>Abu<', false);

        // Quick switch: transport on for Abu, then off again.
        $abu->update(['transport_fee' => 120]);   // transport needs the student's own price
        $this->post(route('student.service', $abu), ['service' => 'transport'])->assertRedirect();
        $this->assertTrue((bool) $abu->fresh()->transport);
        $this->post(route('student.service', $abu), ['service' => 'transport']);
        $this->assertFalse((bool) $abu->fresh()->transport);

        foreach (['lunch.index', 'transport.daily', 'transport.index'] as $page) {
            $this->get(route($page))->assertOk()->assertDontSee('Enrolled students');
        }
    }

    public function test_daycare_attendance_has_a_student_search(): void
    {
        $this->admin();
        $this->get(route('daycare_attendance.index'))->assertOk()->assertDontSee('id="find-student"', false);   // nobody to search yet
        Student::create(['name' => 'Ali Tan', 'c_name' => '陈阿里', 'is_active' => 1, 'daycare' => 1]);
        $this->get(route('daycare_attendance.index'))->assertOk()
            ->assertSee('id="find-student"', false)->assertSee('data-name="ali tan 陈阿里"', false)->assertSee('No students found.');
    }

    public function test_lunch_list_shows_bath_and_lunch_students_and_charges_others_the_price_typed(): void
    {
        $this->admin();
        \Carbon\Carbon::setTestNow('2026-12-08 10:00');
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1, 'daycare' => 1, 'bath_lunch' => 1]);
        $abu = Student::create(['name' => 'Abu', 'is_active' => 1, 'daycare' => 1]);
        // Fees are paid in advance: meals eaten in December go on January's bill.
        $month = AccountMonth::create(['month' => '01', 'year' => '2027', 'is_active' => 1]);
        $bill = Account::create(['student_id' => $abu->id, 'account_month_id' => $month->id, 'tuition' => 350, 'total' => 350]);

        // Abu (no Bath & Lunch) is not ticked, only offered under "Someone else eats today".
        $this->get(route('lunch.index', ['date' => '2026-12-08']))->assertOk()
            ->assertSeeInOrder(['Ali', 'Someone else eats today', 'Abu', 'tb-meal-price"', 'hidden', 'lunch_prices['.$abu->id], false)->assertDontSee('a meal')->assertDontSee('lunch_prices['.$ali->id, false);

        // A price is needed. He eats twice: RM 13.50 on his January bill; taken off again when unticked.
        $this->post(route('lunch.store'), ['date' => '2026-12-08', 'student_ids' => [$ali->id, $abu->id]])->assertSessionHasErrors('lunch_prices');
        foreach (['2026-12-07', '2026-12-08'] as $d) {
            $this->post(route('lunch.store'), ['date' => $d, 'student_ids' => [$ali->id, $abu->id], 'lunch_prices' => [$abu->id => $d === '2026-12-07' ? 6 : 7.5]])->assertSessionHasNoErrors();
        }
        $this->assertEquals(13.5, (float) $bill->fresh()->food);
        $this->assertSame(['lunch' => 13.5], \App\Support\FeeBreakdown::foodParts($bill->fresh()));
        $this->assertEquals(363.5, (float) $bill->fresh()->total);
        $this->get(route('lunch.index', ['date' => '2026-12-08']))->assertSee('value="7.50"', false);
        $this->post(route('lunch.store'), ['date' => '2026-12-08', 'student_ids' => [$ali->id], 'extra_sets' => 0, 'price_per_set' => 5])->assertRedirect();
        $this->assertEquals(6, (float) $bill->fresh()->food);
    }
}
