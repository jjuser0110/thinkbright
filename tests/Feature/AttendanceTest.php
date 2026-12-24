<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassAttendance;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private Branch $kepong;
    private Branch $puchong;
    private User $teacher;
    private OneToOneClass $class;
    private Student $ali;
    private Student $bala;
    private string $lastMonday;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kepong = Branch::orderBy('id')->first();
        $this->puchong = Branch::create(['name' => 'Puchong', 'is_active' => true]);
        $this->teacher = $this->user('teacher', $this->kepong);
        $this->ali = $this->student('Ali', $this->kepong);
        $this->bala = $this->student('Bala', $this->kepong);

        // Ali's 1-to-1 Maths class, every Monday.
        $this->class = OneToOneClass::create(['student_id' => $this->ali->id, 'teacher_id' => $this->teacher->id, 'subject' => 'Maths', 'day' => 1,
            'start_time' => '15:00', 'end_time' => '16:00', 'monthly_fee' => 100, 'commission_percent' => 30,
            'start_date' => now()->subMonths(2)->toDateString(), 'is_active' => true]);
        $this->lastMonday = now()->subDay()->startOfWeek()->toDateString();   // 1 to 7 days ago: a teacher may still mark it
    }

    private function user(string $role, ?Branch $branch): User
    {
        $user = new User(['name' => ucfirst($role).' '.uniqid(), 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $user->branch_id = $branch?->id;
        $user->save();

        return $user;
    }

    private function student(string $name, Branch $branch): Student
    {
        $student = new Student(['name' => $name, 'is_active' => 1]);
        $student->branch_id = $branch->id;
        $student->save();

        return $student;
    }

    private function url(?string $date = null, string $route = 'attendance.take'): string
    {
        return route($route, ['one-to-one', $this->class->id, $date ?? $this->lastMonday]);
    }

    public function test_teacher_takes_attendance_for_own_class(): void
    {
        $this->actingAs($this->teacher)->get($this->url())->assertOk()->assertSee('Ali')->assertDontSee('Bala');

        $this->actingAs($this->teacher)->post($this->url(null, 'attendance.save'), [
            'status' => [$this->ali->id => 'absent'],
            'note' => [$this->ali->id => 'Sick'],
        ])->assertRedirect(route('attendance.index'));

        $row = ClassAttendance::where('student_id', $this->ali->id)->first();
        $this->assertSame('absent', $row->status);
        $this->assertSame('Sick', $row->note);
        $this->assertSame($this->kepong->id, $row->branch_id);
        $this->assertSame($this->teacher->id, $row->marked_by);

        // Saving again changes the row instead of adding one; an empty status removes it.
        $this->actingAs($this->teacher)->post($this->url(null, 'attendance.save'), ['status' => [$this->ali->id => 'cancelled']]);
        $this->assertSame(1, ClassAttendance::count());
        $this->assertSame('cancelled', ClassAttendance::value('status'));
        // Late is no longer a choice.
        $this->actingAs($this->teacher)->post($this->url(null, 'attendance.save'), ['status' => [$this->ali->id => 'late']])->assertSessionHasErrors('status.'.$this->ali->id);
        $this->actingAs($this->teacher)->post($this->url(null, 'attendance.save'), ['status' => [$this->ali->id => '']]);
        $this->assertSame(0, ClassAttendance::count());
    }

    public function test_only_the_class_teacher_or_an_admin_may_mark(): void
    {
        $this->actingAs($this->user('teacher', $this->kepong))->get($this->url())->assertForbidden();
        $this->actingAs($this->user('admin', $this->kepong))->get($this->url())->assertOk();
        $this->actingAs($this->user('admin', $this->puchong))->get($this->url())->assertNotFound();
        // The attendance list: a teacher sees only their own classes, with no teacher filter.
        $this->actingAs($this->user('teacher', $this->kepong))->get(route('attendance.index'))->assertOk()->assertDontSee('Maths')->assertDontSee('id="teacher_id"', false);
        $this->actingAs($this->teacher)->get(route('attendance.index'))->assertOk()->assertSee('Maths');
    }

    public function test_only_real_past_sessions_and_class_students(): void
    {
        $tuesday = now()->startOfWeek()->subWeek()->addDay()->toDateString();
        $this->actingAs($this->teacher)->get($this->url($tuesday))->assertNotFound(); // the class meets on Mondays
        $this->actingAs($this->teacher)->get($this->url(now()->startOfWeek()->addWeek()->toDateString()))->assertStatus(422);

        $outsider = $this->student('Chong', $this->kepong);
        $this->actingAs($this->teacher)->post($this->url(null, 'attendance.save'), ['status' => [$outsider->id => 'present']]);
        $this->assertSame(0, ClassAttendance::count());
    }

    public function test_one_to_one_attendance_and_admin_rates(): void
    {
        $o2o = OneToOneClass::create(['student_id' => $this->bala->id, 'teacher_id' => $this->teacher->id, 'subject' => 'English', 'day' => 1,
            'start_time' => '17:00', 'end_time' => '18:00', 'monthly_fee' => 150, 'commission_percent' => 40,
            'start_date' => now()->subMonths(2)->toDateString(), 'is_active' => true]);

        $this->actingAs($this->teacher)->post(route('attendance.save', ['one-to-one', $o2o->id, $this->lastMonday]), ['status' => [$this->bala->id => 'present']]);
        $this->actingAs($this->teacher)->post($this->url(null, 'attendance.save'), ['status' => [$this->ali->id => 'absent']]);

        $month = substr($this->lastMonday, 0, 7);
        $this->actingAs($this->user('admin', $this->kepong))->get(route('attendance.index', ['month' => $month]))
            ->assertOk()->assertSee('0%')->assertSee('100%')->assertSeeInOrder(['Bala', 'English'])
            ->assertSee('col-xl-8', false)->assertSee('col-xl-4', false);   // lessons left, rate right
    }

    public function test_student_page_shows_classes_attendance_and_bills(): void
    {
        ClassAttendance::create(['attendable_type' => OneToOneClass::class, 'attendable_id' => $this->class->id, 'date' => $this->lastMonday,
            'student_id' => $this->ali->id, 'status' => 'absent', 'note' => 'Fever']);
        $month = new \App\Models\AccountMonth(['month' => '11', 'year' => '2026', 'is_active' => 1]);
        $month->branch_id = $this->kepong->id;
        $month->save();
        \App\Models\Account::create(['student_id' => $this->ali->id, 'account_month_id' => $month->id, 'total' => 210]);

        $admin = $this->user('admin', $this->kepong);
        $this->actingAs($admin)->get(route('student.show', $this->ali))->assertOk()
            ->assertSee('Maths')->assertSee('Fever')->assertSee('0%')->assertSee('210.00')->assertSee('Not paid');
        $this->actingAs($this->user('admin', $this->puchong))->get(route('student.show', $this->ali))->assertNotFound();
        $this->actingAs($this->teacher)->get(route('student.show', $this->ali))->assertForbidden();
    }

    public function test_teacher_sees_classes_to_mark(): void
    {
        $this->actingAs($this->teacher)->get(route('dashboard'))->assertOk()->assertSee('name="status['.$this->ali->id.']" value="present"', false)
            ->assertSee('Attended')->assertSee('On leave')->assertSee('Cancelled')->assertDontSee('>Late<', false);
    }

    public function test_admin_marks_from_the_list_with_one_tap_and_comes_back(): void
    {
        $admin = $this->user('admin', $this->kepong);
        $list = route('attendance.index', ['month' => \Carbon\Carbon::parse($this->lastMonday)->format('Y-m')]);
        $this->actingAs($admin)->get($list)->assertOk()
            ->assertSee('name="status['.$this->ali->id.']" value="leave"', false)->assertDontSee('Not marked</a>', false);

        $anchor = '#att-'.$this->class->id.'-'.$this->lastMonday;
        $this->actingAs($admin)->post($this->url(null, 'attendance.save'), ['status' => [$this->ali->id => 'leave'], 'back' => $list.$anchor])
            ->assertRedirect($list.$anchor);
        $this->assertSame('leave', ClassAttendance::value('status'));
        // Another tap keeps the note.
        ClassAttendance::query()->update(['note' => 'Fever']);
        $this->post($this->url(null, 'attendance.save'), ['status' => [$this->ali->id => 'absent'], 'back' => $list]);
        $this->assertSame('Fever', ClassAttendance::value('note'));
        $this->post($this->url(null, 'attendance.save'), ['status' => [$this->ali->id => 'leave'], 'note' => [$this->ali->id => ''], 'back' => $list]);
        $this->assertNull(ClassAttendance::value('note'));
        // Marked: off the to-do list the page opens on, still counted on top and listed under All classes.
        $this->actingAs($admin)->get($list)->assertDontSee('aria-pressed="true"', false)->assertDontSee(substr($anchor, 1).'"', false)
            ->assertViewHas('all', fn ($all) => $all->contains(fn ($r) => $r['marked']->isNotEmpty()));
        // The chosen status is filled in; others stay outlined.
        $this->actingAs($admin)->get($list.'&show=all')->assertSee('aria-pressed="true"', false)->assertSee('bg-gradient-secondary', false);
    }

    public function test_attended_only_once_the_lesson_starts_and_teachers_only_the_last_seven_days(): void
    {
        $this->travelTo(\Carbon\Carbon::parse($this->lastMonday)->setTime(9, 0));
        $class = OneToOneClass::create(['student_id' => $this->ali->id, 'teacher_id' => $this->teacher->id, 'subject' => 'BM', 'day' => 1,
            'start_time' => '17:00', 'end_time' => '18:00', 'monthly_fee' => 100, 'commission_percent' => 30, 'start_date' => now()->subMonths(3)->toDateString(), 'is_active' => true]);
        $url = route('attendance.save', ['one-to-one', $class->id, $this->lastMonday]);
        $mark = fn ($status) => $this->post($url, ['status' => [$this->ali->id => $status]]);
        $saved = fn () => ClassAttendance::where('attendable_id', $class->id)->where('attendable_type', OneToOneClass::class)->value('status');

        // 9:00, the lesson is at 17:00: not Attended or Absent, for the admin too; On leave and Cancelled are fine.
        $admin = $this->user('admin', $this->kepong);
        $this->actingAs($admin)->get(route('attendance.index'))->assertSee('title="Attended / Absent from 17:00"', false)
            ->assertDontSee('fa-clock me-1', false);   // only when the mouse is on the buttons
        $mark('present')->assertSessionHas('error');
        $this->actingAs($this->teacher);
        $mark('absent')->assertSessionHas('error');
        $this->assertNull($saved());
        $mark('leave')->assertSessionHas('success');
        $this->travelTo(now()->setTime(17, 0));
        $mark('present')->assertSessionHas('success');
        $this->assertSame('present', $saved());

        // Seven days later the teacher can still change it; the day after only the admin can.
        $this->travel(7)->days();
        $mark('absent')->assertSessionHas('success');
        $this->travel(1)->days();
        $mark('present')->assertSessionHas('error');
        $this->assertSame('absent', $saved());
        $this->get(route('attendance.take', ['one-to-one', $class->id, $this->lastMonday]))->assertOk()
            ->assertSee('Only the admin can change this')->assertDontSee('Save attendance');
        $this->actingAs($admin);
        $mark('present')->assertSessionHas('success');
        $this->assertSame('present', $saved());
    }
}
