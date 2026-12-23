<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassAttendance;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use App\Models\SecondaryClass;
use App\Models\SecondaryMakeup;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Attendance rate: a cancelled lesson counts as missed unless it is made up. */
class AttendanceRateTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private User $admin;

    private User $amy;

    private Student $ali;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-31 18:00');
        $this->branch = Branch::orderBy('id')->value('id');
        $this->admin = $this->user('admin', 'Admin');
        $this->amy = $this->user('teacher', 'Amy');
        $s = new Student(['name' => 'Ali', 'is_active' => 1]);
        $s->branch_id = $this->branch;
        $s->save();
        $this->ali = $s;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, string $name): User
    {
        $u = new User(['name' => $name, 'username' => $name.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $u->branch_id = $this->branch;
        $u->save();

        return $u;
    }

    private function mark($class, string $date, string $status): void
    {
        ClassAttendance::create(['attendable_type' => get_class($class), 'attendable_id' => $class->id, 'date' => $date,
            'student_id' => $this->ali->id, 'status' => $status]);
    }

    private function rate(): ?int
    {
        return ClassAttendance::rateOf(ClassAttendance::where('student_id', $this->ali->id)->get());
    }

    public function test_one_to_one_cancelled_counts_unless_made_up(): void
    {
        $c = OneToOneClass::create(['student_id' => $this->ali->id, 'teacher_id' => $this->amy->id, 'subject' => 'BC', 'day' => 5,
            'start_time' => '14:00', 'end_time' => '15:30', 'monthly_fee' => 220, 'commission_percent' => 50, 'start_date' => '2027-03-01', 'is_active' => true]);
        $this->mark($c, '2027-03-05', 'present');
        $this->mark($c, '2027-03-12', 'cancelled');
        $this->mark($c, '2027-03-19', 'cancelled');
        $this->assertSame(33, $this->rate()); // 1 of 3: both cancelled lessons are missed

        $m = MakeupLesson::create(['one_to_one_class_id' => $c->id, 'student_id' => $this->ali->id, 'missed_date' => '2027-03-12',
            'reason' => 'lesson_cancelled', 'plan' => 'makeup', 'makeup_date' => '2027-04-02', 'start_time' => '14:00', 'end_time' => '15:30',
            'teacher_id' => $this->amy->id, 'status' => 'scheduled']);
        $this->assertSame(50, $this->rate()); // make-up still to come: left out, 1 of 2

        $m->update(['attendance' => 'present', 'status' => 'done']);
        $this->assertSame(67, $this->rate()); // made up and attended: 2 of 3

        MakeupLesson::create(['one_to_one_class_id' => $c->id, 'student_id' => $this->ali->id, 'missed_date' => '2027-03-19',
            'reason' => 'lesson_cancelled', 'plan' => 'none', 'status' => 'skipped']);
        $this->assertSame(67, $this->rate()); // "No make-up" stays missed

        $this->actingAs($this->admin)->get('/attendance?month=2027-03')->assertOk()
            ->assertSee('67%')->assertSee('Cancelled, no make-up');
    }

    public function test_secondary_cancelled_counts_unless_made_up(): void
    {
        $this->actingAs($this->admin)->post('/secondary', ['level' => 'form1', 'subject' => 'Maths', 'teacher_id' => $this->amy->id, 'day' => 3,
            'start_time' => '16:00', 'capacity' => 8, 'monthly_fee' => 160, 'commission_percent' => 50, 'start_date' => '2027-01-01'])->assertRedirect();
        $class = SecondaryClass::latest('id')->first();
        $this->mark($class, '2027-03-03', 'present');
        $this->mark($class, '2027-03-10', 'cancelled');
        $this->mark($class, '2027-03-17', 'cancelled');
        $this->mark($class, '2027-03-24', 'cancelled');
        $this->assertSame(25, $this->rate());

        // Whole class made up on another day (its own marks count), and Ali joined another class once.
        SecondaryMakeup::create(['secondary_class_id' => $class->id, 'student_id' => null, 'missed_date' => '2027-03-10', 'reason' => 'lesson_cancelled',
            'plan' => 'makeup', 'makeup_date' => '2027-03-13', 'status' => 'done']);
        SecondaryMakeup::create(['secondary_class_id' => $class->id, 'student_id' => $this->ali->id, 'missed_date' => '2027-03-17', 'reason' => 'lesson_cancelled',
            'plan' => 'join', 'join_class_id' => $class->id, 'makeup_date' => '2027-03-20', 'status' => 'done']);
        $this->assertSame(50, $this->rate()); // 1 of 2: only 24 Mar (no make-up) is missed

        $this->mark($class, '2027-03-13', 'present'); // the make-up day
        $this->assertSame(67, $this->rate());
    }
}
