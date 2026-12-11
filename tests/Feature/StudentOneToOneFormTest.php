<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\OneToOneClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentOneToOneFormTest extends TestCase
{
    use RefreshDatabase;

    private User $amy;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-03 09:00');
        $admin = $this->user('Admin', 'admin');
        $this->amy = $this->user('Amy', 'teacher');
        $this->actingAs($admin);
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

    private function row(array $extra = []): array
    {
        return $extra + ['subject' => 'Maths', 'teacher_id' => $this->amy->id, 'days' => [1, 3], 'start_time' => '15:00', 'start_date' => '2027-03-01'];
    }

    public function test_new_student_with_classes_saves_together_and_opens_student_page(): void
    {
        Setting::set('one_to_one_fee', 240);
        $this->get(route('student.create'))->assertOk()->assertSee('Add 1-to-1 class')->assertSee('Amy');

        $res = $this->post(route('student.store'), ['name' => 'Ali', 'is_active' => 1, 'new_classes' => [$this->row(), ['subject' => '', 'teacher_id' => '']]]);
        $ali = Student::where('name', 'Ali')->firstOrFail();
        $res->assertRedirect(route('student.show', $ali));

        $classes = OneToOneClass::where('student_id', $ali->id)->orderBy('day')->get();
        $this->assertSame([1, 3], $classes->pluck('day')->map(fn ($d) => (int) $d)->all());
        $this->assertSame('16:30', substr($classes[0]->end_time, 0, 5));
        $this->assertEquals(240, $classes[0]->monthly_fee);
        $this->assertEquals(50, $classes[0]->commission_percent);
        $this->assertSame(2, $this->amy->notifications()->count());   // teacher told about each day

        // Edit form lists them; stop one from today.
        $this->get(route('student.edit', $ali))->assertOk()->assertSee('Stop from today')->assertSee(route('one_to_one.edit', $classes[0]));
        $this->post(route('student.update', $ali), ['name' => 'Ali', 'is_active' => 1, 'stop_classes' => [$classes[0]->id]])->assertRedirect(route('student.show', $ali));
        $this->assertSame('2027-03-03', $classes[0]->fresh()->end_date->toDateString());
        $this->assertNull($classes[1]->fresh()->end_date);
    }

    public function test_clash_stops_save_until_confirmed_and_bad_row_is_rejected(): void
    {
        $siti = Student::create(['name' => 'Siti', 'is_active' => 1]);
        OneToOneClass::create(['student_id' => $siti->id, 'teacher_id' => $this->amy->id, 'subject' => 'English', 'day' => 1,
            'start_time' => '16:00', 'end_time' => '17:30', 'monthly_fee' => 220, 'commission_percent' => 50, 'start_date' => '2027-01-01', 'is_active' => true]);

        $this->post(route('student.store'), ['name' => 'Ali', 'is_active' => 1, 'new_classes' => [$this->row()]])->assertSessionHasErrors('clash', null, 'clash');
        $this->assertSame(0, Student::where('name', 'Ali')->count());

        $this->post(route('student.store'), ['name' => 'Ali', 'is_active' => 1, 'new_classes' => [$this->row(['monthly_fee' => 300])], 'confirm_clash' => 1])->assertSessionHasNoErrors();
        $this->assertEquals(300, OneToOneClass::where('subject', 'Maths')->value('monthly_fee'));

        $this->post(route('student.store'), ['name' => 'Abu', 'is_active' => 1, 'new_classes' => [$this->row(['days' => []])]])->assertSessionHasErrors('new_classes.0.days');
        $this->assertSame(0, Student::where('name', 'Abu')->count());
    }

    public function test_enrolment_list_and_class_list_link_to_the_student(): void
    {
        $this->post(route('student.store'), ['name' => 'Ali', 'is_active' => 1, 'new_classes' => [$this->row()]]);
        $ali = Student::where('name', 'Ali')->firstOrFail();

        $this->get(route('enrolment.index'))->assertRedirect(route('student.index'));
        $this->get(route('student.index', ['service' => 'one_to_one']))->assertOk()->assertSee('Ali')->assertSee(route('student.show', $ali));
        $this->get(route('one_to_one.index'))->assertOk()->assertSee(route('student.show', $ali));
    }

    public function test_edit_form_lists_the_same_classes_as_the_student_page_also_ones_starting_later(): void
    {
        $this->post(route('student.store'), ['name' => 'Ali', 'is_active' => 1]);
        $ali = Student::where('name', 'Ali')->firstOrFail();
        \App\Models\OneToOneClass::create(['student_id' => $ali->id, 'teacher_id' => $this->amy->id, 'subject' => 'Science', 'day' => 2,
            'start_time' => '15:00', 'end_time' => '16:30', 'monthly_fee' => 220, 'commission_percent' => 50,
            'start_date' => today()->addMonthNoOverflow()->startOfMonth()->toDateString(), 'is_active' => true]);

        $this->get(route('student.show', $ali))->assertOk()->assertSee('Science')->assertSee(route('student.edit', $ali).'#one-to-one')->assertSee('#services', false);
        $this->get(route('student.edit', $ali))->assertOk()->assertSee('Science')->assertSee('Starts ')->assertSee('id="parents"', false);
    }

    public function test_calendar_shows_times_taken_by_the_teacher_and_by_the_student(): void
    {
        $bob = $this->user('Bob', 'teacher');
        $this->post(route('student.store'), ['name' => 'Ali', 'is_active' => 1, 'new_classes' => [$this->row(['days' => [1]])]]);
        $this->post(route('student.store'), ['name' => 'Siti', 'is_active' => 1, 'new_classes' => [$this->row(['subject' => 'English', 'teacher_id' => $bob->id, 'days' => [2], 'start_time' => '17:00'])]]);
        $siti = Student::where('name', 'Siti')->firstOrFail();

        // Amy's Monday class (with Ali) and Siti's Tuesday class (with Bob).
        $busy = $this->getJson(route('one_to_one.busy', ['teacher_id' => $this->amy->id, 'student_id' => $siti->id, 'from' => '2027-03-03']))->assertOk()->json();
        $this->assertCount(2, $busy);
        $this->assertSame(['day' => 1, 'start' => '15:00', 'end' => '16:30', 'who' => 'teacher', 'label' => 'Maths · Ali'], collect($busy)->firstWhere('day', 1));
        $this->assertSame('student', collect($busy)->firstWhere('day', 2)['who']);

        // A class that ended before the start date is not shown.
        OneToOneClass::where('subject', 'Maths')->update(['end_date' => '2027-03-02']);
        $this->assertCount(0, $this->getJson(route('one_to_one.busy', ['teacher_id' => $this->amy->id, 'from' => '2027-03-03']))->json());

        $this->get(route('student.edit', $siti))->assertOk()->assertSee('Pick on calendar')->assertDontSee('data-then-calendar', false)->assertSee('id="pickCalendar"', false)->assertSee(route('one_to_one.busy'));
    }

    public function test_calendar_week_mode_lists_real_dates_with_make_ups_and_leave(): void
    {
        $this->post(route('student.store'), ['name' => 'Ali', 'is_active' => 1, 'new_classes' => [$this->row(['days' => [1]])]]);
        $class = OneToOneClass::firstOrFail();
        \App\Models\MakeupLesson::create(['one_to_one_class_id' => $class->id, 'student_id' => $class->student_id, 'missed_date' => '2027-03-01',
            'reason' => 'student_absent', 'plan' => 'makeup', 'makeup_date' => '2027-03-11', 'start_time' => '10:00', 'end_time' => '11:30',
            'teacher_id' => $this->amy->id, 'status' => 'scheduled']);
        \App\Models\LeaveApplication::create(['user_id' => $this->amy->id, 'type' => 'annual', 'start_date' => '2027-03-12', 'end_date' => '2027-03-12',
            'days' => 1, 'reason' => 'x', 'status' => 'approved']);

        // Week of Mon 8 Mar: Monday class, Thursday make-up, Friday leave.
        $busy = collect($this->getJson(route('one_to_one.busy', ['teacher_id' => $this->amy->id, 'from' => '2027-03-08', 'week' => 1]))->assertOk()->json());
        $this->assertSame(['2027-03-08', '2027-03-11', '2027-03-12'], $busy->pluck('date')->sort()->values()->all());
        $this->assertSame('leave', $busy->firstWhere('date', '2027-03-12')['who']);

        // Editing a class leaves itself out.
        $this->assertCount(0, $this->getJson(route('one_to_one.busy', ['teacher_id' => $this->amy->id, 'except' => $class->id]))->json());
        $this->get(route('one_to_one.edit', $class))->assertOk()->assertSee('Pick on calendar')->assertSee('id="pickCalendar"', false);
        $this->get(route('one_to_one.create'))->assertOk()->assertSee('Pick on calendar');
    }

    public function test_calendar_without_a_teacher_lists_every_teachers_classes(): void
    {
        $bob = $this->user('Bob', 'teacher');
        $this->post(route('student.store'), ['name' => 'Ali', 'is_active' => 1, 'new_classes' => [$this->row(['days' => [1]])]]);
        $this->post(route('student.store'), ['name' => 'Siti', 'is_active' => 1, 'new_classes' => [$this->row(['teacher_id' => $bob->id, 'days' => [2]])]]);
        $siti = Student::where('name', 'Siti')->firstOrFail();

        $rows = collect($this->getJson(route('one_to_one.busy', ['all' => 1, 'student_id' => $siti->id]))->assertOk()->json());
        $this->assertCount(2, $rows);
        $this->assertSame(['teacher', $this->amy->id], [$rows->firstWhere('day', 1)['who'], $rows->firstWhere('day', 1)['teacher_id']]);
        $this->assertSame('student', $rows->firstWhere('day', 2)['who']);
        $this->get(route('student.create'))->assertOk()->assertSee('See all teachers');
    }

    public function test_make_up_calendar_without_a_teacher_lists_every_teacher_by_date(): void
    {
        $bob = $this->user('Bob', 'teacher');
        $this->post(route('student.store'), ['name' => 'Ali', 'is_active' => 1, 'new_classes' => [$this->row(['days' => [1]])]]);
        \App\Models\LeaveApplication::create(['user_id' => $bob->id, 'type' => 'annual', 'start_date' => '2027-03-10', 'end_date' => '2027-03-10', 'days' => 1, 'reason' => 'x', 'status' => 'approved']);

        $rows = collect($this->getJson(route('one_to_one.busy', ['all' => 1, 'week' => 1, 'from' => '2027-03-08']))->assertOk()->json());
        $this->assertSame($this->amy->id, $rows->firstWhere('date', '2027-03-08')['teacher_id']);
        $this->assertSame($bob->id, $rows->firstWhere('date', '2027-03-10')['teacher_id']);   // leave blocks Bob that day
    }
}
