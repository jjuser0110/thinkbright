<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::orderBy('id')->first();
    }

    private function user(string $role, bool $inBranch = true): User
    {
        $user = new User(['name' => ucfirst($role).' '.uniqid(), 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $user->branch_id = $inBranch ? $this->branch->id : null;
        $user->save();

        return $user;
    }

    public function test_create_update_delete_are_logged_with_old_and_new_values(): void
    {
        $admin = $this->user('superadmin');   // Schools is for the superadmin only

        $this->actingAs($admin)->post(route('school.store'), ['name' => 'SK Taman'])->assertRedirect();
        $school = School::where('name', 'SK Taman')->firstOrFail();
        $this->actingAs($admin)->post(route('school.update', $school), ['name' => 'SK Taman Jaya'])->assertRedirect();
        $this->actingAs($admin)->post(route('school.destroy', $school))->assertRedirect();

        $logs = ActivityLog::where('subject_type', School::class)->where('subject_id', $school->id)->orderBy('id')->get();
        $this->assertSame(['created', 'updated', 'deleted'], $logs->pluck('action')->all());
        $this->assertSame($admin->id, $logs[0]->user_id);
        $this->assertSame('superadmin', $logs[0]->user_role);
        $this->assertSame($this->branch->id, $logs[0]->branch_id);
        $this->assertSame([null, 'SK Taman'], $logs[0]->changes['name']);
        $this->assertSame(['SK Taman', 'SK Taman Jaya'], $logs[1]->changes['name']);
        $this->assertSame(['name'], array_keys($logs[1]->changes));
        $this->assertSame('SK Taman Jaya', $logs[2]->changes['name'][0]);
        $this->assertNotNull($logs[0]->created_at);
    }

    public function test_parent_and_teacher_changes_are_logged_and_passwords_are_masked(): void
    {
        $teacher = $this->user('teacher');
        $student = new Student(['name' => 'Ali', 'is_active' => 1]);
        $student->branch_id = $this->branch->id;
        $student->save();
        $parent = $this->user('parent');
        $parent->children()->attach($student->id);

        $this->actingAs($parent);
        StudentLeave::create(['student_id' => $student->id, 'start_date' => now()->toDateString(), 'end_date' => now()->toDateString(), 'reason' => 'Fever', 'applied_by' => $parent->id]);
        $this->assertSame('parent', ActivityLog::where('subject_type', StudentLeave::class)->firstOrFail()->user_role);

        $this->actingAs($teacher);
        $teacher->update(['password' => 'secret-new']);
        $log = ActivityLog::where('subject_type', User::class)->where('subject_id', $teacher->id)->latest('id')->firstOrFail();
        $this->assertSame(['***', '***'], $log->changes['password']);
        $this->assertStringNotContainsString('secret-new', json_encode($log->changes));
    }

    public function test_changes_without_a_login_and_unchanged_saves_are_not_logged(): void
    {
        $school = School::create(['name' => 'No login']);
        $this->assertSame(0, ActivityLog::count());

        $this->actingAs($this->user('admin'));
        $before = ActivityLog::count();
        $school->save();
        $school->update(['name' => 'No login']);
        $this->assertSame($before, ActivityLog::count());
    }

    public function test_only_superadmin_sees_the_log_page_and_filters_work(): void
    {
        $admin = $this->user('admin');
        $boss = $this->user('superadmin', false);

        $this->actingAs($admin);
        School::create(['name' => 'Filter School']);
        $this->actingAs($boss)->post(route('school.store'), ['name' => 'Boss School']);

        $this->actingAs($admin)->get(route('activity_log.index'))->assertForbidden();
        $this->actingAs($this->user('teacher'))->get(route('activity_log.index'))->assertForbidden();

        $this->actingAs($boss)->get(route('activity_log.index'))->assertOk()
            ->assertSee('Filter School')->assertSee('Boss School');
        $this->actingAs($boss)->get(route('activity_log.index', ['user' => $admin->id]))->assertOk()
            ->assertSee('Filter School')->assertDontSee('Boss School');
        $this->actingAs($boss)->get(route('activity_log.index', ['action' => 'deleted']))->assertOk()
            ->assertSee('No activity found.');
    }
}
