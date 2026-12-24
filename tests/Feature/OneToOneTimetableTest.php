<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OneToOneTimetableTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $name): User
    {
        $user = new User(['name' => $name, 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $user->branch_id = Branch::orderBy('id')->value('id');
        $user->save();

        return $user;
    }

    private function lesson(User $teacher, string $student, string $subject, int $day, array $extra = []): OneToOneClass
    {
        $s = new Student(['name' => $student, 'is_active' => 1]);
        $s->branch_id = $teacher->branch_id;
        $s->save();

        return OneToOneClass::create($extra + [
            'student_id' => $s->id, 'teacher_id' => $teacher->id, 'subject' => $subject, 'day' => $day,
            'start_time' => '16:00', 'end_time' => '17:00', 'monthly_fee' => 220, 'commission_percent' => 30,
            'start_date' => now()->subMonth()->toDateString(), 'is_active' => true,
        ]);
    }

    public function test_admin_sees_every_teacher_and_teacher_sees_own(): void
    {
        $amy = $this->user('teacher', 'Amy Teacher');
        $ben = $this->user('teacher', 'Ben Teacher');
        $this->lesson($amy, 'Ali', 'Maths', 1);
        $this->lesson($ben, 'Bala', 'Science', 6);
        $this->lesson($ben, 'Old Kid', 'History', 2, ['end_date' => now()->subWeek()->toDateString()]);

        $this->actingAs($this->user('admin', 'Boss'))->get(route('one_to_one_timetable'))->assertOk()
            ->assertSee('Maths')->assertSee('Science')->assertSee('Saturday')->assertDontSee('History')
            ->assertSee('Amy Teacher')->assertSee('Ben Teacher');

        $this->actingAs($amy)->get(route('one_to_one_timetable', ['teacher_id' => $ben->id]))->assertOk()
            ->assertSee('Maths')->assertDontSee('Science')->assertDontSee('Saturday');
    }
}
