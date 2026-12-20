<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\DaycareAttendance;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The admin dashboard is about today: who is not marked yet, and nothing about weekends. */
class DashboardTodayTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_attendance_not_taken_yet_is_shown_until_done(): void
    {
        Carbon::setTestNow('2026-12-08 08:00');   // Tuesday
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);
        $kids = collect(['Ali', 'Bala', 'Chong'])->map(fn ($n) => Student::create(['name' => $n, 'is_active' => 1, 'daycare' => 1]));
        $mark = fn ($s, $status) => DaycareAttendance::create(['student_id' => $s->id, 'date' => '2026-12-08', 'status' => $status]);

        $mark($kids[0], 'absent');
        $this->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['tb-counts', '>Daycare</span>', 'tb-stat-value">3<', '>Lunch</span>'], false)
            ->assertSee('2 daycare student(s) not marked today');
        $mark($kids[1], 'present');
        $mark($kids[2], 'present');
        $this->get(route('dashboard'))->assertDontSee('not marked today');

        // On leave: not expected, unless marked as present after all.
        \App\Models\StudentLeave::create(['student_id' => $kids[2]->id, 'start_date' => '2026-12-08', 'end_date' => '2026-12-09', 'covers' => 'daycare', 'reason' => 'Trip']);
        $this->assertSame(0, \App\Support\TodaySummary::daycare()['leave']->count());
        DaycareAttendance::where('student_id', $kids[2]->id)->delete();
        $day = \App\Support\TodaySummary::daycare();
        $this->assertSame([['Ali', 'Bala'], ['Chong'], []], [$day['expected']->pluck('name')->all(), $day['leave']->pluck('name')->all(), $day['left']->all()]);

        // The tile on top counts today: 2 of the 3 enrolled.
        $this->get(route('dashboard'))->assertSeeInOrder(['tb-counts', '>Daycare</span>', 'tb-stat-value">2<'], false);

        Carbon::setTestNow('2026-12-12 08:00');   // Saturday
        $this->get(route('dashboard'))->assertOk()->assertDontSee('not marked today')->assertSeeInOrder(['tb-counts', '>Daycare</span>', 'tb-stat-value">0<'], false);
    }

    public function test_one_to_one_people_today_leave_out_missed_lessons_and_count_makeups(): void
    {
        Carbon::setTestNow('2026-12-08 08:00');   // Tuesday
        $branch = Branch::orderBy('id')->value('id');
        $amy = new User(['name' => 'Amy', 'username' => 'amy_'.uniqid(), 'role' => 'teacher', 'is_active' => 1, 'password' => 'x']);
        $amy->branch_id = $branch;
        $amy->save();
        $make = function ($name, $day) use ($amy, $branch) {
            $s = new Student(['name' => $name, 'is_active' => 1]);
            $s->branch_id = $branch;
            $s->save();

            return \App\Models\OneToOneClass::create(['student_id' => $s->id, 'teacher_id' => $amy->id, 'subject' => 'Math', 'day' => $day, 'start_time' => '15:00', 'end_time' => '16:00', 'start_date' => '2026-12-01', 'is_active' => 1, 'monthly_fee' => 100]);
        };
        [$tue, $missed, $wed] = [$make('Ali', 2), $make('Bala', 2), $make('Chong', 3)];
        $count = fn () => \App\Support\TodaySummary::oneToOne(\App\Models\OneToOneClass::allBranches()->get());
        $this->assertSame(['students' => 2, 'teachers' => 1], $count());
        \App\Models\MakeupLesson::create(['one_to_one_class_id' => $missed->id, 'student_id' => $missed->student_id, 'missed_date' => '2026-12-08', 'reason' => 'student_absent', 'status' => 'waiting']);
        $this->assertSame(['students' => 1, 'teachers' => 1], $count());
        \App\Models\MakeupLesson::create(['one_to_one_class_id' => $wed->id, 'student_id' => $wed->student_id, 'missed_date' => '2026-12-02', 'reason' => 'student_absent', 'plan' => 'makeup', 'makeup_date' => '2026-12-08', 'start_time' => '17:00', 'end_time' => '18:00', 'teacher_id' => $amy->id, 'status' => 'scheduled']);
        $this->assertSame(['students' => 2, 'teachers' => 1], $count());

        // Another teacher takes the make-up: two teachers. A second lesson of Ali: still one student.
        $ben = new User(['name' => 'Ben', 'username' => 'ben_'.uniqid(), 'role' => 'teacher', 'is_active' => 1, 'password' => 'x']);
        $ben->branch_id = $branch;
        $ben->save();
        \App\Models\MakeupLesson::where('one_to_one_class_id', $wed->id)->update(['teacher_id' => $ben->id]);
        \App\Models\OneToOneClass::create(['student_id' => $tue->student_id, 'teacher_id' => $amy->id, 'subject' => 'English', 'day' => 2, 'start_time' => '16:00', 'end_time' => '17:00', 'start_date' => '2026-12-01', 'is_active' => 1, 'monthly_fee' => 100]);
        $this->assertSame(['students' => 2, 'teachers' => 2], $count());
    }
}
