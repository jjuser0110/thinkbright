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
        // Old lunch days saved on a student are ignored: Bath & Lunch follows daycare, every Mon-Fri.
        $abu = Student::create(['name' => 'Abu', 'is_active' => 1, 'bath_lunch' => 1, 'lunch_days' => [1, 3]]);
        $chong = Student::create(['name' => 'Chong', 'is_active' => 1, 'bath_lunch' => 0]);

        $this->assertSame(['Abu', 'Ali'], LunchList::suggested(Carbon::parse('2027-03-08'))['students']->pluck('name')->all());
        $this->assertSame(['Abu', 'Ali'], LunchList::suggested(Carbon::parse('2027-03-09'))['students']->pluck('name')->all());
        $this->assertSame([], LunchList::suggested(Carbon::parse('2027-03-13'))['students']->pluck('name')->all());   // Saturday

        // The week shows the count per day; one day can be shown alone.
        $this->get(route('lunch.week', ['week' => '2027-03-15']))->assertOk()->assertSee('Abu')->assertSee('Ali')->assertSee('15 Mar')->assertDontSee('Chong');
        $this->get(route('lunch.week', ['week' => '2027-03-15', 'day' => '2027-03-16']))->assertOk()->assertSee('Ali')->assertSee('Abu');

        // The student form has no lunch days any more; saving it clears old ones.
        $this->get(route('student.edit', $abu))->assertOk()->assertDontSee('Usual lunch days');
        $this->post(route('student.update', $abu), ['name' => 'Abu', 'is_active' => 1, 'bath_lunch' => 1, 'lunch_days' => [2, 4]])->assertRedirect();
        $this->assertNull($abu->fresh()->lunch_days);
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

    public function test_all_drivers_summary_shows_each_driver_with_counts(): void
    {
        $school = School::create(['name' => 'SK Taman', 'pm_pickup_time' => '12:30']);
        $lim = Driver::create(['name' => 'Uncle Lim', 'is_active' => true]);
        $tan = Driver::create(['name' => 'Uncle Tan', 'is_active' => true]);
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1, 'transport' => 1, 'school_id' => $school->id]);
        $abu = Student::create(['name' => 'Abu', 'is_active' => 1, 'transport' => 1, 'school_id' => $school->id]);
        TransportAssignment::create(['student_id' => $ali->id, 'school_id' => $school->id, 'period' => 'pm', 'driver_id' => $lim->id, 'days' => [1, 2, 4]]);
        TransportAssignment::create(['student_id' => $abu->id, 'school_id' => $school->id, 'period' => 'pm', 'driver_id' => $tan->id, 'days' => [1, 2, 3, 4, 5]]);

        $res = $this->get(route('transport.driver', ['person' => 'all']))->assertOk()
            ->assertSee('All drivers')->assertSee('Uncle Lim')->assertSee('Uncle Tan')->assertDontSee('Ali');
        $counts = $res->viewData('counts');
        $this->assertSame(3, $counts['d'.$lim->id]->sum());
        $this->assertSame(5, $counts['d'.$tan->id]->sum());
        $this->assertSame([2, 2, 1, 2, 1], $res->viewData('days')->pluck('count')->values()->all());
        // The name opens that driver's schedule for the same week; week arrows keep "all".
        $res->assertSee(e(route('transport.driver', ['week' => '2027-03-08', 'person' => 'd'.$lim->id])), false)
            ->assertSee(e(route('transport.driver', ['week' => '2027-03-15', 'person' => 'all'])), false);

        // The default is still the first driver.
        $this->get(route('transport.driver'))->assertOk()->assertViewHas('person', 'd'.$lim->id);
    }

    public function test_driver_list_shows_branch_for_superadmin_viewing_all(): void
    {
        $other = Branch::create(['name' => 'Second Branch '.uniqid()]);
        $first = Branch::orderBy('id')->first();
        $here = Driver::create(['name' => 'Uncle Here', 'is_active' => true]);
        $there = new Driver(['name' => 'Uncle There', 'is_active' => true]);
        $there->branch_id = $other->id;
        $there->save();

        // A branch admin sees only their own drivers and no branch names.
        $this->get(route('transport.index'))->assertOk()->assertSee('Uncle Here')->assertDontSee('Uncle There')->assertDontSee($other->name);

        $boss = new User(['name' => 'Owner', 'username' => 'owner_'.uniqid(), 'role' => 'superadmin', 'is_active' => 1, 'password' => 'x']);
        $boss->save();
        $this->actingAs($boss)->get(route('transport.index'))->assertOk()
            ->assertSeeInOrder([$first->name, 'Uncle Here', $other->name, 'Uncle There']);
    }

    public function test_all_drivers_strip_keeps_every_div_closed(): void
    {
        Driver::create(['name' => 'Uncle Strip', 'is_active' => true]);
        $html = $this->get(route('transport.driver', ['person' => 'all']))->assertOk()->getContent();
        $this->assertSame(substr_count($html, '<div'), substr_count($html, '</div>'));
        // The five day cards sit side by side in one row, not nested inside each other.
        $this->assertSame(5, preg_match_all('/<div class="col">\s*<div class="card h-100/', $html));
    }
}
