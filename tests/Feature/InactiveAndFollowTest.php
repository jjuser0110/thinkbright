<?php

namespace Tests\Feature;

use App\Http\Controllers\SecondaryClassController;
use App\Models\Branch;
use App\Models\ClassAttendance;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use App\Models\SecondaryClass;
use App\Models\SecondaryEnrolment;
use App\Models\SecondaryMakeup;
use App\Models\Student;
use App\Models\User;
use App\Support\StudentStatus;
use App\Support\TeacherStatus;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Inactive students and teachers, join make-ups following a class's new time, and dashboard counts. */
class InactiveAndFollowTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private User $admin;

    private User $amy;

    private User $ben;

    private SecondaryClass $class;

    private Student $ali;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-03 09:00'); // a Wednesday
        $this->branch = Branch::orderBy('id')->value('id');
        $this->admin = $this->user('admin', 'Admin');
        $this->amy = $this->user('teacher', 'Amy');
        $this->ben = $this->user('teacher', 'Ben');
        $this->class = $this->makeClass(['day' => 3, 'start_time' => '16:00']); // Maths Form 1, Wed 16:00 – 18:00, Amy
        $this->ali = $this->student('Ali');
        $this->ali->forceFill(['parent_name' => 'Mdm Tan', 'parent_contact' => '012-345 6789'])->save();
        $this->post("/secondary/{$this->class->id}/students", ['student_id' => $this->ali->id, 'start_date' => '2027-03-01'])->assertSessionHasNoErrors();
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

    private function student(string $name): Student
    {
        $s = new Student(['name' => $name, 'is_active' => 1]);
        $s->branch_id = $this->branch;
        $s->save();

        return $s;
    }

    private function makeClass(array $more): SecondaryClass
    {
        $this->actingAs($this->admin)->post('/secondary', $more + ['level' => 'form1', 'subject' => 'Maths', 'teacher_id' => $this->amy->id,
            'capacity' => 8, 'monthly_fee' => 160, 'commission_percent' => 50, 'start_date' => '2027-01-01'])->assertRedirect();

        return SecondaryClass::latest('id')->first();
    }

    private function oneToOne(Student $s, User $t, int $day = 4): OneToOneClass
    {
        return OneToOneClass::create(['student_id' => $s->id, 'teacher_id' => $t->id, 'subject' => 'BM', 'day' => $day, 'start_time' => '14:00', 'end_time' => '15:00',
            'monthly_fee' => 200, 'commission_percent' => 50, 'start_date' => '2027-01-01', 'is_active' => true]);
    }

    public function test_inactive_student_classes_stop_and_are_listed_again_when_active(): void
    {
        $c = $this->oneToOne($this->ali, $this->amy);
        $future = OneToOneClass::create($c->only(['student_id', 'teacher_id', 'day', 'start_time', 'end_time', 'monthly_fee', 'commission_percent']) + ['subject' => 'Science', 'start_date' => '2027-04-01', 'is_active' => true]);

        $this->actingAs($this->admin);
        $this->ali->update(['is_active' => false]);
        $lines = StudentStatus::stopClasses($this->ali);
        $this->assertCount(3, $lines);
        $this->assertSame('2027-03-03', $c->fresh()->end_date->toDateString());
        $this->assertFalse((bool) $future->fresh()->is_active);
        $this->assertSame('2027-03-03', SecondaryEnrolment::where('student_id', $this->ali->id)->value('end_date')->toDateString());
        // Kept (history), and gone from next week's class.
        $this->assertSame(2, OneToOneClass::where('student_id', $this->ali->id)->count());
        $this->assertFalse($this->class->studentsOn(Carbon::parse('2027-03-10'))->contains('id', $this->ali->id));
        $this->assertSame(0, $this->class->taken(Carbon::parse('2027-03-10')));

        // Made Active again: told what was stopped, nothing added back.
        $this->ali->update(['is_active' => true]);
        $this->assertCount(3, StudentStatus::stoppedSinceInactive($this->ali));
        $this->assertSame('2027-03-03', $c->fresh()->end_date->toDateString());
    }

    public function test_inactive_teacher_classes_need_a_new_teacher_on_the_dashboard(): void
    {
        $this->oneToOne($this->ali, $this->amy);
        $this->assertCount(2, TeacherStatus::classesToHandOver($this->amy)); // 1-to-1 + secondary
        $this->assertCount(0, TeacherStatus::classesToHandOver());
        $this->amy->forceFill(['is_active' => false])->save();
        $this->assertCount(2, TeacherStatus::classesToHandOver());
        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
            ->assertSee(__(':n class(es) need a new teacher (teacher is inactive)', ['n' => 2]));
    }

    public function test_join_make_up_follows_the_class_time_or_goes_back_to_arrange(): void
    {
        $other = $this->makeClass(['day' => 5, 'start_time' => '10:00']); // Friday
        $bob = $this->student('Bob');
        $m = SecondaryMakeup::create(['branch_id' => $this->branch, 'secondary_class_id' => $this->class->id, 'student_id' => $bob->id, 'missed_date' => '2027-03-03',
            'reason' => 'student_absent', 'plan' => 'join', 'join_class_id' => $other->id, 'makeup_date' => '2027-03-05', 'start_time' => '10:00', 'end_time' => '12:00',
            'teacher_id' => $this->amy->id, 'status' => 'scheduled']);

        $other->forceFill(['start_time' => '11:00', 'end_time' => '13:00', 'teacher_id' => $this->ben->id])->save();
        $this->assertSame(0, SecondaryClassController::followGuests($other));
        $m->refresh();
        $this->assertSame(['11:00', $this->ben->id, 'scheduled'], [substr($m->start_time, 0, 5), (int) $m->teacher_id, $m->status]);

        $other->forceFill(['day' => 4])->save(); // no longer on Friday
        $this->assertSame(1, SecondaryClassController::followGuests($other));
        $m->refresh();
        $this->assertSame(['waiting', null, null], [$m->status, $m->plan, $m->makeup_date]);
    }

    public function test_teacher_sees_secondary_students_on_leave_in_upcoming_lessons(): void
    {
        ClassAttendance::create(['attendable_type' => SecondaryClass::class, 'attendable_id' => $this->class->id, 'date' => '2027-03-10', 'student_id' => $this->ali->id, 'status' => 'leave']);
        $s = OneToOneClass::upcomingSessions(collect([$this->class]), 8)->first(fn ($s) => $s['date']->toDateString() === '2027-03-10');
        $this->assertSame([$this->ali->displayName()], $s['leave_names']->all());
    }

    public function test_not_marked_counts_one_to_one_make_up_days(): void
    {
        $c = $this->oneToOne($this->ali, $this->amy, 6);
        MakeupLesson::create(['branch_id' => $this->branch, 'one_to_one_class_id' => $c->id, 'student_id' => $this->ali->id, 'missed_date' => '2027-02-27', 'reason' => 'student_absent',
            'plan' => 'makeup', 'makeup_date' => '2027-03-01', 'start_time' => '10:00', 'end_time' => '11:00', 'teacher_id' => $this->amy->id, 'status' => 'scheduled']);
        ClassAttendance::create(['attendable_type' => OneToOneClass::class, 'attendable_id' => $c->id, 'date' => '2027-02-27', 'student_id' => $this->ali->id, 'status' => 'absent']);
        // Wed 24 Feb secondary lesson not marked + the make-up on 1 Mar.
        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
            ->assertSee(__(':n lesson(s) not marked by teachers (last 7 days)', ['n' => 2]));
    }
}
