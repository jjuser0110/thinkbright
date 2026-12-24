<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\BranchTransfer;
use App\Models\ClassAttendance;
use App\Models\ClassTermChange;
use App\Models\DaycareAttendance;
use App\Models\Driver;
use App\Models\LeaveApplication;
use App\Models\LunchDay;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use App\Models\Salary;
use App\Models\SecondaryClass;
use App\Models\SecondaryEnrolment;
use App\Models\SecondaryMakeup;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Models\TransportAssignment;
use App\Models\User;
use App\Support\FeeBreakdown;
use App\Support\LunchList;
use App\Support\ParentLogin;
use App\Support\TransportList;
use App\Support\WeekTimetable;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Second check of the whole system: money, leave and make-ups, moving branch, past weeks, limits. */
class SecondCheckFixesTest extends TestCase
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

    /** The lesson of Monday 28 Dec needs a make-up (Amy on leave), booked with $teacher. */
    private function booked(User $teacher, string $date): MakeupLesson
    {
        $this->lesson();
        $this->approvedLeave('2026-12-28');
        MakeupLesson::sync();
        $makeup = MakeupLesson::sole();
        $this->plan($makeup, $teacher, $date)->assertSessionHasNoErrors();

        return $makeup->fresh();
    }

    private function was(OneToOneClass $class, string $field, $old, string $until): void
    {
        ClassTermChange::create(['classable_type' => OneToOneClass::class, 'classable_id' => $class->id, 'field' => $field, 'old_value' => $old, 'effective_date' => $until]);
    }

    private function plan(MakeupLesson $makeup, User $teacher, string $date)
    {
        return $this->put(route('makeup.update', $makeup), ['plan' => 'makeup', 'teacher_id' => $teacher->id, 'makeup_date' => $date, 'start_time' => '10:00', 'end_time' => '11:00']);
    }

    private function parentOf(Student $student, string $phone = '0123456789'): User
    {
        $student->forceFill(['parent_contact' => $phone, 'parent_name' => 'Mum'])->save();
        ParentLogin::link($student, '');

        return $student->parents()->firstOrFail();
    }

    public function test_a_teacher_has_one_salary_a_month_with_real_amounts(): void
    {
        $this->actingAs($this->user('superadmin', 'Boss'));
        $make = fn (string $ym, array $more = []) => $this->post(route('salary.store'), $more + ['user_id' => $this->amy->id, 'year_month' => $ym, 'basic' => 2000]);
        $make('2026-11')->assertSessionHasNoErrors();
        $make('2026-12', ['basic' => -5])->assertSessionHasErrors('basic');
        $make('2026-12', ['basic' => '2,500'])->assertSessionHasErrors('basic');
        $make('2026-12')->assertSessionHasNoErrors();
        $this->assertSame(2, Salary::count());

        $december = Salary::where('month', '12')->sole();
        $change = fn (string $ym) => $this->post(route('salary.update', $december), ['user_id' => $this->amy->id, 'year_month' => $ym, 'basic' => 2100]);
        $change('2026-11')->assertSessionHasErrors('year_month');
        $this->assertSame('12', $december->fresh()->month);
        $change('2026-12')->assertSessionHasNoErrors();
        $this->assertEquals(2100, $december->fresh()->basic);
    }

    public function test_a_fee_changed_mid_month_counts_from_its_day(): void
    {
        Setting::set('bill_by_attendance', 1);
        $class = $this->lesson(['monthly_fee' => 400]); // Mondays: 7, 14, 21, 28 December
        $this->was($class, 'monthly_fee', 200, '2026-12-28');
        $bill = fn () => FeeBreakdown::for($this->ali->fresh(), 2026, 12)['one_to_one'][0]['amount'];
        $this->assertEquals(250.0, $bill()); // 3 x RM50 + 1 x RM100
        Setting::set('bill_by_attendance', 0);
        $this->assertEquals(250.0, $bill());
    }

    public function test_leave_sends_the_make_ups_of_that_teacher_back(): void
    {
        $makeup = $this->booked($this->ben, '2026-12-30');
        $leave = LeaveApplication::create(['user_id' => $this->ben->id, 'type' => 'annual', 'start_date' => '2026-12-30', 'end_date' => '2026-12-30', 'days' => 1, 'status' => 'pending']);
        $this->get(route('leave.index'))->assertOk()->assertSee('1 make-up or cover lesson(s) booked with this teacher');
        $this->post(route('leave.approve', $leave))->assertSessionHas('warning');
        $makeup->refresh();
        $this->assertSame(['waiting', null], [$makeup->status, $makeup->makeup_date]);

        // On leave: not to be picked for that day.
        $this->get(route('makeup.edit', $makeup))->assertOk()->assertSee('tbOnLeave', false);
        $this->plan($makeup, $this->ben, '2026-12-30')->assertSessionHasErrors('teacher_id');
        $this->plan($makeup, $this->ben, '2026-12-31')->assertSessionHasNoErrors();
    }

    public function test_a_parent_leave_on_the_make_up_day_sends_it_back_and_is_taken_once(): void
    {
        $makeup = $this->booked($this->ben, '2026-12-30');
        $this->actingAs($this->parentOf($this->ali));
        $ask = fn (string $from, string $to) => $this->post(route('parent.leave.store', $this->ali), ['start_date' => $from, 'end_date' => $to, 'reason' => 'Trip']);
        $ask('2026-12-30', '2026-12-30')->assertSessionHasNoErrors();
        $this->assertSame('waiting', $makeup->fresh()->status);
        $this->assertStringContainsString('back in To arrange', $this->ben->notifications()->first()->data['message']);

        $ask('2026-12-29', '2026-12-31')->assertSessionHasErrors('start_date');
        $this->assertSame(1, StudentLeave::count());
    }

    public function test_a_make_up_is_not_on_a_day_already_over_before_the_lesson(): void
    {
        $makeup = $this->booked($this->ben, '2026-12-30');
        $this->plan($makeup, $this->ben, '2026-12-22')->assertSessionHasErrors('makeup_date');
        $this->plan($makeup, $this->ben, '2026-12-24')->assertSessionHasNoErrors(); // done in advance
    }

    public function test_moving_a_student_to_another_branch_takes_the_lessons_along(): void
    {
        $makeup = $this->booked($this->ben, '2026-12-30');
        ClassAttendance::create(['attendable_type' => OneToOneClass::class, 'attendable_id' => $makeup->one_to_one_class_id, 'student_id' => $this->ali->id,
            'date' => '2026-12-14', 'status' => 'present', 'marked_by' => $this->admin->id]);
        $to = Branch::create(['name' => 'Second', 'code' => 'SEC', 'is_active' => 1]);
        BranchTransfer::move($this->ali, $to);

        $this->assertSame([$to->id], ClassAttendance::allBranches()->pluck('branch_id')->unique()->all());
        $this->assertSame($to->id, MakeupLesson::allBranches()->sole()->branch_id);
    }

    public function test_pickups_of_someone_away_are_shown(): void
    {
        TransportAssignment::create(['student_id' => $this->ali->id, 'period' => 'pm', 'teacher_id' => $this->ben->id, 'days' => [1, 2, 3, 4, 5], 'pickup_time' => '15:00']);
        $this->assertNull(TransportList::active(today())->first()['person_warning']);
        LeaveApplication::create(['user_id' => $this->ben->id, 'type' => 'annual', 'start_date' => '2026-12-23', 'end_date' => '2026-12-23', 'days' => 1, 'status' => 'approved']);
        $this->assertSame('Ben is on leave', TransportList::active(today())->first()['person_warning']);
        $this->get(route('transport.daily'))->assertOk()->assertSee('Ben is on leave');
        $this->get(route('transport.driver'))->assertOk()->assertSee('Choose someone else for these pickups');
        $this->get(route('dashboard'))->assertOk()->assertSee('1 pickup(s) today need another driver');
    }

    public function test_a_lunch_day_with_nobody_is_not_copied(): void
    {
        $day = fn (string $date, array $ids, float $price) => LunchDay::create(['date' => $date, 'student_ids' => $ids, 'teacher_ids' => [], 'extra_sets' => 0, 'price_per_set' => $price, 'total' => 0, 'is_auto' => false]);
        $day('2026-12-21', [$this->ali->id], 7);
        $day('2026-12-22', [], 0);
        LunchList::autoFill();
        $this->assertEquals(7, LunchDay::whereDate('date', '2026-12-23')->sole()->price_per_set);
    }

    public function test_the_login_of_an_old_phone_no_longer_sees_the_student(): void
    {
        $old = $this->parentOf($this->ali);
        $sister = new Student(['name' => 'Siti', 'is_active' => 1, 'parent_contact' => '0123456789']);
        $sister->forceFill(['branch_id' => $this->branch->id])->save();
        ParentLogin::link($sister, '');

        $before = [$this->ali->parent_contact, $this->ali->parent_contact_2];
        $this->ali->forceFill(['parent_contact' => '0199999999'])->save();
        $this->assertCount(1, ParentLogin::unlinkOld($this->ali, $before));
        $this->assertFalse($this->ali->parents()->whereKey($old->id)->exists());
        $this->assertTrue($sister->parents()->whereKey($old->id)->exists());
    }

    public function test_a_past_week_shows_the_teacher_of_that_week(): void
    {
        $class = $this->lesson(['teacher_id' => $this->ben->id]);
        $this->was($class, 'teacher_id', $this->amy->id, '2026-12-21');
        $names = fn (string $monday) => WeekTimetable::rows(WeekTimetable::monday($monday), $this->branch->id)->pluck('teacher')->map(fn ($t) => is_object($t) ? $t->name : $t)->unique()->values()->all();
        $this->assertSame([['Amy'], ['Ben']], [$names('2026-12-14'), $names('2026-12-21')]);
    }

    public function test_a_teacher_changes_daycare_marks_of_the_last_days_only(): void
    {
        $this->ali->forceFill(['daycare' => 1])->save();
        $save = fn (string $date) => $this->post(route('daycare_attendance.save', $date), ['status' => [$this->ali->id => 'absent']]);
        $this->actingAs($this->amy);
        $save('2026-12-10')->assertSessionHas('error');
        $this->assertSame(0, DaycareAttendance::count());
        $save('2026-12-22')->assertSessionMissing('error');
        $this->actingAs($this->admin);
        $save('2026-12-10')->assertSessionMissing('error');
        $this->assertSame(2, DaycareAttendance::count());
    }

    public function test_a_teacher_is_not_offered_after_the_last_day(): void
    {
        $this->ben->forceFill(['last_day' => '2026-12-22'])->save();
        $this->assertFalse($this->ben->worksOn(today()));
        $this->assertSame([$this->amy->id], User::teachers()->working()->pluck('id')->all());
        $this->assertContains($this->ben->id, User::teachers()->working(Carbon::parse('2026-12-22'))->pluck('id')->all());
        $this->get(route('secondary.create'))->assertOk()->assertSee('Amy')->assertDontSee('>Ben<', false);
    }

    public function test_joining_a_secondary_class_again_or_after_it_ended(): void
    {
        $class = $this->secondaryClass($this->ben);
        $enrolment = SecondaryEnrolment::sole();
        $this->post(route('secondary.leave', [$class, $enrolment]), ['end_date' => '2026-12-23']);
        $join = fn () => $this->post(route('secondary.enrol', $class), ['student_id' => $this->ali->id, 'student_ids' => [$this->ali->id], 'start_date' => '2026-12-23']);
        $join();
        $this->assertNull(SecondaryEnrolment::sole()->end_date);

        SecondaryEnrolment::query()->delete();
        $class->update(['end_date' => '2026-12-14']);
        $join();
        $this->assertSame(0, SecondaryEnrolment::count());
    }

    public function test_no_amount_goes_below_zero(): void
    {
        $this->post(route('payment.store'), ['month_year' => '2026-12', 'title' => 'x', 'amount' => -1])->assertSessionHasErrors('amount');

        $month = AccountMonth::create(['month' => 12, 'year' => 2026, 'title' => 'Dec']);
        $bill = new Account(['account_month_id' => $month->id, 'student_id' => $this->ali->id, 'name' => 'Ali', 'tuition' => 100, 'total' => 100]);
        $bill->forceFill(['branch_id' => $this->branch->id])->save();
        $cell = fn (string $v) => $this->postJson(route('account_month.cell', $month), ['account_id' => $bill->id, 'id' => $bill->id, 'field' => 'extra', 'value' => $v]);
        $cell('-150')->assertStatus(422);
        $this->assertEquals(100, $bill->fresh()->total);
        $cell('-20')->assertOk();
        $this->assertEquals(80, $bill->fresh()->total);
    }

    public function test_a_bank_in_use_stays(): void
    {
        $this->actingAs($this->user('superadmin', 'Boss'));
        $this->post(route('bank.store'), ['name' => ''])->assertSessionHasErrors('name');
        $bank = Bank::create(['name' => 'Test Bank']);
        $account = BankAccount::create(['bank_id' => $bank->id, 'account_name' => 'Main', 'account_number' => '1', 'capital' => 100]);
        $this->post(route('bank.destroy', $bank))->assertSessionHas('error');
        $this->assertTrue($bank->exists() && Bank::whereKey($bank->id)->exists());

        $this->post(route('bank_account.transaction.deposit'), ['bank_account_id' => $account->id, 'amount' => 50, 'date' => '2026-12-23', 'description' => 'x', 'remark' => 'x'])->assertSessionHasNoErrors();
        $this->post(route('bank_account.destroy', $account))->assertSessionHas('error');
        $this->assertTrue(BankAccount::whereKey($account->id)->exists());
    }

    public function test_a_branch_with_drivers_is_not_deleted(): void
    {
        $this->actingAs($this->user('superadmin', 'Boss'));
        $second = Branch::create(['name' => 'Second', 'code' => 'SEC', 'is_active' => 1]);
        $driver = new Driver(['name' => 'Uncle Lim']);
        $driver->branch_id = $second->id;
        $driver->save();
        $this->post(route('branch.destroy', $second));
        $this->assertTrue(Branch::whereKey($second->id)->exists());
    }

    public function test_a_wrong_date_in_the_address_shows_today(): void
    {
        $this->assertSame('2026-12-21', WeekTimetable::monday('abc')->toDateString());
        foreach (['transport.daily' => 'date', 'transport.driver' => 'date', 'lunch.index' => 'date', 'lunch.week' => 'date', 'one_to_one_timetable' => 'date', 'secondary.timetable' => 'date'] as $page => $key) {
            foreach (['abc', '2026-99-99'] as $bad) {
                $this->assertSame(200, $this->get(route($page, [$key => $bad, 'week' => $bad]))->status(), $page);
            }
        }
        $this->get(route('receipt.index', ['month_filter' => 'abc']))->assertRedirect(); // to that month's bills
    }

    public function test_the_food_of_a_bill_is_split_the_same_as_the_whole_bill(): void
    {
        Setting::set('bill_by_attendance', 1);
        $this->ali->forceFill(['bath' => 1, 'bath_fee' => 60, 'lunch' => 1, 'lunch_fee' => 110])->save();
        DaycareAttendance::create(['student_id' => $this->ali->id, 'date' => '2026-12-02', 'status' => 'absent', 'marked_by' => $this->admin->id]);
        $fee = FeeBreakdown::for($this->ali, 2027, 1);
        $month = AccountMonth::create(['month' => 1, 'year' => 2027, 'title' => 'Jan']);
        $food = $fee['bath']['amount'] + $fee['lunch']['amount'];
        $bill = new Account(['account_month_id' => $month->id, 'student_id' => $this->ali->id, 'name' => 'Ali', 'food' => $food, 'total' => $food]);
        $bill->forceFill(['branch_id' => $this->branch->id])->save();
        $this->assertLessThan(170, $food);
        $this->assertEquals(['bath' => $fee['bath']['amount'], 'lunch' => $fee['lunch']['amount']], FeeBreakdown::services($bill->fresh()));
    }
}
