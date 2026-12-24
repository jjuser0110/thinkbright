<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\ClassAttendance;
use App\Models\Driver;
use App\Models\LeaveApplication;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use App\Models\Salary;
use App\Models\SecondaryClass;
use App\Models\SecondaryEnrolment;
use App\Models\Student;
use App\Models\TransportAssignment;
use App\Models\User;
use App\Support\ClassSessions;
use App\Support\Commission;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Commission, bills, bank and salary amounts that must stay right after everyday changes. */
class MoneyFixesTest extends TestCase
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
        $this->ali = $this->student('Ali');
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, string $name): User
    {
        $u = new User(['name' => $name, 'username' => $name.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $u->branch_id = $role === 'superadmin' ? null : $this->branch->id;
        $u->save();

        return $u;
    }

    /** A student on daycare, RM350 a month. */
    private function student(string $name): Student
    {
        $s = new Student(['name' => $name, 'is_active' => 1]);
        $s->forceFill(['daycare' => 1, 'daycare_fee' => 350, 'branch_id' => $this->branch->id])->save();

        return $s;
    }

    /** Amy teaches Ali on Mondays: RM220 / 4 x 50% = RM27.50 a lesson. */
    private function mondayClass(): OneToOneClass
    {
        return OneToOneClass::create(['student_id' => $this->ali->id, 'teacher_id' => $this->amy->id, 'subject' => 'Maths', 'day' => 1, 'start_time' => '15:00', 'end_time' => '16:00',
            'monthly_fee' => 220, 'commission_percent' => 50, 'start_date' => '2026-10-01', 'is_active' => true]);
    }

    private function secondaryClass(): SecondaryClass
    {
        $class = SecondaryClass::create(['teacher_id' => $this->amy->id, 'subject' => 'BM', 'day' => 1, 'start_time' => '15:00', 'end_time' => '17:00', 'monthly_fee' => 160,
            'commission_percent' => 50, 'start_date' => '2026-10-01', 'is_active' => true, 'level' => 'form1', 'capacity' => 8]);
        SecondaryEnrolment::create(['secondary_class_id' => $class->id, 'student_id' => $this->ali->id, 'start_date' => '2026-10-01']);

        return $class;
    }

    private function attended($class, string ...$dates): void
    {
        foreach ($dates as $date) {
            ClassAttendance::create(['attendable_type' => get_class($class), 'attendable_id' => $class->id, 'date' => $date,
                'student_id' => $this->ali->id, 'status' => 'present', 'marked_by' => $this->amy->id]);
        }
    }

    private function december(User $teacher): float
    {
        return Commission::forTeacher($teacher, 2026, 12)['teaching'];
    }

    private function form(OneToOneClass $class, array $changes = []): array
    {
        return $changes + ['student_id' => $class->student_id, 'teacher_id' => $class->teacher_id, 'subject' => 'Maths', 'day' => 1, 'start_time' => '15:00', 'end_time' => '16:00',
            'monthly_fee' => 220, 'commission_percent' => 50, 'start_date' => '2026-10-01', 'is_active' => 1];
    }

    private function month(string $ym, ?int $branchId = null): AccountMonth
    {
        $month = new AccountMonth(['month' => substr($ym, 5), 'year' => substr($ym, 0, 4), 'is_active' => 1]);
        $month->branch_id = $branchId ?? $this->branch->id;
        $month->save();

        return $month;
    }

    private function bill(AccountMonth $month, array $amounts = ['tuition' => 350, 'total' => 350], ?Student $student = null): Account
    {
        return Account::create(['student_id' => ($student ?? $this->ali)->id, 'account_month_id' => $month->id] + $amounts);
    }

    public function test_a_cover_teacher_is_paid_once_for_the_lesson_they_covered(): void
    {
        $class = $this->mondayClass();
        LeaveApplication::create(['user_id' => $this->amy->id, 'type' => 'annual', 'start_date' => '2026-12-21', 'end_date' => '2026-12-21', 'days' => 1, 'status' => 'approved']);
        MakeupLesson::sync();
        $lesson = MakeupLesson::sole();
        $this->put(route('makeup.update', $lesson), ['plan' => 'cover', 'teacher_id' => $this->ben->id])->assertSessionHasNoErrors();

        $this->actingAs($this->ben)->post(route('makeup.attend', $lesson), ['attendance' => 'present']);
        $this->assertSame([0.0, 27.5], [$this->december($this->amy), $this->december($this->ben)]);

        // Marked on the attendance page too: still one lesson.
        $this->attended($class, '2026-12-21');
        $this->assertSame([0.0, 27.5], [$this->december($this->amy), $this->december($this->ben)]);

        // Arranged again on another day: not paid until that lesson is attended.
        ClassAttendance::query()->delete();
        $this->actingAs($this->admin)->put(route('makeup.update', $lesson), ['plan' => 'makeup', 'teacher_id' => $this->ben->id,
            'makeup_date' => '2026-12-26', 'start_time' => '10:00', 'end_time' => '11:00'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->december($this->ben));
    }

    public function test_a_new_teacher_only_gets_the_lessons_from_the_day_of_the_change(): void
    {
        $class = $this->mondayClass();
        $this->attended($class, '2026-12-07', '2026-12-14', '2026-12-21');

        $this->put(route('one_to_one.update', $class), $this->form($class, ['teacher_id' => $this->ben->id]))->assertSessionHasNoErrors();
        $this->assertSame([82.5, 0.0], [$this->december($this->amy), $this->december($this->ben)]);
        // The old lessons stay on the old teacher's attendance list.
        $this->assertSame(['2026-12-21'], ClassSessions::recentFor($this->amy->id)->map(fn ($s) => $s['date']->toDateString())->all());
        $this->assertCount(0, ClassSessions::recentFor($this->ben->id));
        $this->actingAs($this->amy)->get('/attendance?month=2026-12')->assertOk()->assertSee('Ali');
        $this->actingAs($this->admin);

        // Ben really started on 14 December.
        $class->refresh()->update(['teacher_id' => $this->amy->id]);
        $this->put(route('one_to_one.update', $class), $this->form($class, ['teacher_id' => $this->ben->id, 'change_from' => '2026-12-14']))->assertSessionHasNoErrors();
        $this->assertSame([27.5, 55.0], [$this->december($this->amy), $this->december($this->ben)]);

        $this->put(route('one_to_one.update', $class), $this->form($class, ['change_from' => '2027-02-01']))->assertSessionHasErrors('change_from');
        $this->get(route('one_to_one.edit', $class))->assertOk()->assertSee('name="change_from"', false);
        $this->get(route('one_to_one.create'))->assertOk()->assertDontSee('name="change_from"', false);
    }

    public function test_a_new_fee_or_percent_does_not_change_lessons_already_taught(): void
    {
        $class = $this->mondayClass();
        $this->attended($class, '2026-12-14', '2026-12-21');
        $this->put(route('one_to_one.update', $class), $this->form($class, ['monthly_fee' => 440, 'commission_percent' => 60]))->assertSessionHasNoErrors();
        $this->assertSame(55.0, $this->december($this->amy));
        $this->attended($class, '2026-12-28');
        $this->assertSame(121.0, $this->december($this->amy)); // + RM110 x 60%

        // From before the class started: a correction, so it counts for every lesson.
        $this->put(route('one_to_one.update', $class), $this->form($class, ['change_from' => '2026-10-01']))->assertSessionHasNoErrors();
        $this->assertSame(82.5, $this->december($this->amy));
    }

    public function test_a_secondary_class_keeps_its_old_teacher_for_old_lessons(): void
    {
        $class = $this->secondaryClass();
        $this->attended($class, '2026-12-14', '2026-12-21');
        $this->put(route('secondary.update', $class), ['level' => 'form1', 'subject' => 'BM', 'teacher_id' => $this->ben->id, 'day' => 1, 'start_time' => '15:00', 'capacity' => 8,
            'monthly_fee' => 160, 'commission_percent' => 50, 'start_date' => '2026-10-01', 'is_active' => 1, 'change_from' => '2026-12-21'])->assertSessionHasNoErrors();
        $this->assertSame([20.0, 20.0], [$this->december($this->amy), $this->december($this->ben)]);
        $this->get(route('secondary.edit', $class))->assertOk()->assertSee('name="change_from"', false);
    }

    public function test_a_class_with_lessons_taught_cannot_be_deleted(): void
    {
        $class = $this->mondayClass();
        $group = $this->secondaryClass();
        $this->attended($class, '2026-12-21');
        $this->attended($group, '2026-12-21');

        $this->delete(route('one_to_one.destroy', $class))->assertSessionHas('error');
        $this->delete(route('secondary.destroy', $group))->assertSessionHas('error');
        $this->assertSame(47.5, $this->december($this->amy));

        ClassAttendance::query()->delete();
        $this->delete(route('one_to_one.destroy', $class))->assertSessionMissing('error');
        $this->delete(route('secondary.destroy', $group))->assertSessionMissing('error');
        $this->assertSame(0, OneToOneClass::count() + SecondaryClass::count());
    }

    public function test_a_paid_bill_is_not_deleted_before_its_payment_is_undone(): void
    {
        $bank = BankAccount::create(['bank_id' => (Bank::first() ?? Bank::create(['name' => 'MBB']))->id, 'account_name' => 'Main', 'account_no' => '1', 'amount' => 0]);
        $month = $this->month('2026-12');
        $bill = $this->bill($month);
        $this->postJson(route('account_month.pay', $month), ['account_id' => $bill->id, 'paid_date' => '2026-12-23', 'bank_account_id' => $bank->id])->assertOk();

        $this->post(route('account_month.destroy_specific_acc', $bill))->assertSessionHas('error');
        $this->post(route('account_month.destroy', $month))->assertSessionHas('error');
        $this->assertSame([1, 1, 350.0], [Account::count(), AccountMonth::count(), (float) $bank->fresh()->amount]);

        $this->postJson(route('account_month.cell', $month), ['account_id' => $bill->id, 'field' => 'paid', 'value' => 'no'])->assertOk();
        $this->post(route('account_month.destroy_specific_acc', $bill))->assertSessionMissing('error');
        $this->assertSame([0, 0.0], [Account::count(), (float) $bank->fresh()->amount]);
    }

    public function test_a_moved_student_is_billed_by_one_branch_and_keeps_the_pickup(): void
    {
        $puchong = Branch::create(['name' => 'Puchong', 'is_active' => true]);
        $december = $this->bill($this->month('2026-12'));
        $january = $this->bill($this->month('2027-01'));
        $this->secondaryClass();
        $driver = Driver::create(['name' => 'Uncle Lim']);
        $pickup = TransportAssignment::create(['student_id' => $this->ali->id, 'period' => 'pm', 'driver_id' => $driver->id, 'days' => [1, 2, 3, 4, 5]]);
        $theirs = $this->month('2026-12', $puchong->id);
        $boss = $this->user('superadmin', 'Boss');

        // Bills stay: the new branch's sheet leaves the student out.
        $this->actingAs($boss)->get(route('branch.transfer'))->assertOk()->assertSee('name="unpaid_bills"', false);
        $this->get(route('branch.show', $this->branch))->assertOk()->assertSee('name="unpaid_bills"', false);
        $move = fn (Branch $to, string $bills) => $this->post(route('branch.transfer.store'), ['people' => ['student:'.$this->ali->id], 'to_branch_id' => $to->id, 'unpaid_bills' => $bills]);
        $warning = $move($puchong, 'keep')->assertSessionHasNoErrors()->getSession()->get('warning');
        $this->assertStringContainsString('secondary class of the old branch', $warning);
        $this->assertStringContainsString('needs a driver', $warning);
        $this->get(route('account_month.edit', $theirs))->assertOk();
        $this->assertSame(0, Account::allBranches()->where('account_month_id', $theirs->id)->count());
        $this->post(route('account_month.store'), ['month' => '2027-01', 'branch_id' => $puchong->id])->assertSessionMissing('error');
        $this->assertSame(2, Account::allBranches()->count());
        $pickup = TransportAssignment::allBranches()->find($pickup->id);
        $this->assertSame([$puchong->id, null], [(int) $pickup->branch_id, $pickup->driver_id]);

        // Back again, then moved with the unpaid bills; the paid one stays.
        $move($this->branch, 'keep');
        $december->update(['paid' => now()]);
        $move($puchong, 'move')->assertSessionHasNoErrors();
        $this->assertSame($this->branch->id, (int) Account::allBranches()->find($december->id)->branch_id);
        $january = Account::allBranches()->find($january->id);
        $this->assertSame($puchong->id, (int) $january->branch_id);
        $this->assertSame($puchong->id, (int) AccountMonth::allBranches()->find($january->account_month_id)->branch_id);
        $this->assertSame(2, Account::allBranches()->count());
    }

    public function test_company_cost_and_bank_take_the_bonus_and_claims(): void
    {
        $salary = (new Salary(['basic' => 2000, 'extra' => 500, 'reimbursement' => 100, 'employer_epf' => 260]))->fillTotals();
        $this->assertEquals([2600, 2860], [$salary->net_pay, $salary->employer_total_paid]);

        // Made before this rule and not paid yet: right again once the month is opened.
        $salary->forceFill(['user_id' => $this->amy->id, 'year_month' => '2026-12', 'month' => '12', 'year' => '2026', 'employer_total_paid' => 2260])->save();
        $this->actingAs($this->user('superadmin', 'Boss'))->get(route('salary.run', ['month' => '2026-12']))->assertOk();
        $this->assertEquals(2860, $salary->fresh()->employer_total_paid);
    }

    public function test_a_month_is_made_once_and_a_copy_leaves_out_one_off_amounts(): void
    {
        $gone = $this->student('Gone');
        $gone->update(['is_active' => 0]);
        $this->month('2026-12');
        $old = AccountMonth::sole();
        $this->bill($old, ['tuition' => 350, 'deposit' => 300, 'registration' => 50, 'total' => 700]);
        $this->bill($old, student: $gone);

        $this->post(route('account_month.store'), ['month' => ''])->assertSessionHasErrors('month');
        $this->post(route('account_month.store'), ['month' => '2026-12'])->assertSessionHas('error');
        $this->assertSame(1, AccountMonth::count());

        $this->post(route('account_month.store'), ['month' => '2027-01', 'duplicate_from' => $old->id])->assertSessionMissing('error');
        $copy = AccountMonth::latest('id')->first()->accounts()->sole(); // the student who left is not copied
        $this->assertSame([$this->ali->id, 350.0, 0.0, 0.0, 350.0], [(int) $copy->student_id, (float) $copy->tuition, (float) $copy->deposit, (float) $copy->registration, (float) $copy->total]);
        $this->get(route('account_month.create'))->assertOk();
    }

    public function test_leaving_can_cancel_the_later_unpaid_bills_and_coming_back_restores_them(): void
    {
        $this->bill($this->month('2026-12'));
        $this->bill($this->month('2027-01'));
        $save = fn (int $active, array $more = []) => $this->post(route('student.update', $this->ali), $more + ['name' => 'Ali', 'is_active' => $active, 'daycare' => 1, 'daycare_fee' => 350])->assertSessionHasNoErrors();
        $this->get(route('student.edit', $this->ali))->assertOk()->assertSee('name="later_bills"', false)->assertSee('Jan 2027 (RM 350.00)');

        // Nothing chosen: the bills stay, and the admin is told.
        $this->assertStringContainsString('still there: Jan 2027 (RM 350.00)', $save(0)->getSession()->get('warning'));
        $this->assertSame(2, Account::count());
        $save(1);

        $this->assertStringContainsString('cancelled: Jan 2027 (RM 350.00)', $save(0, ['later_bills' => 'cancel'])->getSession()->get('warning'));
        $this->assertSame(['12'], Account::with('month')->get()->pluck('month.month')->all()); // this month's bill stays

        $this->assertStringContainsString('are back: Jan 2027', $save(1)->getSession()->get('warning'));
        $this->assertSame(2, Account::count());
    }
}
