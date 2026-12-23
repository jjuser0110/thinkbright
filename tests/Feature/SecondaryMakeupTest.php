<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassAttendance;
use App\Models\LeaveApplication;
use App\Models\SecondaryClass;
use App\Models\SecondaryMakeup;
use App\Models\Student;
use App\Models\User;
use App\Support\Commission;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Secondary make-ups: teacher on leave / cancelled → the whole class (cover teacher, another day, or none);
 * a student absent / on leave → that student joins another class of the same subject and form with a free seat.
 */
class SecondaryMakeupTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    private User $admin;

    private User $amy;

    private User $ben;

    private SecondaryClass $class;

    private Student $ali;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-03 09:00'); // a Wednesday
        $this->branch = Branch::orderBy('id')->value('id');
        $this->admin = $this->user('admin', 'Admin');
        $this->amy = $this->user('teacher', 'Amy');
        $this->ben = $this->user('teacher', 'Ben');
        $this->class = $this->makeClass(['day' => 3, 'start_time' => '16:00']); // Maths Form 1, Wed 16:00 – 18:00, Amy
        $this->ali = $this->student('Ali');
        $this->ali->forceFill(['parent_name' => 'Mdm Tan', 'parent_contact' => '012-345 6789'])->save();
        $this->post("/secondary/{$this->class->id}/students", ['student_id' => $this->ali->id, 'start_date' => '2027-03-01'])->assertSessionHasNoErrors();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, string $name): User
    {
        $u = new User(['name' => $name, 'username' => $name.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $u->branch_id = $this->branch;
        $u->save();

        return $u;
    }

    private function student(string $name): Student
    {
        $s = new Student(['name' => $name, 'is_active' => 1]);
        $s->branch_id = $this->branch;
        $s->save();

        return $s;
    }

    private function makeClass(array $more): SecondaryClass
    {
        $this->actingAs($this->admin)->post('/secondary', $more + ['level' => 'form1', 'subject' => 'Maths', 'teacher_id' => $this->amy->id,
            'capacity' => 8, 'monthly_fee' => 160, 'commission_percent' => 50, 'start_date' => '2027-01-01'])->assertRedirect();

        return SecondaryClass::latest('id')->first();
    }

    private function amyOnLeave(string $date): void
    {
        LeaveApplication::create(['user_id' => $this->amy->id, 'type' => 'annual', 'start_date' => $date, 'end_date' => $date, 'days' => 1, 'reason' => 'Trip', 'status' => 'approved']);
    }

    public function test_teacher_leave_lists_the_whole_class_and_a_cover_teacher_teaches_and_earns_it(): void
    {
        $this->amyOnLeave('2027-03-03');
        $this->actingAs($this->admin)->get(route('makeup.index'))->assertOk()
            ->assertSee(__('Whole class (:n students)', ['n' => 1]))->assertSee(__('Teacher leave'))->assertSee(__('Secondary'));
        $m = SecondaryMakeup::firstOrFail();
        $this->assertNull($m->student_id);
        $this->assertSame('teacher_leave', $m->reason);

        // The class teacher on leave cannot cover.
        $this->get(route('makeup.secondary.edit', $m->id))->assertOk()->assertSee(__('Cover teacher, same time'));
        $this->get(route('dashboard'))->assertOk()->assertSeeInOrder([__('Make-up to arrange'), __('Today'), __('Teacher leave')])->assertSee(route('makeup.secondary.edit', $m->id), false);
        $this->put(route('makeup.secondary.update', $m->id), ['plan' => 'cover', 'teacher_id' => $this->amy->id])->assertSessionHasErrors('teacher_id');
        $this->put(route('makeup.secondary.update', $m->id), ['plan' => 'cover', 'teacher_id' => $this->ben->id])->assertSessionHasNoErrors();
        $this->assertSame('scheduled', $m->fresh()->status);

        // Ben sees it coming up, and on the day takes attendance; the commission is his.
        $this->actingAs($this->ben)->get(route('dashboard'))->assertOk()->assertSee('Maths')->assertSee(__('Cover'));
        Carbon::setTestNow('2027-03-03 18:30');
        $url = route('attendance.save', ['type' => 'secondary', 'id' => $this->class->id, 'date' => '2027-03-03']);
        $this->post($url, ['status' => [$this->ali->id => 'present']])->assertRedirect();
        $lines = Commission::completedLessons(2027, 3)->where('date', '2027-03-03');
        $this->assertSame([$this->ben->id], $lines->pluck('teacher_id')->unique()->values()->all());
        $this->assertSame('cover', $lines->first()['kind']);
        $this->assertEquals(20.0, $lines->sum('commission')); // RM160 / 4 x 50%

        // Admin dashboard shows the cover on the leave card.
        $this->amyOnLeave('2027-03-03');
        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()->assertDontSee(route('makeup.secondary.edit', $m->id), false);
    }

    public function test_whole_class_on_another_day_is_taught_and_paid_on_that_day(): void
    {
        ClassAttendance::create(['attendable_type' => SecondaryClass::class, 'attendable_id' => $this->class->id, 'date' => '2027-03-03',
            'student_id' => $this->ali->id, 'status' => 'cancelled']);
        $this->actingAs($this->admin)->get(route('makeup.index'))->assertOk()->assertSee(__('Cancelled'));
        $m = SecondaryMakeup::firstOrFail();
        $this->assertNull($m->student_id);
        $this->assertSame('lesson_cancelled', $m->reason);

        // Not on one of the class's own days.
        $this->put(route('makeup.secondary.update', $m->id), ['plan' => 'makeup', 'teacher_id' => $this->amy->id, 'makeup_date' => '2027-03-03', 'start_time' => '10:00'])
            ->assertSessionHasErrors('makeup_date');
        $this->put(route('makeup.secondary.update', $m->id), ['plan' => 'makeup', 'teacher_id' => $this->amy->id, 'makeup_date' => '2027-03-06', 'start_time' => '10:00'])
            ->assertSessionHasNoErrors();
        $this->assertSame('12:00', substr($m->fresh()->end_time, 0, 5));

        Carbon::setTestNow('2027-03-06 13:00');
        $this->actingAs($this->amy)->get(route('attendance.take', ['type' => 'secondary', 'id' => $this->class->id, 'date' => '2027-03-06']))->assertOk()->assertSee('Ali');
        $this->post(route('attendance.save', ['type' => 'secondary', 'id' => $this->class->id, 'date' => '2027-03-06']), ['status' => [$this->ali->id => 'present']])->assertRedirect();
        $line = Commission::completedLessons(2027, 3)->firstWhere('date', '2027-03-06');
        $this->assertSame('makeup', $line['kind']);
        $this->assertSame($this->amy->id, $line['teacher_id']);
        // A day with no lesson and no make-up still has no attendance page.
        $this->get(route('attendance.take', ['type' => 'secondary', 'id' => $this->class->id, 'date' => '2027-03-05']))->assertNotFound();
    }

    public function test_absent_student_joins_another_class_of_the_same_subject_and_form_with_a_free_seat(): void
    {
        $friday = $this->makeClass(['day' => 5, 'start_time' => '16:00', 'teacher_id' => $this->ben->id]);
        $full = $this->makeClass(['day' => 4, 'start_time' => '16:00', 'capacity' => 1, 'teacher_id' => $this->ben->id]);
        $this->post("/secondary/{$full->id}/students", ['student_id' => $this->student('Bob')->id, 'start_date' => '2027-03-01'])->assertSessionHasNoErrors();
        $this->makeClass(['day' => 2, 'subject' => 'Science']); // another subject: not offered
        ClassAttendance::create(['attendable_type' => SecondaryClass::class, 'attendable_id' => $this->class->id, 'date' => '2027-03-03',
            'student_id' => $this->ali->id, 'status' => 'absent']);

        $this->get(route('makeup.index', ['type' => 'secondary']))->assertOk()->assertSee('Ali')->assertSee(__('Absent'));
        $m = SecondaryMakeup::firstOrFail();
        $this->assertSame($this->ali->id, $m->student_id);
        $this->get(route('makeup.secondary.edit', $m->id))->assertOk()
            ->assertSee('value="'.$friday->id.'|2027-03-05"', false)->assertSee(__('Full'))->assertDontSee('Science');

        $this->put(route('makeup.secondary.update', $m->id), ['plan' => 'join', 'join' => $full->id.'|2027-03-04'])->assertSessionHasErrors('join');
        $this->put(route('makeup.secondary.update', $m->id), ['plan' => 'join', 'join' => $friday->id.'|2027-03-05'])->assertSessionHasNoErrors();

        // Ali is on Friday's list that day (tagged Make-up), and Ben is paid for him.
        Carbon::setTestNow('2027-03-05 18:30');
        $this->actingAs($this->ben)->get(route('attendance.take', ['type' => 'secondary', 'id' => $friday->id, 'date' => '2027-03-05']))->assertOk()
            ->assertSeeInOrder(['Ali', __('Make-up')]);
        $this->post(route('attendance.save', ['type' => 'secondary', 'id' => $friday->id, 'date' => '2027-03-05']), ['status' => [$this->ali->id => 'present']])->assertRedirect();
        $this->assertSame($this->ben->id, Commission::completedLessons(2027, 3)->firstWhere('date', '2027-03-05')['teacher_id']);
        // He takes the seat: the class has one less free that day.
        $this->assertSame(7, SecondaryMakeup::freeSeats($friday, Carbon::parse('2027-03-05')));
    }

    public function test_parent_leave_marks_secondary_lessons_tells_the_teacher_and_shows_on_both_tabs(): void
    {
        $this->actingAs($this->admin)->post(route('parent_account.store', $this->ali), ['which' => '1']);
        $parent = User::where('role', 'parent')->firstOrFail();
        $parent->forceFill(['must_change_password' => false])->save();

        $this->actingAs($parent)->post(route('parent.leave.store', $this->ali->id), ['start_date' => '2027-03-10', 'end_date' => '2027-03-11', 'reason' => 'Fever'])
            ->assertRedirect();
        $mark = ClassAttendance::where('attendable_type', SecondaryClass::class)->where('student_id', $this->ali->id)->firstOrFail();
        $this->assertSame(['leave', '2027-03-10'], [$mark->status, $mark->date->toDateString()]);
        $this->assertSame(1, $this->amy->notifications()->count());

        $this->actingAs($this->admin)->get(route('makeup.index', ['reason' => 'student_leave']))->assertOk()->assertSee('Ali')->assertSee(__('Student leave'));
        $leave = \App\Models\StudentLeave::firstOrFail();
        $m = SecondaryMakeup::firstOrFail();
        $this->assertSame('student_leave', $m->reason);
        $this->get(route('makeup.index', ['leave' => $leave->id, 'status' => 'all']))->assertOk()
            ->assertSee(__('Student leave'))->assertSee(route('makeup.secondary.edit', $m->id), false);
        $this->get(route('dashboard'))->assertOk()->assertSee(route('makeup.secondary.edit', $m->id), false)->assertSee(__('Student leave'));

        $this->put(route('makeup.secondary.update', $m->id), ['plan' => 'none'])->assertSessionHasNoErrors();
        $this->get(route('dashboard'))->assertDontSee(route('makeup.secondary.edit', $m->id), false);
        $this->get(route('makeup.index', ['reason' => 'teacher_leave', 'status' => 'all']))->assertOk()->assertDontSee(route('makeup.secondary.edit', $m->id), false);
    }

    public function test_by_attendance_secondary_charges_each_lesson_of_the_month(): void
    {
        \App\Models\Setting::set('bill_by_attendance', 1);
        // March 2027 has 5 Wednesdays: RM160 / 4 = RM40 x 5 = RM200; April has 4.
        $this->assertEquals([200.0, 160.0], [$this->ali->monthlyCharges(2027, 3)['secondary'], $this->ali->monthlyCharges(2027, 4)['secondary']]);
        $line = \App\Support\FeeBreakdown::for($this->ali, 2027, 3)['secondary'][0];
        $this->assertSame([40.0, 5, 200.0], [$line['price'], $line['lessons'], $line['amount']]);

        // Joining on 15 March: 17, 24 and 31 March = RM120.
        $bob = $this->student('Bob');
        $this->post("/secondary/{$this->class->id}/students", ['student_id' => $bob->id, 'start_date' => '2027-03-15'])->assertSessionHasNoErrors();
        $this->assertEquals(120.0, $bob->monthlyCharges(2027, 3)['secondary']);
    }

    public function test_whole_class_no_make_up_skips_a_students_bill_paid_before(): void
    {
        $bob = $this->student('Bob');
        $this->post("/secondary/{$this->class->id}/students", ['student_id' => $bob->id, 'start_date' => '2027-03-01'])->assertSessionHasNoErrors();
        // Bob paid April in advance; Ali did not.
        $april = \App\Models\AccountMonth::create(['month' => '04', 'year' => '2027', 'is_active' => 1]);
        \App\Models\Account::create(['student_id' => $bob->id, 'account_month_id' => $april->id, 'secondary' => 160, 'total' => 160, 'paid' => now()]);

        Carbon::setTestNow('2027-03-03 19:00');
        ClassAttendance::create(['attendable_type' => SecondaryClass::class, 'attendable_id' => $this->class->id, 'date' => '2027-03-03',
            'student_id' => $this->ali->id, 'status' => 'cancelled']);
        $this->get(route('makeup.index'));
        $whole = SecondaryMakeup::whereNull('student_id')->firstOrFail();
        $this->put(route('makeup.secondary.update', $whole->id), ['plan' => 'none'])->assertSessionHasNoErrors();

        $this->assertEquals(120.0, $this->ali->monthlyCharges(2027, 4)['secondary']);
        $this->assertEquals([160.0, 120.0], [$bob->monthlyCharges(2027, 4)['secondary'], $bob->monthlyCharges(2027, 5)['secondary']]);
        $this->assertEquals(160.0, $this->ali->monthlyCharges(2027, 5)['secondary']); // once only
    }

    public function test_no_make_up_comes_off_next_months_bill_once_and_goes_back_when_changed(): void
    {
        $bob = $this->student('Bob');
        $this->post("/secondary/{$this->class->id}/students", ['student_id' => $bob->id, 'start_date' => '2027-03-01'])->assertSessionHasNoErrors();
        $this->assertEquals(160.0, $this->ali->monthlyCharges(2027, 4)['secondary']);

        // Whole class cancelled, no make-up: every student gets RM40 off April.
        ClassAttendance::create(['attendable_type' => SecondaryClass::class, 'attendable_id' => $this->class->id, 'date' => '2027-03-03',
            'student_id' => $this->ali->id, 'status' => 'cancelled']);
        $this->get(route('makeup.index'));
        $whole = SecondaryMakeup::whereNull('student_id')->firstOrFail();
        $this->put(route('makeup.secondary.update', $whole->id), ['plan' => 'none'])->assertSessionHasNoErrors();
        $this->assertSame(['2027-04', '40.00'], [$whole->fresh()->apply_month, $whole->fresh()->deduct_amount]);
        $this->assertEquals(120.0, $this->ali->monthlyCharges(2027, 4)['secondary']);
        $this->assertEquals(120.0, $bob->monthlyCharges(2027, 4)['secondary']);
        $this->assertEquals(160.0, $this->ali->monthlyCharges(2027, 3)['secondary']);
        $this->get(route('makeup.index', ['status' => 'skipped']))->assertSee(__('Deduct RM:amount from :month bill', ['amount' => '40.00', 'month' => '2027-04']));

        // Bob also absent next week, no make-up: only Bob, and only once per lesson.
        ClassAttendance::create(['attendable_type' => SecondaryClass::class, 'attendable_id' => $this->class->id, 'date' => '2027-03-10',
            'student_id' => $bob->id, 'status' => 'absent']);
        Carbon::setTestNow('2027-03-10 19:00');
        $this->get(route('makeup.index'));
        $own = SecondaryMakeup::where('student_id', $bob->id)->firstOrFail();
        $this->put(route('makeup.secondary.update', $own->id), ['plan' => 'none'])->assertSessionHasNoErrors();
        $this->assertEquals(80.0, $bob->monthlyCharges(2027, 4)['secondary']);
        $this->assertEquals(120.0, $this->ali->monthlyCharges(2027, 4)['secondary']);
        $this->assertCount(2, SecondaryMakeup::deductionsFor($bob->id, 2027, 4));

        // Changed to a cover teacher before billing: the deduction goes away.
        $this->put(route('makeup.secondary.update', $whole->id), ['plan' => 'cover', 'teacher_id' => $this->ben->id])->assertSessionHasNoErrors();
        $this->assertNull($whole->fresh()->deduct_amount);
        $this->assertEquals(160.0, $this->ali->monthlyCharges(2027, 4)['secondary']);
    }

    public function test_teachers_cannot_open_secondary_make_ups(): void
    {
        $this->amyOnLeave('2027-03-03');
        $this->actingAs($this->admin)->get(route('makeup.index'));
        $m = SecondaryMakeup::firstOrFail();
        $this->actingAs($this->ben)->get(route('makeup.secondary.edit', $m->id))->assertForbidden();
    }
}
