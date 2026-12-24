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

    public function test_one_pickup_a_day_many_students_per_driver_and_today_only_changes(): void
    {
        $this->post(route('transport.driver.store'), ['name' => 'Uncle Lim', 'phone' => '0123'])->assertRedirect();
        $lim = Driver::firstOrFail();
        $bala = Student::create(['name' => 'Bala', 'is_active' => 1, 'transport' => 1, 'school_id' => $this->school->id]);
        $chong = Student::create(['name' => 'Chong', 'is_active' => 1, 'transport' => 1, 'school_id' => $this->school->id]);

        // Uncle Lim takes three students from SK Taman at the school time (12:30) on weekdays, saved in one go.
        $this->get(route('transport.create'))->assertOk()->assertSee('name="student_ids[]"', false)->assertDontSee('Morning / afternoon');
        $this->post(route('transport.store'), ['student_ids' => [$this->ali->id, $bala->id, $chong->id], 'person' => 'd'.$lim->id, 'days' => [1, 2, 3, 4, 5]])
            ->assertRedirect(route('transport.index'));
        $this->assertSame(3, TransportAssignment::where('driver_id', $lim->id)->count());
        $ali = TransportAssignment::where('student_id', $this->ali->id)->firstOrFail();
        $this->assertSame($this->school->id, $ali->school_id);   // the student's school by default

        // A second every-week pickup for Ali on Monday is refused: once a day only.
        $this->post(route('transport.store'), ['student_ids' => [$this->ali->id], 'person' => 't'.$this->amy->id, 'days' => [1]])
            ->assertSessionHasErrors('student_ids');
        $this->assertSame(3, TransportAssignment::count());
        $this->get(route('transport.edit', $ali))->assertOk()->assertSee('Uncle Lim');
        $this->asSuperadmin(fn () => $this->get(route('school.edit', $this->school))->assertOk()->assertSee('Pickup time')->assertDontSee('Morning pickup time'));

        $rows = TransportList::forDate(today());
        $this->assertSame(['12:30'], $rows->pluck('time')->unique()->values()->all());
        $this->assertSame('Jalan Taman, Kuching', $rows[0]['area']);
        $trips = TransportList::trips($rows);
        $this->assertSame(['Uncle Lim'], $trips->keys()->all());
        $this->assertSame(3, $trips['Uncle Lim']->first()->count());   // one trip, three students

        $this->get(route('transport.daily'))->assertOk()->assertSee('Uncle Lim')->assertSee('SK Taman')->assertSee('12:30')
            ->assertSee('3 student(s)')->assertSee('Change whole trip');
        $this->get(route('dashboard'))->assertOk()->assertSeeInOrder(['tb-counts', '>Transport</span>', 'tb-stat-value">3<'], false);

        // School sports day: the whole trip moves to 14:00 today only.
        $ids = TransportAssignment::pluck('id')->all();
        $this->post(route('transport.adjust_trip'), ['date' => '2027-03-08', 'assignments' => $ids, 'pickup_time' => '14:00', 'note' => 'Sports day'])->assertRedirect();
        $this->assertSame(['14:00'], TransportList::forDate(today())->pluck('time')->unique()->values()->all());
        $this->assertSame('12:30', TransportList::forDate(Carbon::parse('2027-03-09'))->first()['time']);
        $this->get(route('transport.daily'))->assertSee('Today only')->assertSee('usually 12:30')->assertSee('Sports day')->assertSee('Undo');

        // Ali goes with Amy today; then undo.
        $this->post(route('transport.adjust', $ali), ['date' => '2027-03-08', 'person' => 't'.$this->amy->id])->assertRedirect();
        $this->assertSame('Amy', TransportList::forDate(today())->firstWhere('student', 'Ali')['person']);
        $this->post(route('transport.adjust', $ali), ['date' => '2027-03-08', 'clear' => 1]);
        $this->assertSame(['12:30', 'Uncle Lim'], [TransportList::forDate(today())->firstWhere('student', 'Ali')['time'], TransportList::forDate(today())->firstWhere('student', 'Ali')['person']]);

        // Student on leave: listed but not counted as a pickup.
        StudentLeave::create(['student_id' => $this->ali->id, 'start_date' => '2027-03-08', 'end_date' => '2027-03-08', 'reason' => 'Sick']);
        $this->assertSame(2, TransportList::active(today())->count());
    }

    public function test_old_morning_rows_do_not_double_the_pickup(): void
    {
        $lim = Driver::create(['name' => 'Uncle Lim']);
        foreach (['am', 'pm'] as $period) {
            TransportAssignment::create(['student_id' => $this->ali->id, 'school_id' => $this->school->id, 'period' => $period, 'driver_id' => $lim->id, 'days' => [1]]);
        }
        $rows = TransportList::forDate(today());
        $this->assertSame(1, $rows->count());
        $this->assertSame('12:30', $rows[0]['time']);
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

    public function test_create_page_tags_students_with_their_school_for_the_filter(): void
    {
        $this->get(route('transport.create'))->assertOk()
            ->assertSee('data-school-filter', false)
            ->assertSee('data-school="'.$this->school->id.'"', false)
            ->assertSee('Tick all shown');
    }

    public function test_teachers_cannot_see_transport(): void
    {
        $this->actingAs($this->amy)->get(route('transport.daily'))->assertForbidden();
        $this->actingAs($this->amy)->get(route('transport.index'))->assertForbidden();
    }

    public function test_editing_a_trip_changes_all_its_students(): void
    {
        $lim = Driver::create(['name' => 'Uncle Lim', 'is_active' => true]);
        $tan = Driver::create(['name' => 'Uncle Tan', 'is_active' => true]);
        [$bala, $chong, $devi] = collect(['Bala', 'Chong', 'Devi'])->map(fn ($n) => Student::create(['name' => $n, 'is_active' => 1, 'transport' => 1]))->all();
        $trip = ['person' => 'd'.$lim->id, 'days' => [1, 2, 3]];
        $this->post(route('transport.store'), $trip + ['student_ids' => [$bala->id, $chong->id]])->assertSessionHasNoErrors();
        $this->post(route('transport.store'), ['days' => [1], 'student_ids' => [$devi->id]] + $trip)->assertSessionHasNoErrors(); // other days: another trip
        $row = TransportAssignment::where('student_id', $bala->id)->sole();
        $members = $row->sameTrip()->pluck('id')->all();
        $this->assertCount(2, $members);
        $this->get(route('transport.edit', $row))->assertOk()->assertSee('name="student_ids[]"', false)->assertSee('name="members[]" value="'.$members[1].'"', false);

        // Bala stays, Chong is taken off, Ali is added, all with the new driver.
        $this->put(route('transport.update', $row), ['person' => 'd'.$tan->id, 'days' => [1, 2, 3], 'student_ids' => [$bala->id, $this->ali->id], 'members' => $members])
            ->assertSessionHasNoErrors()->assertSessionHas('warning', 'Taken off this pickup: Chong.');
        $this->assertEqualsCanonicalizing([$bala->id, $this->ali->id], TransportAssignment::where('driver_id', $tan->id)->pluck('student_id')->all());
        $this->assertSame([$devi->id], TransportAssignment::where('driver_id', $lim->id)->pluck('student_id')->all());
        $this->assertSame($row->id, TransportAssignment::where('student_id', $bala->id)->value('id'));

        // A student who has left has no tick-box: saving the form leaves that row alone.
        $bala->update(['is_active' => 0]);
        $ali = TransportAssignment::where('student_id', $this->ali->id)->sole();
        $this->get(route('transport.edit', $row))->assertOk()->assertDontSee('name="members[]" value="'.$row->id.'"', false);
        $this->assertNotNull($row->fresh());
        $this->put(route('transport.update', $row), ['person' => 'd'.$tan->id, 'days' => [1, 2, 3], 'student_ids' => [$this->ali->id], 'members' => [$ali->id]])->assertSessionHasNoErrors();
        $this->assertNotNull($row->fresh());
        $bala->update(['is_active' => 1]);

        // Devi has a pickup on Monday already: nothing is saved.
        $this->put(route('transport.update', $row), ['person' => 'd'.$tan->id, 'days' => [1], 'student_ids' => [$bala->id, $devi->id], 'members' => $members])->assertSessionHasErrors('student_ids');
        $this->assertSame(3, TransportAssignment::count());
    }
}
