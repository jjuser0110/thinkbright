<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** A 1-to-1 class can run several times a week; the teacher sees the week and month counts. */
class OneToOneTimesPerWeekTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $name): User
    {
        $user = new User(['name' => $name, 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $user->branch_id = Branch::orderBy('id')->value('id');
        $user->save();

        return $user;
    }

    public function test_two_days_a_week(): void
    {
        Carbon::setTestNow('2026-12-04');
        $admin = $this->user('admin', 'Boss');
        $amy = $this->user('teacher', 'Amy Teacher');
        $student = new Student(['name' => 'Ali', 'is_active' => 1]);
        $student->branch_id = $amy->branch_id;
        $student->save();

        $this->actingAs($admin)->post(route('one_to_one.store'), [
            'student_id' => $student->id, 'teacher_id' => $amy->id, 'subject' => 'Maths', 'days' => [1, 3],
            'start_time' => '16:00', 'end_time' => '17:00', 'monthly_fee' => 200, 'commission_percent' => 30,
            'start_date' => '2026-12-01', 'is_active' => 1,
        ])->assertRedirect(route('one_to_one.index'))->assertSessionHasNoErrors();

        $this->assertSame([1, 3], OneToOneClass::orderBy('day')->pluck('day')->map(fn ($d) => (int) $d)->all());
        $this->assertSame(2, OneToOneClass::where('subject', 'Maths')->where('monthly_fee', 200)->count());

        // December 2026 from the 1st: 4 Mondays (7, 14, 21, 28) and 5 Wednesdays (2, 9, 16, 23, 30).
        // This week (30 Nov – 6 Dec) has only Wed 2 Dec, the class starts 1 Dec; next week has both.
        $this->actingAs($amy)->get(route('one_to_one_timetable'))->assertOk()->assertSeeInOrder(['This week', '1 lesson(s)']);
        $this->get(route('one_to_one_timetable', ['week' => '2026-12-07']))->assertOk()
            ->assertSeeInOrder(['This week', '2 lesson(s)'])
            ->assertSeeInOrder(['December 2026', '9 lesson(s)']);

        // The single-day form still works.
        $this->actingAs($admin)->post(route('one_to_one.store'), [
            'student_id' => $student->id, 'teacher_id' => $amy->id, 'subject' => 'BI', 'day' => 5,
            'start_time' => '10:00', 'end_time' => '11:00', 'monthly_fee' => 180, 'commission_percent' => 30,
            'start_date' => '2026-12-01', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(3, OneToOneClass::count());
    }

    public function test_no_weekly_limit_only_time_clash_warning(): void
    {
        $admin = $this->user('admin', 'Boss');
        $amy = $this->user('teacher', 'Amy Teacher');
        $student = new Student(['name' => 'Ali', 'is_active' => 1]);
        $student->branch_id = $amy->branch_id;
        $student->save();
        $other = new Student(['name' => 'Siti', 'is_active' => 1]);
        $other->branch_id = $amy->branch_id;
        $other->save();
        $lesson = ['student_id' => $student->id, 'teacher_id' => $amy->id, 'subject' => 'Maths',
            'start_time' => '16:00', 'end_time' => '17:30', 'monthly_fee' => 200, 'commission_percent' => 30,
            'start_date' => now()->startOfMonth()->toDateString(), 'is_active' => 1];

        // Any number of classes a week, as long as the times do not overlap.
        $this->actingAs($admin)->post(route('one_to_one.store'), $lesson + ['days' => [1, 2, 3, 4, 5]])->assertSessionHasNoErrors();
        $this->assertSame(5, OneToOneClass::count());

        // Same teacher, overlapping time on Monday: warning until "Save anyway".
        $clash = ['student_id' => $other->id, 'start_time' => '17:00', 'end_time' => '18:30', 'days' => [1]] + $lesson;
        $this->actingAs($admin)->post(route('one_to_one.store'), $clash)->assertSessionHasErrors('clash', null, 'clash');
        $this->assertStringContainsString('Amy Teacher: 1-to-1 Maths with Ali', session('errors')->getBag('clash')->first('clash'));
        $this->actingAs($admin)->post(route('one_to_one.store'), $clash + ['confirm_clash' => 1])->assertSessionHasNoErrors();
        $this->assertSame(6, OneToOneClass::count());

        $this->actingAs($admin)->get(route('one_to_one.index'))->assertOk()->assertSee('Amy Teacher')->assertDontSee('Set the most classes');
        $this->actingAs($admin)->get(route('user.edit', $amy))->assertOk()->assertDontSee('Most 1-to-1 classes a week');
    }
}
