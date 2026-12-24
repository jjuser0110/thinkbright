<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassAttendance;
use App\Models\LeaveApplication;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MakeupLessonTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $admin;
    private User $teacher;
    private User $cover;
    private OneToOneClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(23, 0));   // Ali's lesson below has just started
        $this->branch = Branch::orderBy('id')->first();
        $this->admin = $this->user('admin');
        $this->teacher = $this->user('teacher');
        $this->cover = $this->user('teacher');

        $student = new Student(['name' => 'Ali', 'is_active' => 1]);
        $student->branch_id = $this->branch->id;
        $student->save();

        // Ali's Maths lesson, on today's weekday.
        $this->class = OneToOneClass::create(['student_id' => $student->id, 'teacher_id' => $this->teacher->id, 'subject' => 'Maths',
            'day' => now()->dayOfWeekIso, 'start_time' => '23:00', 'end_time' => '23:30', 'monthly_fee' => 100, 'commission_percent' => 30,
            'start_date' => now()->subMonths(2)->toDateString(), 'is_active' => true]);
    }

    private function user(string $role): User
    {
        $user = new User(['name' => ucfirst($role).' '.uniqid(), 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $user->branch_id = $this->branch->id;
        $user->save();

        return $user;
    }

    private function leave(string $status = 'approved'): LeaveApplication
    {
        return LeaveApplication::create(['user_id' => $this->teacher->id, 'type' => 'annual', 'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(), 'days' => 1, 'status' => $status]);
    }

    public function test_dashboard_lists_lessons_of_teacher_on_leave_today(): void
    {
        $this->leave();

        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
            ->assertSee($this->teacher->name)->assertSeeInOrder(['23:00', '1-to-1', 'Ali'])
            ->assertSee(route('makeup.edit', MakeupLesson::first()))
            ->assertSee('1 lesson(s) waiting for make-up');
    }

    public function test_pending_leave_shows_lessons_affected_and_can_be_approved_from_dashboard(): void
    {
        $leave = $this->leave('pending');

        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
            ->assertSee('1 1-to-1 lesson(s) affected')->assertSee(route('leave.approve', $leave));

        $this->actingAs($this->admin)->from(route('dashboard'))->post(route('leave.approve', $leave))->assertRedirect(route('dashboard'));
        $this->assertSame('approved', $leave->fresh()->status);
    }

    public function test_teacher_leave_lists_missed_lesson_and_cancelling_removes_it(): void
    {
        $leave = $this->leave();

        $this->actingAs($this->admin)->get(route('makeup.index'))->assertOk()->assertSee('Ali')->assertSee('Teacher leave');
        $this->assertSame(1, MakeupLesson::count());
        $this->assertSame($this->branch->id, MakeupLesson::first()->branch_id);

        // Opening the page again does not add it twice.
        $this->actingAs($this->admin)->get(route('makeup.index'));
        $this->assertSame(1, MakeupLesson::count());

        $leave->update(['status' => 'cancelled']);
        $this->actingAs($this->admin)->get(route('makeup.index'));
        $this->assertSame(0, MakeupLesson::count());
    }

    public function test_absent_student_is_listed(): void
    {
        $lastWeek = now()->subWeek()->toDateString();
        ClassAttendance::create(['attendable_type' => OneToOneClass::class, 'attendable_id' => $this->class->id,
            'date' => $lastWeek, 'student_id' => $this->class->student_id, 'status' => 'absent']);

        $this->actingAs($this->admin)->get(route('makeup.index'))->assertSee('badge bg-gradient-secondary">Absent', false);
        $this->assertSame($lastWeek, MakeupLesson::first()->missed_date->toDateString());
    }

    public function test_cancelled_lesson_is_listed_and_goes_away_when_marked_attended(): void
    {
        $mark = ClassAttendance::create(['attendable_type' => OneToOneClass::class, 'attendable_id' => $this->class->id,
            'date' => now()->subWeek()->toDateString(), 'student_id' => $this->class->student_id, 'status' => 'cancelled']);

        $this->actingAs($this->admin)->get(route('makeup.index'))->assertOk()->assertSee('badge bg-gradient-dark">Cancelled', false);
        $this->assertSame('lesson_cancelled', MakeupLesson::first()->reason);
        $this->actingAs($this->admin)->get(route('makeup.index'));
        $this->assertSame(1, MakeupLesson::count());

        $mark->update(['status' => 'present']);
        $this->actingAs($this->admin)->get(route('makeup.index'));
        $this->assertSame(0, MakeupLesson::count());
    }

    public function test_admin_arranges_cover_teacher_and_teacher_sees_it(): void
    {
        $this->leave();
        $this->actingAs($this->admin)->get(route('makeup.index'));
        $lesson = MakeupLesson::first();

        $this->actingAs($this->admin)->put(route('makeup.update', $lesson), ['plan' => 'cover', 'teacher_id' => $this->cover->id])
            ->assertRedirect(route('makeup.index', ['status' => 'scheduled']));

        $lesson->refresh();
        $this->assertSame('scheduled', $lesson->status);
        $this->assertSame(now()->toDateString(), $lesson->makeup_date->toDateString());
        $this->assertSame('23:00 – 23:30', $lesson->timeRange());

        $this->actingAs($this->cover)->get(route('dashboard'))->assertOk()->assertSee('Make-up / cover lessons')->assertSee('Ali (Maths)', false);

        // Cancelling the leave later keeps a lesson that is already arranged.
        LeaveApplication::query()->update(['status' => 'cancelled']);
        $this->actingAs($this->admin)->get(route('makeup.index'));
        $this->assertSame(1, MakeupLesson::count());

        $this->actingAs($this->admin)->post(route('makeup.done', $lesson))->assertRedirect();
        $this->assertSame('done', $lesson->fresh()->status);
    }

    public function test_make_up_on_another_day_needs_date_and_time(): void
    {
        $this->leave();
        $this->actingAs($this->admin)->get(route('makeup.index'));
        $lesson = MakeupLesson::first();

        $this->actingAs($this->admin)->put(route('makeup.update', $lesson), ['plan' => 'makeup', 'teacher_id' => $this->teacher->id])
            ->assertSessionHasErrors(['makeup_date', 'start_time', 'end_time']);

        $this->actingAs($this->admin)->put(route('makeup.update', $lesson), ['plan' => 'makeup', 'teacher_id' => $this->teacher->id,
            'makeup_date' => now()->addDays(2)->toDateString(), 'start_time' => '10:00', 'end_time' => '11:00'])->assertRedirect();
        $this->assertSame('scheduled', $lesson->fresh()->status);

        $this->actingAs($this->admin)->put(route('makeup.update', $lesson), ['plan' => 'none']);
        $this->assertSame('skipped', $lesson->fresh()->status);
        $this->assertNull($lesson->fresh()->teacher_id);
    }

    public function test_cover_teacher_marks_present_or_absent(): void
    {
        $this->leave();
        $this->actingAs($this->admin)->get(route('makeup.index'));
        $lesson = MakeupLesson::first();
        $this->actingAs($this->admin)->put(route('makeup.update', $lesson), ['plan' => 'cover', 'teacher_id' => $this->cover->id]);

        // Shown with Present / Absent on the cover teacher's dashboard and My Classes.
        $this->actingAs($this->cover)->get(route('dashboard'))->assertSee(route('makeup.attend', $lesson->id));
        $this->actingAs($this->cover)->get(route('dashboard'))->assertSee(route('makeup.attend', $lesson->id));

        // Another teacher cannot mark it.
        $this->actingAs($this->teacher)->post(route('makeup.attend', $lesson->id), ['attendance' => 'present'])->assertForbidden();

        // Absent: back to Waiting for the admin.
        $this->actingAs($this->cover)->post(route('makeup.attend', $lesson->id), ['attendance' => 'absent'])->assertRedirect();
        $lesson->refresh();
        $this->assertSame('waiting', $lesson->status);
        $this->assertSame('absent', $lesson->attendance);
        $this->assertStringContainsString('Absent at make-up', $lesson->note);

        // Arranged again, then Present: Done.
        $this->actingAs($this->admin)->put(route('makeup.update', $lesson), ['plan' => 'cover', 'teacher_id' => $this->cover->id]);
        $this->actingAs($this->cover)->post(route('makeup.attend', $lesson->id), ['attendance' => 'present']);
        $lesson->refresh();
        $this->assertSame('done', $lesson->status);
        $this->assertSame('present', $lesson->attendance);
    }

    public function test_makeup_and_cover_lessons_are_marked_on_the_attendance_page(): void
    {
        $this->leave();
        $this->actingAs($this->admin)->get(route('makeup.index'));
        $lesson = MakeupLesson::orderBy('missed_date')->first();
        $this->travelTo($lesson->missed_date->copy()->setTime(23, 30));
        $page = route('attendance.index', ['month' => $lesson->missed_date->format('Y-m'), 'show' => 'all']);
        $own = route('attendance.save', ['one-to-one', $lesson->one_to_one_class_id, $lesson->missed_date->toDateString()]);
        $mark = route('makeup.attend', $lesson->id);
        $this->get($page)->assertSee($own)->assertDontSee($mark);

        // Covered: one row, the cover teacher's.
        $this->put(route('makeup.update', $lesson), ['plan' => 'cover', 'teacher_id' => $this->cover->id])->assertSessionHasNoErrors();
        $this->get($page)->assertSee($mark)->assertDontSee($own);
        $this->actingAs($this->cover)->get($page)->assertSee($mark);
        $this->actingAs($this->teacher)->get($page)->assertDontSee($mark)->assertDontSee($own);

        // A wrong Absent can be changed to Attended, and back.
        $this->actingAs($this->cover)->post($mark, ['attendance' => 'absent']);
        $this->get($page)->assertSee($mark);
        $this->post($mark, ['attendance' => 'present']);
        $this->assertSame(['cover', 'done', 'present'], array_values($lesson->fresh()->only(['plan', 'status', 'attendance'])));
        $lines = fn () => \App\Support\Commission::completedLessons($lesson->missed_date->year, $lesson->missed_date->month)->where('teacher_id', $this->cover->id);
        $this->assertCount(1, $lines());
        $this->travel(1)->days();   // marked: the dashboard does not ask for it
        $before = $this->actingAs($this->admin)->get(route('dashboard'))->viewData('notMarked');
        $lesson->refresh()->update(['attendance' => null, 'status' => 'scheduled']);
        $this->assertSame($before + 1, $this->get(route('dashboard'))->viewData('notMarked'));
        $lesson->update(['attendance' => 'present', 'status' => 'done']);
        $this->travel(-1)->days();
        $this->actingAs($this->cover);
        $this->post($mark, ['attendance' => 'absent']);
        $this->assertSame('waiting', $lesson->fresh()->status);
        $this->assertCount(0, $lines());

        // Made up on another day: listed on that day, once it has come.
        $day = $lesson->missed_date->copy()->addDay();
        $this->actingAs($this->admin)->put(route('makeup.update', $lesson), ['plan' => 'makeup', 'teacher_id' => $this->cover->id,
            'makeup_date' => $day->toDateString(), 'start_time' => '08:15', 'end_time' => '09:15', 'confirm_clash' => 1])->assertSessionHasNoErrors();
        $page = route('attendance.index', ['month' => $day->format('Y-m')]);
        $this->get($page)->assertDontSee($mark);
        $this->travelTo($day->copy()->setTime(12, 0));
        $this->get($page)->assertSee($mark)->assertSee('08:15');
    }

    public function test_makeup_attendance_keeps_who_marked_it(): void
    {
        $this->leave();
        $this->actingAs($this->admin)->get(route('makeup.index'));
        $lesson = MakeupLesson::first();
        $this->put(route('makeup.update', $lesson), ['plan' => 'cover', 'teacher_id' => $this->cover->id]);
        $list = route('attendance.index', ['show' => 'all']);

        $this->actingAs($this->cover)->post(route('makeup.attend', $lesson->id), ['attendance' => 'present']);
        $this->assertSame($this->cover->id, $lesson->fresh()->marked_by);
        $this->get($list)->assertSee('· '.$this->cover->name)->assertDontSee('fa-note-sticky');
        $this->actingAs($this->admin)->get(route('makeup.index', ['status' => 'done']))->assertSee('· '.$this->cover->name);

        // Changed by the admin: the admin's name. Arranged again: a new lesson, not marked by anyone.
        $this->post(route('makeup.attend', $lesson->id), ['attendance' => 'absent']);
        $this->assertSame($this->admin->id, $lesson->fresh()->marked_by);
        $this->put(route('makeup.update', $lesson), ['plan' => 'cover', 'teacher_id' => $this->cover->id]);
        $this->assertNull($lesson->fresh()->marked_by);
        $this->post(route('makeup.done', $lesson));
        $this->assertSame($this->admin->id, $lesson->fresh()->marked_by);

        // Before it starts nobody can mark it; after 7 days only the admin.
        $lesson->fresh()->update(['status' => 'scheduled', 'attendance' => null]);
        $mark = fn ($user) => $this->actingAs($user)->post(route('makeup.attend', $lesson->id), ['attendance' => 'present']);
        $this->travelTo(now()->setTime(22, 0));
        $mark($this->admin)->assertSessionHas('error');
        $this->post(route('makeup.done', $lesson))->assertSessionHas('error');
        $this->get($list)->assertSee('Attended / Absent from 23:00');
        $this->travel(8)->days();
        $mark($this->cover)->assertSessionHas('error');
        $this->assertNull($lesson->fresh()->attendance);
        $mark($this->admin)->assertSessionHas('success');
    }

    public function test_teacher_marks_from_dashboard_in_one_tap_and_leave_days_are_left_out(): void
    {
        // Lesson today (23:00, today's weekday): quick buttons on the dashboard.
        $this->actingAs($this->teacher)->get(route('dashboard'))->assertOk()
            ->assertSee('name="status['.$this->class->student_id.']"', false)->assertSee('2 not marked');

        $this->actingAs($this->teacher)->post(route('attendance.save', ['one-to-one', $this->class->id, now()->toDateString()]), [
            'status' => [$this->class->student_id => 'present'], 'back' => route('dashboard'),
        ])->assertRedirect(route('dashboard'));
        $this->actingAs($this->teacher)->get(route('dashboard'))->assertSee('1 not marked');

        // On approved leave today: the lesson is not on the teacher's list.
        \App\Models\ClassAttendance::query()->delete();
        $this->leave();
        $this->actingAs($this->teacher)->get(route('dashboard'))->assertDontSee(route('attendance.save', ['one-to-one', $this->class->id, now()->toDateString()]))
            ->assertSee('1 not marked');
    }

    public function test_teacher_cannot_open_make_up_page(): void
    {
        $this->actingAs($this->teacher)->get(route('makeup.index'))->assertForbidden();
    }
}
