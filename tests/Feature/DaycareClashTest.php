<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\DaycareTimetable;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A teacher on daycare duty cannot also teach a 1-to-1 at that time without the admin confirming. */
class DaycareClashTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $name): User
    {
        $user = new User(['name' => $name, 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $user->branch_id = Branch::orderBy('id')->value('id');
        $user->save();

        return $user;
    }

    public function test_one_to_one_during_daycare_duty_warns(): void
    {
        $admin = $this->user('admin', 'Boss');
        $amy = $this->user('teacher', 'Amy Teacher');
        $this->actingAs($admin)->post(route('timetable.store'), [
            'day' => 1, 'start_time' => '14:00', 'end_time' => '15:30', 'activity' => 'Homework guidance', 'teacher_id' => $amy->id,
        ])->assertRedirect(route('timetable.index'));

        $student = new Student(['name' => 'Ali', 'is_active' => 1]);
        $student->branch_id = $amy->branch_id;
        $student->save();
        $lesson = [
            'student_id' => $student->id, 'teacher_id' => $amy->id, 'subject' => 'Maths', 'day' => 1,
            'start_time' => '15:00', 'end_time' => '16:00', 'monthly_fee' => 220, 'commission_percent' => 30,
            'start_date' => now()->toDateString(), 'is_active' => 1,
        ];

        $this->actingAs($admin)->post(route('one_to_one.store'), $lesson)
            ->assertSessionHasErrors('clash', null, 'clash');
        $this->assertSame(0, OneToOneClass::count());
        $this->assertStringContainsString('Daycare: Homework guidance', session('errors')->getBag('clash')->first('clash'));

        $this->actingAs($admin)->post(route('one_to_one.store'), $lesson + ['confirm_clash' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, OneToOneClass::count());

        // The other way round: a daycare slot over the teacher's 1-to-1.
        $this->actingAs($admin)->post(route('timetable.store'), [
            'day' => 1, 'start_time' => '15:30', 'end_time' => '16:30', 'activity' => 'Tea break', 'teacher_id' => $amy->id,
        ])->assertSessionHasErrors('clash', null, 'clash');
        $this->assertSame(1, DaycareTimetable::count());

        // Editing a slot does not clash with itself; no teacher means no check.
        $slot = DaycareTimetable::first();
        $this->actingAs($admin)->put(route('timetable.update', $slot), [
            'day' => 1, 'start_time' => '13:00', 'end_time' => '14:30', 'activity' => 'Homework guidance', 'teacher_id' => $amy->id,
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('timetable.store'), [
            'day' => 1, 'start_time' => '15:00', 'end_time' => '16:00', 'activity' => 'Tea break',
        ])->assertSessionHasNoErrors();
    }
}
