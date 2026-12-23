<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\SecondaryClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Student level: Year 1 – 6 (stored 1 – 6) and Form 1 – 6 (stored 7 – 12). */
class StudentLevelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = new User(['name' => 'Admin', 'username' => 'admin'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $this->admin->branch_id = Branch::orderBy('id')->value('id');
        $this->admin->save();
    }

    private function student(string $name, ?int $level): Student
    {
        $s = new Student(['name' => $name, 'is_active' => 1, 'level' => $level]);
        $s->branch_id = $this->admin->branch_id;
        $s->save();

        return $s;
    }

    public function test_levels_show_as_year_or_form_and_filter_the_list(): void
    {
        $ali = $this->student('Ali', 4);
        $bob = $this->student('Bobby', 8);
        $this->assertSame(['Year 4', 'Form 2', 'form2', null], [$ali->levelName(), $bob->levelName(), $bob->secondaryLevel(), $ali->secondaryLevel()]);

        $this->actingAs($this->admin)->get(route('student.index'))->assertOk()->assertSee('Year 4')->assertSee('Form 2');
        $this->get(route('student.index', ['level' => 'secondary']))->assertOk()->assertSee('Bobby')->assertDontSee(route('student.show', $ali), false);
        $this->get(route('student.index', ['level' => 4]))->assertOk()->assertDontSee('Bobby');
        $this->get('/student/edit/'.$bob->id)->assertOk()->assertSee('<option value="8" selected', false)->assertSee(__('Form 6'));
        $this->get(route('student.show', $bob))->assertOk()->assertSee('Form 2');
    }

    public function test_only_year_1_to_6_and_form_1_to_6_can_be_saved(): void
    {
        $ali = $this->student('Ali', 4);
        $this->actingAs($this->admin)->post('/student/update/'.$ali->id, ['name' => 'Ali', 'is_active' => 1, 'level' => 13])->assertSessionHasErrors('level');
        $this->post('/student/update/'.$ali->id, ['name' => 'Ali', 'is_active' => 1, 'level' => 10])->assertSessionHasNoErrors();
        $this->assertSame(10, (int) $ali->fresh()->level);
    }

    public function test_a_class_of_another_form_gets_a_yellow_note_and_its_own_form_comes_first(): void
    {
        $bob = $this->student('Bobby', 10); // Form 4
        $teacher = new User(['name' => 'Amy', 'username' => 'amy'.uniqid(), 'role' => 'teacher', 'is_active' => 1, 'password' => 'x']);
        $teacher->branch_id = $this->admin->branch_id;
        $teacher->save();
        $base = ['subject' => 'Maths', 'teacher_id' => $teacher->id, 'day' => 1, 'start_time' => '16:00', 'monthly_fee' => 160, 'commission_percent' => 50, 'start_date' => '2027-01-01'];
        $this->actingAs($this->admin)->post('/secondary', $base + ['level' => 'form1', 'capacity' => 8])->assertRedirect();
        $this->post('/secondary', ['start_time' => '19:00'] + $base + ['level' => 'form4', 'capacity' => 6])->assertSessionHasNoErrors();
        $form1 = SecondaryClass::where('level', 'form1')->first();

        $this->get('/student/edit/'.$bob->id)->assertOk()
            ->assertSee(__('Student is :level', ['level' => 'Form 4']))
            ->assertSeeInOrder(['Form 4', 'Form 1']);
        $this->get('/secondary/'.$form1->id)->assertOk()->assertSee('Bobby · Form 4')->assertSee(__('not :level', ['level' => 'Form 1']));
    }
}
