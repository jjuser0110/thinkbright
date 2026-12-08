<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\TimetablePublication;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimetablePublishTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $teacher;
    private User $parent;
    private Student $ali;
    private OneToOneClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-05 21:00');   // Friday night
        $branch = Branch::orderBy('id')->value('id');
        foreach (['admin' => 'admin', 'teacher' => 'teacher', 'parent' => 'parent'] as $prop => $role) {
            $this->$prop = new User(['name' => ucfirst($prop), 'username' => $prop.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
            $this->$prop->branch_id = $branch;
            $this->$prop->save();
        }
        $this->actingAs($this->admin);
        $this->ali = Student::create(['name' => 'Ali', 'is_active' => 1]);
        $this->parent->children()->attach($this->ali->id);
        $this->class = OneToOneClass::create(['student_id' => $this->ali->id, 'teacher_id' => $this->teacher->id, 'subject' => 'Maths', 'day' => 2,
            'start_time' => '15:00', 'end_time' => '16:30', 'monthly_fee' => 220, 'commission_percent' => 50, 'start_date' => '2027-01-01', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_next_week_is_draft_until_published_then_updated_after_republish(): void
    {
        // Admin sees next week (Tue 9 Mar) as a draft; teacher and parent do not see it yet.
        $this->get(route('timetable_publish.index'))->assertOk()->assertSee('Draft')->assertSee('Tue 09 Mar')->assertSee('Maths · Ali');
        $this->actingAs($this->teacher)->get(route('one_to_one_timetable'))->assertOk()->assertSee('not published yet');
        $this->actingAs($this->parent)->get(route('parent.timetable', $this->ali->id))->assertOk()->assertSee('not published yet');

        $this->actingAs($this->admin)->post(route('timetable_publish.publish'), ['week' => '2027-03-08'])->assertRedirect();
        $this->get(route('timetable_publish.index', ['week' => '2027-03-08']))->assertSee('Published');
        $this->actingAs($this->teacher)->get(route('one_to_one_timetable'))->assertSee('Tue 09 Mar')->assertDontSee('not published yet');
        $this->actingAs($this->parent)->get(route('parent.timetable', $this->ali->id))->assertSee('15:00–16:30');

        // Admin changes the class time: teachers still see the published copy until it is published again.
        $this->class->update(['start_time' => '17:00', 'end_time' => '18:30']);
        $this->actingAs($this->admin)->get(route('timetable_publish.index', ['week' => '2027-03-08']))->assertSee('Changed since published');
        $this->actingAs($this->parent)->get(route('parent.timetable', $this->ali->id))->assertSee('15:00–16:30')->assertDontSee('17:00–18:30');

        $this->actingAs($this->admin)->post(route('timetable_publish.publish'), ['week' => '2027-03-08']);
        $pub = TimetablePublication::firstOrFail();
        $this->assertSame(2, $pub->version);
        $this->assertSame('Updated', $pub->statusLabel());
        $this->actingAs($this->parent)->get(route('parent.timetable', $this->ali->id))->assertSee('17:00–18:30');
    }

    public function test_only_admins_can_publish(): void
    {
        $this->actingAs($this->teacher)->get(route('timetable_publish.index'))->assertForbidden();
        $this->actingAs($this->teacher)->post(route('timetable_publish.publish'), ['week' => '2027-03-08'])->assertForbidden();
        $this->assertSame(0, TimetablePublication::count());
    }
}
