<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Driver;
use App\Models\School;
use App\Models\Student;
use App\Models\TransportAssignment;
use App\Models\User;
use App\Support\LunchList;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Usual lunch days, the lunch week view, the transport "by driver" view, and deleting a driver. */
class LunchTransportWeekTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-08 07:00');   // Monday
        $this->admin = new User(['name' => 'Admin', 'username' => 'admin_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $this->admin->branch_id = Branch::orderBy('id')->value('id');
        $this->admin->save();
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_usual_lunch_days_and_week_view(): void
    {
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1, 'bath_lunch' => 1]);                                   // every weekday
        $abu = Student::create(['name' => 'Abu', 'is_active' => 1, 'bath_lunch' => 1, 'lunch_days' => [1, 3]]);             // Mon and Wed

        $this->assertSame(['Abu', 'Ali'], LunchList::suggested(Carbon::parse('2027-03-08'))['students']->pluck('name')->all());
        $this->assertSame(['Ali'], LunchList::suggested(Carbon::parse('2027-03-09'))['students']->pluck('name')->all());

        // The week shows the count per day; one day can be shown alone.
        $this->get(route('lunch.week', ['week' => '2027-03-15']))->assertOk()->assertSee('Abu')->assertSee('Ali')->assertSee('15 Mar');
        $this->get(route('lunch.week', ['week' => '2027-03-15', 'day' => '2027-03-16']))->assertOk()->assertSee('Ali')->assertDontSee('Abu');

        // Saving the student form keeps the lunch days; all five ticked = every day (empty).
        $this->post(route('student.update', $abu), ['name' => 'Abu', 'is_active' => 1, 'bath_lunch' => 1, 'lunch_days' => [2, 4]])->assertRedirect();
        $this->assertSame([2, 4], $abu->fresh()->lunch_days);
        $this->post(route('student.update', $abu), ['name' => 'Abu', 'is_active' => 1, 'bath_lunch' => 1, 'lunch_days' => [1, 2, 3, 4, 5]])->assertRedirect();
        $this->assertNull($abu->fresh()->lunch_days);
        $this->get(route('student.edit', $abu))->assertOk()->assertSee('Usual lunch days');
    }

    public function test_by_driver_week_and_delete_driver(): void
    {
        $school = School::create(['name' => 'SK Taman', 'pm_pickup_time' => '12:30']);
        $lim = Driver::create(['name' => 'Uncle Lim', 'is_active' => true]);
        $tan = Driver::create(['name' => 'Uncle Tan', 'is_active' => true]);
        $spare = Driver::create(['name' => 'Spare Driver', 'is_active' => true]);
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1, 'transport' => 1, 'school_id' => $school->id]);
        TransportAssignment::create(['student_id' => $ali->id, 'school_id' => $school->id, 'period' => 'pm', 'driver_id' => $lim->id, 'days' => [1, 2, 4]]);
        TransportAssignment::create(['student_id' => $ali->id, 'school_id' => $school->id, 'period' => 'pm', 'driver_id' => $tan->id, 'days' => [3, 5]]);

        $this->get(route('transport.driver', ['person' => 'd'.$lim->id]))->assertOk()->assertSee('Uncle Lim')->assertSee('Ali')->assertSee('SK Taman');
        $this->get(route('transport.driver', ['person' => 'd'.$tan->id, 'day' => '2027-03-10']))->assertOk()->assertSee('Ali');
        $this->get(route('transport.driver', ['person' => 'd'.$tan->id, 'day' => '2027-03-09']))->assertOk()->assertSee('No pickups.');

        // A driver with pickups is kept; one without is deleted.
        $this->delete(route('transport.driver.destroy', $lim))->assertRedirect(route('transport.index'))->assertSessionHas('error');
        $this->assertNotNull($lim->fresh());
        $this->delete(route('transport.driver.destroy', $spare))->assertRedirect(route('transport.index'))->assertSessionHas('success');
        $this->assertNull(Driver::find($spare->id));
    }
}
