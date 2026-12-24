<?php

namespace Tests\Feature;

use App\Http\Controllers\ReceiptController;
use App\Models\Branch;
use App\Models\DaycareAttendance;
use App\Models\Driver;
use App\Models\LeaveApplication;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use App\Models\Payment;
use App\Models\SecondaryClass;
use App\Models\SecondaryEnrolment;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Models\StudentResult;
use App\Models\TransportAssignment;
use App\Models\User;
use App\Support\Commission;
use App\Support\TeacherBusy;
use App\Support\TransportList;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Everyday steps that used to give an odd result: leave, make-ups, pickups, receipts, expenses. */
class LogicFixesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $admin;

    private User $amy;

    private User $ben;

    private Student $ali;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 10:00'); // a Wednesday
        $this->branch = Branch::orderBy('id')->first();
        $this->admin = $this->user('admin', 'Admin');
        $this->amy = $this->user('teacher', 'Amy');
        $this->ben = $this->user('teacher', 'Ben');
        $this->ali = new Student(['name' => 'Ali', 'is_active' => 1]);
        $this->ali->forceFill(['branch_id' => $this->branch->id, 'transport' => 1])->save();
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, string $name): User
    {
        $u = new User(['name' => $name, 'username' => $name.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x', 'no_of_annual_leave' => 14]);
        $u->branch_id = $this->branch->id;
        $u->save();

        return $u;
    }

    private function lesson(array $more = []): OneToOneClass
    {
        return OneToOneClass::create($more + ['student_id' => $this->ali->id, 'teacher_id' => $this->amy->id, 'subject' => 'Maths', 'day' => 1, 'start_time' => '15:00', 'end_time' => '16:00',
            'monthly_fee' => 220, 'commission_percent' => 50, 'start_date' => '2026-10-01', 'is_active' => true]);
    }

    private function secondaryClass(User $teacher, int $day = 1): SecondaryClass
    {
        $class = SecondaryClass::create(['teacher_id' => $teacher->id, 'subject' => 'BM', 'day' => $day, 'start_time' => '15:00', 'end_time' => '17:00', 'monthly_fee' => 160,
            'commission_percent' => 50, 'start_date' => '2026-10-01', 'is_active' => true, 'level' => 'form1', 'capacity' => 8]);
        SecondaryEnrolment::create(['secondary_class_id' => $class->id, 'student_id' => $this->ali->id, 'start_date' => '2026-10-01']);

        return $class;
    }

    private function approvedLeave(string $date): LeaveApplication
    {
        return LeaveApplication::create(['user_id' => $this->amy->id, 'type' => 'annual', 'start_date' => $date, 'end_date' => $date, 'days' => 1, 'status' => 'approved']);
    }

    public function test_admin_cancels_an_approved_leave_and_the_days_come_back(): void
    {
        $this->lesson();
        $leave = $this->approvedLeave('2026-12-28');
        $before = $this->amy->leaveBalance('annual');
        MakeupLesson::sync();
        $this->assertSame(1, MakeupLesson::count());

        $this->get(route('leave.index', ['status' => 'approved']))->assertOk()->assertSee(route('leave.cancel', $leave));
        $this->actingAs($this->amy)->post(route('leave.cancel', $leave))->assertForbidden();
        $this->actingAs($this->admin)->post(route('leave.cancel', $leave))->assertSessionHas('success')->assertSessionMissing('error');
        $this->assertSame('cancelled', $leave->fresh()->status);
        $this->assertEquals($before + 1, $this->amy->fresh()->leaveBalance('annual'));
        $this->assertSame(0, MakeupLesson::count());
        $this->assertStringContainsString('was cancelled by the admin', $this->amy->notifications()->first()->data['message']);

        // A lesson already arranged stays, and the admin is told.
        $leave = $this->approvedLeave('2026-12-28');
        MakeupLesson::sync();
        $this->put(route('makeup.update', MakeupLesson::sole()), ['plan' => 'cover', 'teacher_id' => $this->ben->id]);
        $this->post(route('leave.cancel', $leave))->assertSessionHas('warning');
        $this->assertSame(1, MakeupLesson::count());
        $this->post(route('leave.cancel', $leave))->assertSessionHas('error');
    }

    public function test_a_half_day_only_takes_the_lessons_of_that_half(): void
    {
        $this->lesson(['start_time' => '09:00', 'end_time' => '10:00']);
        $late = $this->lesson(['start_time' => '17:00', 'end_time' => '18:00']);
        $ask = ['type' => 'annual', 'start_date' => '2026-12-28', 'end_date' => '2026-12-28', 'half_day' => 1];
        $this->actingAs($this->amy)->get(route('my_leave.index'))->assertOk()->assertSee('Afternoon (from 1 pm)');
        $this->post(route('my_leave.store'), $ask)->assertSessionHasErrors('half');
        $this->post(route('my_leave.store'), $ask + ['half' => 'pm'])->assertSessionHasNoErrors();
        $leave = LeaveApplication::sole();
        $this->assertSame([0.5, 'pm'], [(float) $leave->days, $leave->half]);

        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()->assertSee('1 1-to-1 lesson(s) affected');
        $this->post(route('leave.approve', $leave));
        MakeupLesson::sync();
        $this->assertSame([$late->id], MakeupLesson::pluck('one_to_one_class_id')->all());
        $this->assertArrayNotHasKey($this->amy->id, TeacherBusy::at('2026-12-28', '11:00', '12:00'));
        $this->assertArrayHasKey($this->amy->id, TeacherBusy::at('2026-12-28', '14:00', '15:00'));
    }

    public function test_leave_on_a_weekend_with_a_class(): void
    {
        $this->lesson(['day' => 6]);
        $ask = fn (string $from, string $to) => $this->post(route('my_leave.store'), ['type' => 'annual', 'start_date' => $from, 'end_date' => $to]);
        $this->actingAs($this->ben);
        $ask('2026-12-26', '2026-12-26')->assertSessionHasErrors('end_date');
        $this->actingAs($this->amy);
        $ask('2026-12-27', '2026-12-27')->assertSessionHasErrors('end_date'); // Sunday: no class
        $ask('2026-12-25', '2026-12-27')->assertSessionHasNoErrors();         // Friday, and Saturday with a class
        $this->assertSame(2.0, (float) LeaveApplication::sole()->days);
    }

    public function test_cancelling_one_of_two_overlapping_student_leaves_keeps_the_other(): void
    {
        $this->ali->forceFill(['daycare' => 1])->save();
        $leaves = collect([['2027-01-04', '2027-01-06'], ['2027-01-05', '2027-01-08']])->map(function ($d) {
            $leave = StudentLeave::create(['student_id' => $this->ali->id, 'start_date' => $d[0], 'end_date' => $d[1], 'reason' => 'Trip', 'applied_by' => $this->admin->id]);
            $leave->markAttendance();

            return $leave;
        });
        $leaves[1]->unmarkAttendance();
        $leaves[1]->delete();
        $this->assertSame(['2027-01-04', '2027-01-05', '2027-01-06'], DaycareAttendance::orderBy('date')->get()->map(fn ($a) => $a->date->toDateString())->all());
    }

    public function test_marking_a_make_up_done_pays_the_teacher(): void
    {
        $this->lesson();
        $this->approvedLeave('2026-12-21');
        MakeupLesson::sync();
        $lesson = MakeupLesson::sole();
        $plan = fn (string $date) => $this->put(route('makeup.update', $lesson), ['plan' => 'makeup', 'teacher_id' => $this->ben->id, 'makeup_date' => $date, 'start_time' => '10:00', 'end_time' => '11:00'])->assertSessionHasNoErrors();
        $paid = fn () => Commission::forTeacher($this->ben, 2026, 12)['teaching'];

        $plan('2026-12-30');
        $this->post(route('makeup.done', $lesson))->assertSessionHas('error'); // not yet
        $plan('2026-12-22');
        $this->get(route('makeup.index', ['status' => 'scheduled']))->assertOk()->assertSee('Did not come');
        $this->post(route('makeup.done', $lesson));
        $this->assertSame(27.5, $paid());
        $this->post(route('makeup.done', $lesson)); // undo
        $this->assertSame(['scheduled', 0.0], [$lesson->fresh()->status, $paid()]);
    }

    public function test_pickup_list_leaves_out_students_who_are_away_and_follows_the_assignment(): void
    {
        $driver = Driver::create(['name' => 'Uncle Lim']);
        TransportAssignment::create(['student_id' => $this->ali->id, 'period' => 'pm', 'driver_id' => $driver->id, 'days' => [1, 2, 3, 4, 5]]);
        $this->assertCount(1, TransportList::active(today()));

        $mark = DaycareAttendance::create(['student_id' => $this->ali->id, 'date' => today()->toDateString(), 'status' => 'absent', 'marked_by' => $this->admin->id]);
        $this->assertCount(0, TransportList::active(today()));
        $this->get(route('transport.daily'))->assertOk()->assertSee('Ali')->assertSee('Absent');
        $mark->delete();

        $this->ali->forceFill(['transport' => 0])->save();
        $this->assertCount(1, TransportList::active(today())); // Transport not ticked: the assignment still counts
    }

    public function test_secondary_teacher_sees_results_and_is_shown_busy(): void
    {
        $class = $this->secondaryClass($this->ben);
        $this->assertSame([$this->ali->id], StudentResult::studentsFor($this->ben)->pluck('id')->all());
        $this->assertSame([], StudentResult::studentsFor($this->amy)->pluck('id')->all());

        $this->assertArrayHasKey($this->ben->id, TeacherBusy::at('2026-12-21', '16:00', '17:00'));
        $this->assertArrayNotHasKey($this->ben->id, TeacherBusy::at('2026-12-21', '17:00', '18:00'));
        $class->update(['end_date' => '2026-12-14']);
        $this->assertSame([], TeacherBusy::at('2026-12-21', '16:00', '17:00'));
    }

    public function test_a_class_that_met_this_month_is_ended_not_switched_off(): void
    {
        $class = $this->lesson();
        $form = ['student_id' => $this->ali->id, 'teacher_id' => $this->amy->id, 'subject' => 'Maths', 'day' => 1, 'start_time' => '15:00', 'end_time' => '16:00', 'monthly_fee' => 220, 'commission_percent' => 50, 'start_date' => '2026-10-01'];
        $this->put(route('one_to_one.update', $class), $form)->assertSessionHasErrors('is_active');
        $this->assertTrue($class->fresh()->is_active);
        $this->put(route('one_to_one.update', $class), $form + ['is_active' => 1, 'end_date' => '2026-12-23'])->assertSessionHasNoErrors();

        $new = $this->lesson(['start_date' => '2027-01-01']);
        $this->put(route('one_to_one.update', $new), ['start_date' => '2027-01-01'] + $form)->assertSessionHasNoErrors();
        $this->assertFalse($new->fresh()->is_active);

        $group = $this->secondaryClass($this->ben);
        $this->put(route('secondary.update', $group), ['level' => 'form1', 'subject' => 'BM', 'teacher_id' => $this->ben->id, 'day' => 1, 'start_time' => '15:00', 'capacity' => 8,
            'monthly_fee' => 160, 'commission_percent' => 50, 'start_date' => '2026-10-01', 'is_active' => 0, 'confirm_clash' => 1])->assertSessionHasErrors('is_active');
    }

    public function test_receipt_amount_in_words(): void
    {
        $this->assertSame('RINGGIT MALAYSIA FOUR HUNDRED SEVENTY AND CENTS FORTY ONLY', ReceiptController::inWords(350.1 + 120.2 + 0.1));
        $this->assertSame('RINGGIT MALAYSIA THREE HUNDRED FIFTY ONLY', ReceiptController::inWords(350));
    }

    public function test_an_expense_needs_its_month_title_and_amount(): void
    {
        $this->post(route('payment.store'), ['description' => 'x'])->assertSessionHasErrors(['month_year', 'title', 'amount']);
        $this->assertSame(0, Payment::count());
        $this->get(route('payment.create'))->assertOk();
    }
}
