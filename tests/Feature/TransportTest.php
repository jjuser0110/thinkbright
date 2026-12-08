<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Driver;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Models\TransportAssignment;
use App\Models\User;
use App\Support\TransportList;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $amy;
    private School $school;
    private Student $ali;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-08 07:00');   // Monday
        $branch = Branch::orderBy('id')->value('id');
        foreach (['admin' => 'admin', 'amy' => 'teacher'] as $prop => $role) {
            $this->$prop = new User(['name' => ucfirst($prop), 'username' => $prop.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
            $this->$prop->branch_id = $branch;
            $this->$prop->save();
        }
        $this->actingAs($this->admin);
        $this->school = School::create(['name' => 'SK Taman', 'address' => 'Jalan Taman, Kuching', 'transport_fee' => 80, 'am_pickup_time' => '07:00', 'pm_pickup_time' => '12:30']);
        $this->ali = Student::create(['name' => 'Ali', 'is_active' => 1, 'transport' => 1, 'school_id' => $this->school->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_assignments_daily_list_with_teacher_custom_time_and_one_day_change(): void
    {
        $this->post(route('transport.driver.store'), ['name' => 'Uncle Lim', 'phone' => '0123'])->assertRedirect();
        $lim = Driver::firstOrFail();

        // Afternoon (school time 12:30) by Uncle Lim on weekdays; morning by teacher Amy at 06:45 on Mondays.
        $this->post(route('transport.store'), ['student_id' => $this->ali->id, 'period' => 'pm', 'person' => 'd'.$lim->id, 'days' => [1, 2, 3, 4, 5]])->assertRedirect();
        $this->post(route('transport.store'), ['student_id' => $this->ali->id, 'period' => 'am', 'person' => 't'.$this->amy->id, 'pickup_time' => '06:45', 'days' => [1]])->assertRedirect();
        $pm = TransportAssignment::where('period', 'pm')->firstOrFail();
        $this->assertSame($this->school->id, $pm->school_id);   // the student's school by default
        $this->get(route('transport.index'))->assertOk()->assertSee('Every week')->assertSee('Uncle Lim');
        $this->get(route('transport.create', ['student_id' => $this->ali->id]))->assertOk();
        $this->get(route('transport.edit', $pm))->assertOk()->assertSee('Uncle Lim');
        $this->get(route('school.edit', $this->school))->assertOk()->assertSee('Afternoon pickup time');

        $rows = TransportList::forDate(today());
        $this->assertSame([['am', '06:45', 'Amy'], ['pm', '12:30', 'Uncle Lim']], $rows->map(fn ($r) => [$r['period'], $r['time'], $r['person']])->all());
        $this->assertSame('Jalan Taman, Kuching', $rows[1]['area']);
        $this->assertSame(1, TransportList::forDate(Carbon::parse('2027-03-09'))->count());   // Tuesday: afternoon only

        $this->get(route('transport.daily'))->assertOk()->assertSee('Uncle Lim')->assertSee('SK Taman')->assertSee('12:30');
        $this->get(route('dashboard'))->assertOk()->assertSee('Pickups today')->assertSee('Uncle Lim');

        // School activity: today the pickup is at 14:00 by Amy instead.
        $this->post(route('transport.adjust', $pm), ['date' => '2027-03-08', 'pickup_time' => '14:00', 'person' => 't'.$this->amy->id])->assertRedirect();
        $pmRow = TransportList::forDate(today())->firstWhere('period', 'pm');
        $this->assertSame(['14:00', 'Amy'], [$pmRow['time'], $pmRow['person']]);
        $this->assertSame('12:30', TransportList::forDate(Carbon::parse('2027-03-09'))->first()['time']);

        // Student on leave: listed but not counted as a pickup.
        StudentLeave::create(['student_id' => $this->ali->id, 'start_date' => '2027-03-08', 'end_date' => '2027-03-08', 'reason' => 'Sick']);
        $this->assertSame(0, TransportList::active(today())->count());
    }

    public function test_one_week_only_assignment_and_no_pickup_day(): void
    {
        $lim = Driver::create(['name' => 'Uncle Lim']);
        $a = TransportAssignment::create(['student_id' => $this->ali->id, 'school_id' => $this->school->id, 'period' => 'pm', 'driver_id' => $lim->id,
            'days' => [1, 3], 'week_start' => '2027-03-08']);
        $this->assertTrue($a->appliesOn(Carbon::parse('2027-03-10')));
        $this->assertFalse($a->appliesOn(Carbon::parse('2027-03-15')));

        $this->post(route('transport.adjust', $a), ['date' => '2027-03-08', 'cancelled' => 1]);
        $this->assertTrue(TransportList::forDate(today())->first()['cancelled']);
        $this->post(route('transport.adjust', $a), ['date' => '2027-03-08', 'clear' => 1]);
        $this->assertFalse(TransportList::forDate(today())->first()['cancelled']);
    }

    public function test_teachers_cannot_see_transport(): void
    {
        $this->actingAs($this->amy)->get(route('transport.daily'))->assertForbidden();
        $this->actingAs($this->amy)->get(route('transport.index'))->assertForbidden();
    }
}
