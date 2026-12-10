<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** No publishing, no separate week card: the timetable grid itself has dates; teachers and parents see any week with real dates, always up to date. */
class LiveWeekTimetableTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_and_parent_see_any_week_live(): void
    {
        Carbon::setTestNow('2027-03-05 21:00');   // Friday
        $branch = Branch::orderBy('id')->value('id');
        $u = [];
        foreach (['admin', 'teacher', 'parent'] as $role) {
            $u[$role] = new User(['name' => ucfirst($role), 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
            $u[$role]->branch_id = $branch;
            $u[$role]->save();
        }
        $this->actingAs($u['admin']);
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1]);
        $u['parent']->children()->attach($ali->id);
        $class = OneToOneClass::create(['student_id' => $ali->id, 'teacher_id' => $u['teacher']->id, 'subject' => 'Maths', 'day' => 2,
            'start_time' => '15:00', 'end_time' => '16:30', 'monthly_fee' => 220, 'commission_percent' => 50, 'start_date' => '2027-01-01', 'is_active' => true]);

        // This week (Tue 2 Mar) by default; next week (Tue 9 Mar) by picking it. Nothing to publish.
        $this->actingAs($u['teacher'])->get(route('one_to_one_timetable'))->assertOk()->assertSeeInOrder(['Tue', '02 Mar', 'Maths'])->assertSee('always up to date')->assertDontSee('not published');
        $this->get(route('one_to_one_timetable', ['week' => '2027-03-10']))->assertOk()->assertSeeInOrder(['09 Mar', 'Maths', 'Ali']);
        $this->actingAs($u['parent'])->get(route('parent.timetable', ['student' => $ali->id, 'week' => '2027-03-08']))->assertOk()->assertSee('09 Mar')->assertSee('15:00–16:30');

        // A change shows straight away.
        $class->update(['start_time' => '17:00', 'end_time' => '18:30']);
        $this->get(route('parent.timetable', ['student' => $ali->id, 'week' => '2027-03-08']))->assertSee('17:00–18:30')->assertDontSee('15:00–16:30');
        $this->actingAs($u['admin'])->get(route('dashboard'))->assertDontSee('Publish Timetable');
    }
}
