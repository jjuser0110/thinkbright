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
        $this->actingAs($amy)->get(route('one_to_one_timetable'))->assertOk()
            ->assertSeeInOrder(['1 week', '2 lesson(s)'])
            ->assertSeeInOrder(['December 2026', '9 lesson(s)']);

        // The single-day form still works.
        $this->actingAs($admin)->post(route('one_to_one.store'), [
            'student_id' => $student->id, 'teacher_id' => $amy->id, 'subject' => 'BI', 'day' => 5,
            'start_time' => '10:00', 'end_time' => '11:00', 'monthly_fee' => 180, 'commission_percent' => 30,
            'start_date' => '2026-12-01', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(3, OneToOneClass::count());
    }

    public function test_teacher_weekly_limit_and_load(): void
    {
        $admin = $this->user('admin', 'Boss');
        $amy = $this->user('teacher', 'Amy Teacher');
        $amy->update(['max_one_to_one' => 2]);
        $student = new Student(['name' => 'Ali', 'is_active' => 1]);
        $student->branch_id = $amy->branch_id;
        $student->save();
        $lesson = ['student_id' => $student->id, 'teacher_id' => $amy->id, 'subject' => 'Maths',
            'start_time' => '16:00', 'end_time' => '17:00', 'monthly_fee' => 200, 'commission_percent' => 30,
            'start_date' => now()->startOfMonth()->toDateString(), 'is_active' => 1];

        // Two a week is within the limit; a third warns until the admin confirms.
        $this->actingAs($admin)->post(route('one_to_one.store'), $lesson + ['days' => [1, 3]])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('one_to_one.store'), $lesson + ['days' => [5]])
            ->assertSessionHasErrors('clash', null, 'clash');
        $this->assertStringContainsString('already has 2 1-to-1 class(es) a week, the most is 2', session('errors')->getBag('clash')->first('clash'));
        $this->assertSame(2, OneToOneClass::count());
        $this->actingAs($admin)->post(route('one_to_one.store'), $lesson + ['days' => [5], 'confirm_clash' => 1])->assertSessionHasNoErrors();

        // Editing an existing class does not count itself.
        $class = OneToOneClass::first();
        $amy->update(['max_one_to_one' => 3]);
        $this->actingAs($admin)->put(route('one_to_one.update', $class), $lesson + ['day' => 2])->assertSessionHasNoErrors();

        // The list shows each teacher's load against the limit.
        $this->actingAs($admin)->get(route('one_to_one.index'))->assertOk()
            ->assertSee('Amy Teacher')->assertSee('3 / 3')->assertSee('1 student');
    }
}
