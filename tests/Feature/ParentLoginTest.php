<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassAttendance;
use App\Models\DaycareAttendance;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ParentLoginTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $admin;
    private User $teacher;
    private Student $ali;
    private Student $abu;
    private Student $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::orderBy('id')->first();
        $this->admin = $this->user('admin');
        $this->teacher = $this->user('teacher');
        // Ali and Abu are brothers (same mother's phone, written differently).
        $this->ali = $this->student('Ali', ['parent_name' => 'Mdm Tan', 'parent_contact' => '012-345 6789', 'daycare' => 1]);
        $this->abu = $this->student('Abu', ['parent_name' => 'Mdm Tan', 'parent_contact' => '+60123456789']);
        $this->other = $this->student('Other', ['parent_name' => 'Mr Lee', 'parent_contact' => '0198887777']);
    }

    private function user(string $role): User
    {
        $user = new User(['name' => ucfirst($role).' '.uniqid(), 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $user->branch_id = $this->branch->id;
        $user->save();

        return $user;
    }

    private function student(string $name, array $attrs): Student
    {
        $student = new Student(['name' => $name, 'is_active' => 1] + $attrs);
        $student->branch_id = $this->branch->id;
        $student->save();

        return $student;
    }

    private function parentLogin(): User
    {
        $this->actingAs($this->admin)->post(route('parent_account.store', $this->ali), ['which' => '1']);

        // As if the parent already changed the first password (see ParentFirstLoginTest).
        $parent = User::where('role', 'parent')->firstOrFail();
        $parent->forceFill(['must_change_password' => false])->save();

        return $parent;
    }

    public function test_admin_creates_parent_login_and_siblings_are_linked(): void
    {
        $this->actingAs($this->admin)->post(route('parent_account.store', $this->ali), ['which' => '1'])
            ->assertSessionHas('parent_logins', fn ($ls) => ($l = $ls[0]) && $l['username'] === '0123456789' && $l['password'] === '456789');

        $parent = User::where('role', 'parent')->firstOrFail();
        $this->assertSame('Mdm Tan', $parent->name);
        $this->assertSame(['Abu', 'Ali'], $parent->children()->pluck('name')->all());

        // Creating it again from the brother's page does not make a second login.
        $this->actingAs($this->admin)->post(route('parent_account.store', $this->abu), ['which' => '1'])
            ->assertSessionHas('parent_logins', fn ($ls) => ($l = $ls[0]) && $l['password'] === null);
        $this->assertSame(1, User::where('role', 'parent')->count());

        $this->actingAs($this->admin)->get(route('student.show', $this->ali))->assertOk()->assertSee('0123456789');
    }

    public function test_parent_can_log_in_with_phone_and_new_password(): void
    {
        $parent = $this->parentLogin();
        $this->actingAs($this->admin)->post(route('parent_account.password', [$this->ali, $parent->id]))
            ->assertSessionHas('parent_logins', function ($ls) use (&$password) { $password = $ls[0]['password']; return true; });

        auth()->logout();
        $this->post(route('login'), ['username' => '0123456789', 'password' => $password]);
        $this->assertAuthenticatedAs($parent->fresh());
        $this->get(route('dashboard'))->assertRedirect(route('parent.home'));
    }

    public function test_parent_sees_own_children_only_and_no_staff_pages(): void
    {
        $parent = $this->parentLogin();
        OneToOneClass::create(['student_id' => $this->ali->id, 'teacher_id' => $this->teacher->id, 'subject' => 'Maths', 'day' => 3,
            'start_time' => '15:00', 'end_time' => '16:00', 'monthly_fee' => 100, 'commission_percent' => 30,
            'start_date' => now()->subMonth()->toDateString(), 'is_active' => true]);

        $this->actingAs($parent)->get(route('parent.home', ['child' => $this->ali->id]))->assertOk()
            ->assertSee('Ali')->assertSee('Abu')->assertDontSee('Other')->assertSee('Maths')->assertSee('My children');
        $this->actingAs($parent)->get(route('parent.home', ['child' => $this->other->id]))->assertOk()->assertDontSee('Other');

        foreach (['student.index', 'my_leave.index', 'my_salary.index', 'my_classes.index', 'one_to_one_timetable'] as $route) {
            $this->actingAs($parent)->get(route($route))->assertForbidden();
        }
        $this->actingAs($this->teacher)->get(route('parent.home'))->assertForbidden();
    }

    public function test_weekly_timetable_for_parent_and_admin(): void
    {
        $parent = $this->parentLogin();
        OneToOneClass::create(['student_id' => $this->ali->id, 'teacher_id' => $this->teacher->id, 'subject' => 'Maths', 'day' => 3,
            'start_time' => '15:00', 'end_time' => '16:00', 'monthly_fee' => 100, 'commission_percent' => 30,
            'start_date' => now()->subMonth()->toDateString(), 'is_active' => true]);

        $this->actingAs($parent)->get(route('parent.home', ['child' => $this->ali->id]))->assertOk()
            ->assertSee('Weekly timetable')->assertSee('Maths (1-to-1)');
        $this->actingAs($parent)->get(route('parent.timetable', $this->ali->id))->assertOk()->assertSee('Maths (1-to-1)')->assertSee('Print');
        // Abu has no 1-to-1 class: no empty timetable on his page.
        $this->actingAs($parent)->get(route('parent.home', ['child' => $this->abu->id]))->assertOk()->assertDontSee('Weekly timetable')->assertDontSee('#timetable');
        $this->actingAs($parent)->get(route('parent.timetable', $this->abu->id))->assertOk();
        $this->actingAs($parent)->get(route('parent.timetable', $this->other->id))->assertNotFound();

        $this->actingAs($this->admin)->get(route('student.timetable', $this->ali))->assertOk()->assertSee('Maths (1-to-1)');
    }

    public function test_parent_can_view_next_week_timetable(): void
    {
        $parent = $this->parentLogin();
        OneToOneClass::create(['student_id' => $this->ali->id, 'teacher_id' => $this->teacher->id, 'subject' => 'Maths', 'day' => 3,
            'start_time' => '15:00', 'end_time' => '16:00', 'monthly_fee' => 100, 'commission_percent' => 30,
            'start_date' => now()->subMonth()->toDateString(), 'is_active' => true]);
        $nextMonday = now()->startOfWeek()->addWeek();

        $this->actingAs($parent)->get(route('parent.home', ['child' => $this->ali->id, 'week' => $nextMonday->copy()->addDays(2)->toDateString()]))
            ->assertOk()->assertSee($nextMonday->format('d M'))->assertSee('Next week');
    }

    public function test_parent_applies_leave_and_lessons_go_to_make_up_list(): void
    {
        $parent = $this->parentLogin();
        $day = now()->addDays(3);
        $class = OneToOneClass::create(['student_id' => $this->ali->id, 'teacher_id' => $this->teacher->id, 'subject' => 'Maths', 'day' => $day->dayOfWeekIso,
            'start_time' => '15:00', 'end_time' => '16:00', 'monthly_fee' => 100, 'commission_percent' => 30,
            'start_date' => now()->subMonth()->toDateString(), 'is_active' => true]);

        $this->actingAs($parent)->post(route('parent.leave.store', $this->ali->id), [
            'start_date' => $day->toDateString(), 'end_date' => $day->toDateString(), 'reason' => 'Fever',
        ])->assertRedirect(route('parent.home', ['child' => $this->ali->id]).'#leave');

        $mark = ClassAttendance::where('attendable_id', $class->id)->firstOrFail();
        $this->assertSame('leave', $mark->status);
        $this->assertSame($day->toDateString(), $mark->date->toDateString());
        $this->assertSame($day->isWeekday() ? 1 : 0, DaycareAttendance::where('student_id', $this->ali->id)->where('status', 'leave')->count());

        // The admin sees it on the dashboard, and the lesson is on the make-up list.
        $this->actingAs($this->admin)->get(route('dashboard'))->assertSee(__('Make-up to arrange'))->assertSee(__('Student leave'))->assertSee('Ali');
        $this->actingAs($this->admin)->get(route('makeup.index'))->assertSee('Ali');
        $this->assertSame(1, MakeupLesson::where('one_to_one_class_id', $class->id)->count());

        // Cancelling before it starts removes the marks.
        $leave = StudentLeave::firstOrFail();
        $this->actingAs($parent)->delete(route('parent.leave.destroy', $leave->id))->assertRedirect();
        $this->assertSame(0, ClassAttendance::count());
        $this->assertSame(0, DaycareAttendance::count());
    }

    public function test_parent_chooses_leave_for_daycare_or_one_to_one_only(): void
    {
        $parent = $this->parentLogin();
        $day = now()->addDay();
        while (! $day->isWeekday()) $day->addDay();
        $class = OneToOneClass::create(['student_id' => $this->ali->id, 'teacher_id' => $this->teacher->id, 'subject' => 'Maths', 'day' => $day->dayOfWeekIso,
            'start_time' => '15:00', 'end_time' => '16:00', 'monthly_fee' => 100, 'commission_percent' => 30,
            'start_date' => now()->subMonth()->toDateString(), 'is_active' => true]);

        // Ali has daycare and a 1-to-1 class, so the form asks what the leave is for.
        $this->actingAs($parent)->get(route('parent.home', ['child' => $this->ali->id]))->assertOk()->assertSee('name="covers"', false);

        // Daycare only: the 1-to-1 lesson is left alone, and the teacher is not told.
        $this->actingAs($parent)->post(route('parent.leave.store', $this->ali->id), [
            'start_date' => $day->toDateString(), 'end_date' => $day->toDateString(), 'reason' => 'Trip', 'covers' => 'daycare',
        ])->assertRedirect();
        $this->assertSame('daycare', StudentLeave::firstOrFail()->covers);
        $this->assertSame(1, DaycareAttendance::where('student_id', $this->ali->id)->where('status', 'leave')->count());
        $this->assertSame(0, ClassAttendance::where('attendable_id', $class->id)->count());
        $this->assertSame(0, $this->teacher->fresh()->notifications->count());
        $this->actingAs($this->admin)->get(route('dashboard'))->assertSee('Daycare only');

        // Cancelling removes only the daycare mark.
        $this->actingAs($parent)->delete(route('parent.leave.destroy', StudentLeave::firstOrFail()->id))->assertRedirect();
        $this->assertSame(0, DaycareAttendance::count());

        // 1-to-1 only: the lesson is marked, daycare is left alone.
        $this->actingAs($parent)->post(route('parent.leave.store', $this->ali->id), [
            'start_date' => $day->toDateString(), 'end_date' => $day->toDateString(), 'reason' => 'Tuition clash', 'covers' => 'one_to_one',
        ])->assertRedirect();
        $this->assertSame('leave', ClassAttendance::where('attendable_id', $class->id)->firstOrFail()->status);
        $this->assertSame(0, DaycareAttendance::count());
        $this->assertSame(1, $this->teacher->fresh()->notifications->count());
    }

    public function test_parent_cannot_apply_leave_for_someone_elses_child_or_the_past(): void
    {
        $parent = $this->parentLogin();

        $this->actingAs($parent)->post(route('parent.leave.store', $this->other->id), [
            'start_date' => now()->toDateString(), 'end_date' => now()->toDateString(), 'reason' => 'x',
        ])->assertNotFound();

        $this->actingAs($parent)->post(route('parent.leave.store', $this->ali->id), [
            'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->toDateString(), 'reason' => 'x',
        ])->assertSessionHasErrors('start_date');
    }

    public function test_parent_is_told_about_bills_and_downloads_paid_receipts(): void
    {
        $parent = $this->parentLogin();
        $this->actingAs($this->admin);
        $month = \App\Models\AccountMonth::create(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $bill = \App\Models\Account::create(['student_id' => $this->ali->id, 'account_month_id' => $month->id, 'tuition' => 350, 'total' => 350]);
        $other = \App\Models\Account::create(['student_id' => $this->other->id, 'account_month_id' => $month->id, 'tuition' => 300, 'total' => 300, 'paid' => now()]);

        // Not marked Sent yet: the parent does not see the bill.
        $home = route('parent.home', ['child' => $this->ali->id]);
        $this->actingAs($parent)->get($home)->assertOk()->assertDontSee('RM 350.00');

        // Not paid yet: no receipt.
        $this->actingAs($parent)->post(route('parent.receipt', $bill->id))->assertNotFound();

        $this->actingAs($this->admin)->post(route('account_month.cell', $month), ['account_id' => $bill->id, 'field' => 'sent', 'value' => 'yes'])->assertOk();
        $this->actingAs($parent)->get($home)->assertSee('RM 350.00')->assertSee('Unpaid');
        // Paid without Sent ever ticked shows too.
        $bill->fresh()->update(['sent' => null, 'paid' => now()]);
        $this->actingAs($parent)->get($home)->assertSee('RM 350.00');
        $bill->fresh()->update(['sent' => now(), 'paid' => null]);
        $this->actingAs($this->admin)->post(route('account_month.cell', $month), ['account_id' => $bill->id, 'field' => 'paid', 'value' => 'yes'])->assertOk();
        $messages = $parent->fresh()->notifications->pluck('data.message');
        $this->assertTrue($messages->contains('Ali: bill for Dec 2026 is RM 350.00'));
        $this->assertTrue($messages->contains('Ali: payment for Dec 2026 received (RM 350.00). The receipt is ready.'));

        $this->actingAs($parent)->get(route('parent.home', ['child' => $this->ali->id]))->assertSee(route('parent.receipt', $bill->id));
        $this->actingAs($parent)->post(route('parent.receipt', $bill->id))->assertOk()
            ->assertJson(['student_name' => 'Ali', 'for' => 'Dec 2026', 'total' => 350])->assertJsonPath('item.0.item_name', 'Tuition Fees');
        $this->assertNotNull($bill->fresh()->receipt_no);
        // Someone else's child: not found.
        $this->actingAs($parent)->post(route('parent.receipt', $other->id))->assertNotFound();
    }

    public function test_teacher_sees_student_leave_and_parent_has_no_profile_link(): void
    {
        $parent = $this->parentLogin();
        $day = now()->addDays(2);
        OneToOneClass::create(['student_id' => $this->ali->id, 'teacher_id' => $this->teacher->id, 'subject' => 'Maths', 'day' => $day->dayOfWeekIso,
            'start_time' => '15:00', 'end_time' => '16:00', 'monthly_fee' => 100, 'commission_percent' => 30,
            'start_date' => now()->subMonth()->toDateString(), 'is_active' => true]);
        $this->actingAs($parent)->get(route('parent.home'))->assertDontSee(route('profile.edit'));

        $this->actingAs($parent)->post(route('parent.leave.store', $this->ali->id), [
            'start_date' => $day->toDateString(), 'end_date' => $day->toDateString(), 'reason' => 'Fever',
        ]);

        $this->assertStringContainsString('Ali is on leave', $this->teacher->fresh()->notifications->first()->data['message']);
        $this->assertStringContainsString('Ali is on leave', $this->admin->fresh()->notifications->first()->data['message']);
        $this->actingAs($this->teacher)->get(route('dashboard'))->assertSee('Student on leave')->assertSee('Fever');
    }

    public function test_super_admin_is_told_when_a_parent_applies_leave(): void
    {
        $parent = $this->parentLogin();
        $super = $this->user('superadmin');
        $super->forceFill(['branch_id' => null])->save();
        $day = now()->addDays(2);

        $this->actingAs($parent)->post(route('parent.leave.store', $this->ali->id), [
            'start_date' => $day->toDateString(), 'end_date' => $day->toDateString(), 'reason' => 'Fever',
        ]);

        $note = $super->fresh()->notifications->first();
        $this->assertNotNull($note);
        $this->assertSame(\App\Notifications\StudentLeaveApplied::class, $note->type);
        $this->assertStringContainsString('Ali is on leave', $note->data['message']);
    }

    public function test_student_details_show_leave_from_parents(): void
    {
        $this->actingAs($this->admin)->get(route('student.show', $this->ali))->assertSee('Leave from parents')->assertSee('No leave from parents.');

        $parent = $this->parentLogin();
        $day = now()->addDays(2);
        $this->actingAs($parent)->post(route('parent.leave.store', $this->ali->id), [
            'start_date' => $day->toDateString(), 'end_date' => $day->toDateString(), 'reason' => 'Dentist visit',
        ]);

        $this->actingAs($this->admin)->get(route('student.show', $this->ali))
            ->assertSeeInOrder(['Leave from parents', 'Dentist visit'])->assertSee($parent->name)->assertDontSee('No leave from parents.');
        $this->actingAs($this->admin)->get(route('student.show', $this->abu))->assertSee('No leave from parents.');
    }

    public function test_staff_phone_cannot_become_parent_login(): void
    {
        $this->teacher->update(['username' => '0198887777']);

        $this->actingAs($this->admin)->post(route('parent_account.store', $this->other), ['which' => '1'])
            ->assertSessionHas('error');
        $this->assertSame(0, User::where('role', 'parent')->count());
    }
}
