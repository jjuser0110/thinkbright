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

    public function test_a_joined_lesson_that_is_covered_moved_or_cancelled(): void
    {
        $friday = $this->makeClass(['day' => 5, 'start_time' => '16:00', 'teacher_id' => $this->ben->id]);
        $bob = $this->student('Bob');
        $this->post("/secondary/{$friday->id}/students", ['student_id' => $bob->id, 'start_date' => '2027-03-01']);
        ClassAttendance::create(['attendable_type' => SecondaryClass::class, 'attendable_id' => $this->class->id, 'date' => '2027-03-03', 'student_id' => $this->ali->id, 'status' => 'absent']);
        $this->get(route('makeup.index'));
        $ali = SecondaryMakeup::whereNotNull('student_id')->sole();
        $join = fn (string $date) => $this->put(route('makeup.secondary.update', $ali->id), ['plan' => 'join', 'join' => $friday->id.'|'.$date]);
        $join('2027-03-12')->assertSessionHasNoErrors();

        // Ben is on leave on 12 March: Amy covers, then the lesson is moved instead.
        LeaveApplication::forceCreate(['user_id' => $this->ben->id, 'type' => 'annual', 'start_date' => '2027-03-12', 'end_date' => '2027-03-12', 'days' => 1, 'status' => 'approved', 'branch_id' => $this->branch]);
        $this->get(route('makeup.index'));
        $class = SecondaryMakeup::whereNull('student_id')->sole();
        $this->put(route('makeup.secondary.update', $class->id), ['plan' => 'cover', 'teacher_id' => $this->amy->id])->assertSessionHasNoErrors()->assertSessionMissing('warning');
        $this->assertSame(['scheduled', $this->amy->id], [$ali->fresh()->status, $ali->fresh()->teacher_id]);
        $this->put(route('makeup.secondary.update', $class->id), ['plan' => 'makeup', 'teacher_id' => $this->ben->id, 'makeup_date' => '2027-03-13', 'start_time' => '10:00'])
            ->assertSessionHasNoErrors()->assertSessionHas('warning');
        $this->assertSame(['waiting', null], [$ali->fresh()->status, $ali->fresh()->plan]);
        $this->assertStringContainsString('moved or cancelled', $ali->fresh()->note);
        $this->get(route('makeup.secondary.edit', $ali->id))->assertOk()->assertDontSee($friday->id.'|2027-03-12')->assertSee($friday->id.'|2027-03-19');
        $join('2027-03-12')->assertSessionHasErrors('join');

        // Marked Cancelled on the day itself: back again, with no second missed lesson. A student who was there stays.
        $join('2027-03-05')->assertSessionHasNoErrors();
        Carbon::setTestNow('2027-03-05 18:30');
        $save = fn (string $status) => $this->post(route('attendance.save', ['type' => 'secondary', 'id' => $friday->id, 'date' => '2027-03-05']), ['status' => [$bob->id => 'cancelled', $this->ali->id => $status]]);
        $save('present')->assertSessionMissing('warning');
        $this->assertSame('scheduled', $ali->fresh()->status);
        $save('cancelled')->assertSessionHas('warning');
        $this->assertSame('waiting', $ali->fresh()->status);
        $this->assertSame(1, ClassAttendance::where('student_id', $this->ali->id)->count());
        $this->get(route('makeup.index'))->assertOk();
        $this->assertSame('waiting', $ali->fresh()->status); // still listed to arrange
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

    public function test_a_paid_bill_keeps_the_whole_class_deductions_it_took(): void
    {
        $bob = $this->student('Bob');
        $this->post("/secondary/{$this->class->id}/students", ['student_id' => $bob->id, 'start_date' => '2027-03-01'])->assertSessionHasNoErrors();
        $april = \App\Models\AccountMonth::create(['month' => '04', 'year' => '2027', 'is_active' => 1]);
        $bobs = \App\Models\Account::create(['student_id' => $bob->id, 'account_month_id' => $april->id, 'secondary' => 160, 'total' => 160, 'paid' => now()]);
        $alis = \App\Models\Account::create(['student_id' => $this->ali->id, 'account_month_id' => $april->id, 'secondary' => 160, 'total' => 160]);

        Carbon::setTestNow('2027-03-03 19:00');
        ClassAttendance::create(['attendable_type' => SecondaryClass::class, 'attendable_id' => $this->class->id, 'date' => '2027-03-03',
            'student_id' => $this->ali->id, 'status' => 'cancelled']);
        $this->get(route('makeup.index'));
        $whole = SecondaryMakeup::whereNull('student_id')->firstOrFail();
        $this->put(route('makeup.secondary.update', $whole->id), ['plan' => 'none'])->assertSessionHasNoErrors();
        $charge = fn (Student $s, int $month) => (float) $s->monthlyCharges(2027, $month)['secondary'];

        // Bob had paid April before: his RM40 goes on May, also after the paid April bill is changed.
        Carbon::setTestNow('2027-03-05 10:00');
        $bobs->fresh()->update(['remarks' => 'Paid by father']);
        $this->assertSame([160.0, 120.0], [$charge($bob, 4), $charge($bob, 5)]);

        // Ali pays April with the RM40 off; changing the decision's note later does not take it off May too.
        $alis->fresh()->update(['secondary' => 120, 'total' => 120, 'paid' => now()]);
        Carbon::setTestNow('2027-03-06 10:00');
        $this->put(route('makeup.secondary.update', $whole->id), ['plan' => 'none', 'note' => 'Public holiday'])->assertSessionHasNoErrors();
        $this->assertSame([120.0, 160.0], [$charge($this->ali, 4), $charge($this->ali, 5)]);
        $this->assertSame([160.0, 120.0], [$charge($bob, 4), $charge($bob, 5)]);

        // Marked not paid again: April takes it again when it is worked out.
        $bobs->fresh()->update(['paid' => null]);
        $this->assertSame([120.0, 160.0], [$charge($bob, 4), $charge($bob, 5)]);
    }

    public function test_parent_cancelling_leave_cancels_what_was_arranged_for_it(): void
    {
        $this->actingAs($this->admin)->post(route('parent_account.store', $this->ali), ['which' => '1']);
        $parent = User::where('role', 'parent')->firstOrFail();
        $parent->forceFill(['must_change_password' => false])->save();
        $lesson = fn (int $day, string $time) => \App\Models\OneToOneClass::create(['student_id' => $this->ali->id, 'teacher_id' => $this->amy->id, 'subject' => 'BM'.$day, 'day' => $day,
            'start_time' => $time, 'end_time' => '15:00', 'monthly_fee' => 200, 'commission_percent' => 50, 'start_date' => '2027-01-01', 'is_active' => true]);
        $taught = $lesson(3, '14:00');
        $later = $lesson(4, '14:00');
        $leave = function (string $from, string $to) use ($parent) {
            $this->actingAs($parent)->post(route('parent.leave.store', $this->ali->id), ['start_date' => $from, 'end_date' => $to, 'reason' => 'Trip'])->assertSessionHasNoErrors();
            $this->actingAs($this->admin)->get(route('makeup.index'));

            return \App\Models\StudentLeave::latest('id')->first();
        };
        $first = $leave('2027-03-10', '2027-03-11');   // Wed: BM3 and secondary Maths, Thu: BM4
        $m = fn ($class) => \App\Models\MakeupLesson::where('one_to_one_class_id', $class->id)->first();
        $this->put(route('makeup.update', $m($taught)), ['plan' => 'makeup', 'makeup_date' => '2027-03-05', 'start_time' => '10:00', 'end_time' => '11:00', 'teacher_id' => $this->ben->id])->assertSessionHasNoErrors();
        $this->put(route('makeup.update', $m($later)), ['plan' => 'makeup', 'makeup_date' => '2027-03-13', 'start_time' => '10:00', 'end_time' => '11:00', 'teacher_id' => $this->ben->id])->assertSessionHasNoErrors();
        $this->put(route('makeup.secondary.update', SecondaryMakeup::firstOrFail()->id), ['plan' => 'none'])->assertSessionHasNoErrors();
        $this->assertEquals(120.0, $this->ali->monthlyCharges(2027, 4)['secondary']);

        // Cancelled on 6 March: the make-up of 5 March was taught and stays; the coming one and the deduction go.
        Carbon::setTestNow('2027-03-06 09:00');
        $m($taught)->update(['status' => 'done', 'attendance' => 'present']);
        $this->actingAs($parent)->delete(route('parent.leave.destroy', $first->id))->assertRedirect();
        $this->assertSame('done', $m($taught)?->status);
        $this->assertNull($m($later));
        $this->assertSame(0, SecondaryMakeup::count());
        $this->assertEquals(160.0, $this->ali->monthlyCharges(2027, 4)['secondary']);
        $told = fn (User $u) => \App\Support\NotificationText::render($u->notifications()->where('type', \App\Notifications\StudentLeaveCancelled::class)->get()->last()?->data ?? ['message' => '']);
        $this->assertStringContainsString('2 make-up(s) or deduction(s) cancelled, 1 already taught or deducted', $told($this->admin));
        $this->assertStringContainsString('Ali', $told($this->ben));

        // A deduction on a bill already paid stays too. A day another leave also covers keeps its plan.
        $second = $leave('2027-03-17', '2027-03-18');
        // (Two leaves on one day can not be asked for any more; there are some from before.)
        \App\Models\StudentLeave::create(['student_id' => $this->ali->id, 'start_date' => '2027-03-18', 'end_date' => '2027-03-18', 'reason' => 'Trip', 'applied_by' => $parent->id]);
        $this->put(route('makeup.secondary.update', SecondaryMakeup::firstOrFail()->id), ['plan' => 'none'])->assertSessionHasNoErrors();
        $this->put(route('makeup.update', $m($later)), ['plan' => 'none'])->assertSessionHasNoErrors();
        $april = \App\Models\AccountMonth::create(['month' => '04', 'year' => '2027', 'is_active' => 1]);
        \App\Models\Account::create(['student_id' => $this->ali->id, 'account_month_id' => $april->id, 'secondary' => 120, 'total' => 120, 'paid' => now()]);
        $this->actingAs($parent)->delete(route('parent.leave.destroy', $second->id))->assertRedirect();
        $this->assertSame('none', SecondaryMakeup::firstOrFail()->plan);
        $this->assertSame('none', $m($later)?->plan);
        $this->assertStringContainsString('1 already taught or deducted', $told($this->admin));
    }

    public function test_a_students_timetable_shows_covers_moved_cancelled_and_joined_lessons(): void
    {
        $sat = $this->makeClass(['day' => 6, 'start_time' => '10:00', 'teacher_id' => $this->ben->id]);   // the other Maths Form 1
        $week = fn (string $monday) => \App\Support\StudentTimetable::week($this->ali, Carbon::parse($monday))->flatten(1)
            ->map(fn ($s) => $s['day'].' '.$s['time'].' '.$s['title'].' / '.$s['teacher'])->all();
        $row = function (string $missed, array $plan, ?int $student = null) {
            $m = new SecondaryMakeup($plan + ['secondary_class_id' => $this->class->id, 'student_id' => $student, 'missed_date' => $missed,
                'reason' => $student ? 'student_absent' : 'teacher_leave', 'status' => 'scheduled']);
            $m->branch_id = $this->branch;
            $m->save();
        };
        $this->assertSame(['3 16:00–18:00 Maths (Secondary) / Amy'], $week('2027-03-01'));

        $row('2027-03-10', ['plan' => 'cover', 'teacher_id' => $this->ben->id, 'makeup_date' => '2027-03-10', 'start_time' => '16:00', 'end_time' => '18:00']);
        $this->assertSame(['3 16:00–18:00 Cover: Maths (Secondary) / Ben'], $week('2027-03-08'));

        // Moved to Friday next week: said on the old day, shown on the new one.
        $row('2027-03-17', ['plan' => 'makeup', 'teacher_id' => $this->ben->id, 'makeup_date' => '2027-03-26', 'start_time' => '19:00', 'end_time' => '21:00']);
        $this->assertSame(['3 16:00–18:00 Moved to 26 Mar 19:00: Maths (Secondary) / '], $week('2027-03-15'));
        $row('2027-03-24', ['plan' => 'none', 'status' => 'skipped']);
        $this->assertSame(['3 16:00–18:00 Cancelled: Maths (Secondary) / ', '5 19:00–21:00 Make-up: Maths (Secondary) / Ben'], $week('2027-03-22'));

        // Marked Cancelled and nothing arranged yet; Ali alone joins the Saturday class for a lesson missed.
        ClassAttendance::create(['attendable_type' => SecondaryClass::class, 'attendable_id' => $this->class->id, 'date' => '2027-03-31', 'student_id' => $this->ali->id, 'status' => 'cancelled']);
        $row('2027-03-03', ['plan' => 'join', 'join_class_id' => $sat->id, 'teacher_id' => $this->ben->id, 'makeup_date' => '2027-04-03', 'start_time' => '10:00', 'end_time' => '12:00'], $this->ali->id);
        $this->assertSame(['3 16:00–18:00 Cancelled: Maths (Secondary) / ', '6 10:00–12:00 Make-up: Maths (Secondary) / Ben'], $week('2027-03-29'));

        // On leave, and a 1-to-1 lesson with no make-up.
        \App\Models\StudentLeave::create(['student_id' => $this->ali->id, 'start_date' => '2027-04-07', 'end_date' => '2027-04-07', 'reason' => 'Trip', 'applied_by' => $this->admin->id]);
        $one = \App\Models\OneToOneClass::create(['student_id' => $this->ali->id, 'teacher_id' => $this->amy->id, 'subject' => 'BM', 'day' => 4,
            'start_time' => '14:00', 'end_time' => '15:00', 'monthly_fee' => 200, 'commission_percent' => 50, 'start_date' => '2027-04-01', 'is_active' => true]);
        \App\Models\MakeupLesson::create(['one_to_one_class_id' => $one->id, 'student_id' => $this->ali->id, 'missed_date' => '2027-04-08', 'reason' => 'teacher_leave', 'plan' => 'none', 'status' => 'skipped']);
        $this->assertSame(['3 16:00–18:00 On leave: Maths (Secondary) / Amy', '4 14:00–15:00 Cancelled: BM (1-to-1) / '], $week('2027-04-05'));
    }

    public function test_staff_timetable_shows_covers_moved_and_cancelled_lessons(): void
    {
        $row = function (string $missed, array $plan) {
            $m = new SecondaryMakeup($plan + ['secondary_class_id' => $this->class->id, 'missed_date' => $missed, 'reason' => 'teacher_leave', 'status' => 'scheduled']);
            $m->branch_id = $this->branch;
            $m->save();
        };
        $row('2027-03-10', ['plan' => 'cover', 'teacher_id' => $this->ben->id, 'makeup_date' => '2027-03-10', 'start_time' => '16:00', 'end_time' => '18:00']);
        $row('2027-03-17', ['plan' => 'makeup', 'teacher_id' => $this->ben->id, 'makeup_date' => '2027-03-26', 'start_time' => '19:00', 'end_time' => '21:00']);
        $row('2027-03-24', ['plan' => 'none', 'status' => 'skipped']);
        $slots = fn (User $u, string $week, array $more = []) => collect($this->actingAs($u)->get(route('secondary.timetable', ['week' => $week] + $more))->assertOk()->viewData('week'))
            ->flatMap(fn ($slots, $day) => collect($slots)->map(fn ($s) => $day.' '.$s['time'].' '.$s['teacher'].' '.$s['label'].($s['off'] ? ' (off)' : '')))->values()->all();

        // The teacher away sees who covers it; the cover teacher sees the lesson; the admin sees both facts on one line.
        $this->assertSame(['3 16:00 – 18:00 Amy '], $slots($this->amy, '2027-03-01'));
        $this->assertSame([], $slots($this->ben, '2027-03-01'));
        $this->assertSame(['3 16:00 – 18:00 Amy Covered by Ben (off)'], $slots($this->amy, '2027-03-08'));
        $this->assertSame(['3 16:00 – 18:00 Ben Cover teacher'], $slots($this->ben, '2027-03-08'));
        $this->assertSame(['3 16:00 – 18:00 Ben Cover teacher'], $slots($this->admin, '2027-03-08'));
        $this->assertSame(['3 16:00 – 18:00 Ben Cover teacher'], $slots($this->admin, '2027-03-08', ['teacher_id' => $this->ben->id]));

        // Moved: off on the old day, on the new day for its teacher. Cancelled: off.
        $this->assertSame(['3 16:00 – 18:00 Amy Moved to 26 Mar 19:00 (off)'], $slots($this->amy, '2027-03-15'));
        $this->assertSame(['3 16:00 – 18:00 Amy Cancelled (off)'], $slots($this->amy, '2027-03-22'));
        $this->assertSame(['5 19:00 – 21:00 Ben Make-up'], $slots($this->ben, '2027-03-22'));
        $this->assertSame(['3 16:00 – 18:00 Amy Cancelled (off)', '5 19:00 – 21:00 Ben Make-up'], $slots($this->admin, '2027-03-22'));
        // Lessons taught: the week's cards leave the ones that are off out; March has 5 Wednesdays, one is cancelled.
        $this->get(route('secondary.timetable', ['week' => '2027-03-22']))->assertViewHas('weekLessons', 1)->assertViewHas('thisMonth', 4);
        ClassAttendance::create(['attendable_type' => SecondaryClass::class, 'attendable_id' => $this->class->id, 'date' => '2027-03-31', 'student_id' => $this->ali->id, 'status' => 'cancelled']);
        $this->assertSame(['3 16:00 – 18:00 Amy Cancelled (off)'], $slots($this->amy, '2027-03-29'));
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
