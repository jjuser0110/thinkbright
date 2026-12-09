<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MakeupClashTest extends TestCase
{
    use RefreshDatabase;

    private User $amy;
    private User $ben;
    private Student $ali;
    private Student $siti;
    private OneToOneClass $aliMonday;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-03 09:00');   // Wednesday
        $admin = $this->user('Admin', 'admin');
        $this->amy = $this->user('Amy', 'teacher');
        $this->ben = $this->user('Ben', 'teacher');
        $this->actingAs($admin);
        $this->ali = Student::create(['name' => 'Ali', 'is_active' => 1]);
        $this->siti = Student::create(['name' => 'Siti', 'is_active' => 1]);
        // Ali with Amy on Mondays 15:00; Siti with Ben on Mondays 16:00.
        $this->aliMonday = $this->lesson($this->ali, $this->amy, '15:00', '16:30');
        $this->lesson($this->siti, $this->ben, '16:00', '17:30');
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

    private function lesson(Student $student, User $teacher, string $start, string $end): OneToOneClass
    {
        return OneToOneClass::create(['student_id' => $student->id, 'teacher_id' => $teacher->id, 'subject' => 'Maths', 'day' => 1,
            'start_time' => $start, 'end_time' => $end, 'monthly_fee' => 220, 'commission_percent' => 50, 'start_date' => '2027-01-01', 'is_active' => true]);
    }

    public function test_make_up_and_cover_warn_on_teacher_or_student_clash(): void
    {
        $missed = MakeupLesson::create(['one_to_one_class_id' => $this->aliMonday->id, 'student_id' => $this->ali->id, 'missed_date' => '2027-03-01',
            'reason' => 'student_absent', 'plan' => 'makeup', 'status' => 'waiting']);

        // Replacement next Monday 16:00 with Ben: Ben teaches Siti then, and Ali has his own class at 15:00-16:30.
        $form = ['plan' => 'makeup', 'makeup_date' => '2027-03-08', 'start_time' => '16:00', 'end_time' => '17:30', 'teacher_id' => $this->ben->id];
        $this->put(route('makeup.update', $missed), $form)->assertSessionHasErrors('clash', null, 'clash');
        $lines = session('errors')->getBag('clash')->get('clash');
        $this->assertContains('Ben: 1-to-1 Maths with Siti (Mon 08 Mar 16:00 – 17:30)', $lines);
        $this->assertContains('Ali: 1-to-1 Maths with Ali (Mon 08 Mar 15:00 – 16:30)', $lines);
        $this->assertSame('waiting', $missed->fresh()->status);
        $this->get(route('makeup.edit', $missed))->assertOk()->assertSee('I know, save anyway');

        $this->put(route('makeup.update', $missed), $form + ['confirm_clash' => 1])->assertSessionHasNoErrors();
        $this->assertSame('scheduled', $missed->fresh()->status);

        // A free time saves straight away.
        $this->put(route('makeup.update', $missed), ['makeup_date' => '2027-03-10', 'start_time' => '10:00', 'end_time' => '11:30'] + $form)
            ->assertSessionHasNoErrors();

        // Cover by Ben on the missed Monday 15:00: Ben's 16:00 class overlaps.
        $teacherOff = MakeupLesson::create(['one_to_one_class_id' => $this->aliMonday->id, 'student_id' => $this->ali->id, 'missed_date' => '2027-03-15',
            'reason' => 'teacher_leave', 'plan' => 'cover', 'status' => 'waiting']);
        $this->put(route('makeup.update', $teacherOff), ['plan' => 'cover', 'teacher_id' => $this->ben->id])->assertSessionHasErrors('clash', null, 'clash');
    }

    public function test_weekly_timetable_flags_clashes(): void
    {
        $this->lesson($this->siti, $this->amy, '16:00', '17:30');   // Amy: 15:00-16:30 and 16:00-17:30 on Monday
        $this->get(route('timetable_publish.index', ['week' => '2027-03-08']))->assertOk()->assertSee('Time clash');
    }
}
