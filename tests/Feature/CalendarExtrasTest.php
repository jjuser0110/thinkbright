<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\LeaveApplication;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\User;
use App\Support\TeacherBusy;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarExtrasTest extends TestCase
{
    use RefreshDatabase;

    private User $amy;
    private User $bob;
    private User $cat;
    private OneToOneClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-03 09:00');
        $this->actingAs($this->user('Admin', 'admin'));
        $this->amy = $this->user('Amy', 'teacher');
        $this->bob = $this->user('Bob', 'teacher');
        $this->cat = $this->user('Cat', 'teacher');
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1]);
        $siti = Student::create(['name' => 'Siti', 'is_active' => 1]);
        // Amy teaches Ali Mon 15:00; Bob teaches Siti Mon 15:30 (overlaps); Cat is free.
        $this->class = $this->lesson($ali, $this->amy, '15:00', '16:30');
        $this->lesson($siti, $this->bob, '15:30', '17:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $name, string $role): User
    {
        $u = new User(['name' => $name, 'username' => strtolower($name).'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $u->branch_id = Branch::orderBy('id')->value('id');
        $u->save();

        return $u;
    }

    private function lesson(Student $s, User $t, string $start, string $end): OneToOneClass
    {
        return OneToOneClass::create(['student_id' => $s->id, 'teacher_id' => $t->id, 'subject' => 'Maths', 'day' => 1,
            'start_time' => $start, 'end_time' => $end, 'monthly_fee' => 200, 'commission_percent' => 50, 'start_date' => '2027-01-01', 'is_active' => true]);
    }

    public function test_cover_teacher_list_greys_out_busy_teachers_with_the_reason(): void
    {
        $busy = TeacherBusy::at('2027-03-08', '15:00', '16:30', null, $this->class->id);
        $this->assertSame([$this->bob->id], array_keys($busy));
        $this->assertStringContainsString('Siti', $busy[$this->bob->id]);

        LeaveApplication::create(['user_id' => $this->cat->id, 'type' => 'annual', 'start_date' => '2027-03-08', 'end_date' => '2027-03-08', 'days' => 1, 'reason' => 'x', 'status' => 'approved']);
        $this->assertSame('On leave', TeacherBusy::at('2027-03-08', '15:00', '16:30')[$this->cat->id]);

        $m = MakeupLesson::create(['one_to_one_class_id' => $this->class->id, 'student_id' => $this->class->student_id, 'missed_date' => '2027-03-08',
            'reason' => 'teacher_leave', 'status' => 'waiting']);
        $this->get(route('makeup.edit', $m))->assertOk()->assertSee('data-busy=', false)->assertSee('Busy ones are greyed out');
    }

    public function test_leave_list_shows_the_lessons_it_affects(): void
    {
        LeaveApplication::create(['user_id' => $this->amy->id, 'type' => 'annual', 'start_date' => '2027-03-08', 'end_date' => '2027-03-09', 'days' => 2, 'reason' => 'x', 'status' => 'pending']);
        $this->get(route('leave.index', ['status' => 'pending']))->assertOk()->assertSee('1 1-to-1 lesson affected')->assertSee('Mon 08 Mar')->assertSee('Once approved, these go to the make-up list.');
    }

    public function test_teacher_list_opens_each_teachers_week(): void
    {
        $this->get(route('user.index'))->assertOk()->assertSee('data-teacher-week="'.$this->amy->id.'"', false)->assertSee('id="pickCalendar"', false);
    }
}
