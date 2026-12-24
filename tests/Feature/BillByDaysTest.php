<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\ClassAttendance;
use App\Models\DaycareAttendance;
use App\Models\OneToOneClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Support\FeeBreakdown;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Daycare and bath & lunch: monthly fee less days off (÷ Mon-Fri days); 1-to-1 by lessons, cancelled ones free; TT Add / Trans Add are typed on the bill. */
class BillByDaysTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::orderBy('id')->first();
    }

    private function user(string $role): User
    {
        $user = new User(['name' => ucfirst($role), 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $user->branch_id = $this->branch->id;
        $user->save();

        return $user;
    }

    private function student(string $name, string $phone = '012-345 6789'): Student
    {
        $student = new Student(['name' => $name, 'is_active' => 1, 'parent_contact' => $phone]);
        $student->forceFill(['daycare' => 1, 'daycare_fee' => 350, 'bath_lunch' => 1, 'bath_lunch_fee' => 160]);
        $student->branch_id = $this->branch->id;
        $student->save();

        return $student;
    }

    private function mark(Student $student, string $date, string $status = 'present'): void
    {
        DaycareAttendance::create(['student_id' => $student->id, 'date' => $date, 'status' => $status]);
    }

    public function test_teacher_marks_daycare_attendance(): void
    {
        \Carbon\Carbon::setTestNow('2026-12-02 09:00'); // a teacher can change the last 7 days
        $ali = $this->student('Ali');
        $bala = $this->student('Bala');
        $teacher = $this->user('teacher');

        $this->actingAs($teacher)->get(route('daycare_attendance.index', ['date' => '2026-12-01']))->assertOk()->assertSee('Ali')->assertSee('Bala')
            ->assertSee('Attended')->assertSee('Everyone else attended')->assertDontSee('>Present<', false);
        $this->actingAs($teacher)->post(route('daycare_attendance.save', '2026-12-01'), [
            'status' => [$ali->id => 'present', $bala->id => 'absent'],
            'note' => [$bala->id => 'Sick'],
        ])->assertRedirect();

        $this->assertSame('present', DaycareAttendance::where('student_id', $ali->id)->value('status'));
        $this->assertSame('Sick', DaycareAttendance::where('student_id', $bala->id)->value('note'));

        // Clearing a mark removes it.
        $this->actingAs($teacher)->post(route('daycare_attendance.save', '2026-12-01'), ['status' => [$ali->id => '', $bala->id => 'absent']]);
        $this->assertFalse(DaycareAttendance::where('student_id', $ali->id)->exists());
        $this->actingAs($teacher)->get(route('daycare_attendance.month', ['month' => '2026-12']))->assertForbidden();
    }

    public function test_daycare_and_bath_lunch_deduct_absent_and_leave_days(): void
    {
        $ali = $this->student('Ali');
        // November 2026 has 21 weekdays: RM350 / 21 = RM16.67 a day, bath & lunch RM160 / 21 = RM7.62.
        $days = 0;
        for ($d = 1; $days < 16; $d++) {
            $date = sprintf('2026-11-%02d', $d);
            if (\Carbon\Carbon::parse($date)->isWeekend()) continue;
            $this->mark($ali, $date, $days < 14 ? 'present' : 'absent');
            $days++;
        }
        $this->assertSame(21, Setting::weekdaysIn(2026, 11));

        // Off by default: the full monthly fee, whatever the attendance.
        $bill = FeeBreakdown::for($ali, 2026, 11)['daycare'];
        $this->assertSame([350.0, 16.67, null], [$bill['amount'], $bill['daily'], $bill['days']]);
        Setting::set('bill_by_attendance', 1);

        // Fees are paid in advance: November's 2 absent days come off December's bill (not November's).
        $this->assertSame(350.0, FeeBreakdown::for($ali, 2026, 11)['daycare']['amount']);
        $bill = FeeBreakdown::for($ali, 2026, 12);
        $this->assertSame([316.67, 16.67, 2, 'Nov 2026'], [$bill['daycare']['amount'], $bill['daycare']['credits'][0]['daily'], $bill['daycare']['credits'][0]['days'], $bill['daycare']['credits'][0]['month']]);
        $this->assertSame(144.76, $bill['bath_lunch']['amount']);
        $this->assertEquals(461.43, $ali->monthlyCharges(2026, 12)['total']);

        // On leave counts as a day off too; a weekend mark does not.
        $this->mark($ali, '2026-11-25', 'leave');
        $this->mark($ali, '2026-11-28', 'absent');
        $this->assertSame(300.0, FeeBreakdown::for($ali, 2026, 12)['daycare']['amount']);

        // A fixed per-day price from Fee Setting replaces monthly fee / weekdays.
        Setting::set('daycare_daily_fee', 20);
        $this->assertSame(290.0, FeeBreakdown::for($ali, 2026, 12)['daycare']['amount']);

        // A month with no days off: the full monthly fee.
        $this->assertSame(350.0, FeeBreakdown::for($ali, 2026, 10)['daycare']['amount']);
    }

    public function test_daily_price_follows_the_weekdays_of_each_month(): void
    {
        $ali = $this->student('Ali');
        Setting::set('bill_by_attendance', 1);
        // December 2026 has 23 weekdays, February 2027 has 20.
        $this->mark($ali, '2026-12-01', 'absent');
        $this->mark($ali, '2027-02-01', 'absent');

        // Each comes off the next bill at the price of its own month.
        $this->assertSame([15.22, 334.78], [FeeBreakdown::for($ali, 2027, 1)['daycare']['credits'][0]['daily'], FeeBreakdown::for($ali, 2027, 1)['daycare']['amount']]);
        $this->assertSame([17.5, 332.5], [FeeBreakdown::for($ali, 2027, 3)['daycare']['credits'][0]['daily'], FeeBreakdown::for($ali, 2027, 3)['daycare']['amount']]);
    }

    public function test_bill_keeps_typed_tt_add_and_trans_add(): void
    {
        \Carbon\Carbon::setTestNow('2026-12-10');
        $month = new AccountMonth(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $month->branch_id = $this->branch->id;
        $month->save();
        $ali = $this->student('Ali');
        $bill = Account::create(['student_id' => $ali->id, 'account_month_id' => $month->id, 'tuition_extra' => 25, 'transport_extra' => 10, 'total' => 0]);

        \App\Support\BillRefresh::month($month);
        $bill = $bill->fresh();
        $this->assertEquals([25, 10, 545], [$bill->tuition_extra, $bill->transport_extra, $bill->total]);
        \Carbon\Carbon::setTestNow();
    }

    public function test_bill_page_shows_tt_add_reference_price(): void
    {
        Setting::set('tt_add_fee', 30);
        Setting::set('tt_add_mode', 'day');
        $month = new AccountMonth(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $month->branch_id = $this->branch->id;
        $month->save();
        Account::create(['student_id' => $this->student('Ali')->id, 'account_month_id' => $month->id, 'tuition' => 350, 'total' => 350]);

        $this->actingAs($this->user('admin'))->get(route('account_month.edit', $month))->assertOk()->assertSee('RM30.00 / day');
    }

    public function test_one_to_one_is_billed_by_lessons_and_cancelled_ones_come_off_later(): void
    {
        $ali = $this->student('Ali');
        $teacher = $this->user('teacher');
        // Tuesdays: December 2026 has five (1, 8, 15, 22, 29): all five are charged, RM55 each.
        $class = OneToOneClass::create([
            'student_id' => $ali->id, 'teacher_id' => $teacher->id, 'subject' => 'Maths', 'day' => 2,
            'start_time' => '16:00', 'end_time' => '17:00', 'monthly_fee' => 220, 'commission_percent' => 30,
            'start_date' => '2026-11-01', 'is_active' => true,
        ]);

        $this->assertSame(220.0, FeeBreakdown::for($ali, 2026, 12)['one_to_one'][0]['amount']);
        Setting::set('bill_by_attendance', 1);

        $line = FeeBreakdown::for($ali, 2026, 12)['one_to_one'][0];
        $this->assertSame(['subject' => 'Maths', 'price' => 55.0, 'lessons' => 5, 'amount' => 275.0, 'cancelled' => []], $line);

        ClassAttendance::create(['attendable_type' => OneToOneClass::class, 'attendable_id' => $class->id, 'date' => '2026-12-15', 'student_id' => $ali->id, 'status' => 'cancelled']);
        $line = FeeBreakdown::for($ali, 2026, 12)['one_to_one'][0];
        $this->assertSame(275.0, $line['amount']); // paid in advance: it comes off a later bill (Make-up list), not this one

        // With no make-up, the cancelled lesson counts as missed in the attendance rate.
        $this->assertSame(0, ClassAttendance::rateOf(ClassAttendance::where('student_id', $ali->id)->get()));
    }

    public function test_bill_page_groups_brothers_and_sisters(): void
    {
        $month = new AccountMonth(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $month->branch_id = $this->branch->id;
        $month->save();
        foreach ([$this->student('Lawrence', '012-111 2222'), $this->student('Laura', '0121112222'), $this->student('Other', '013-999 0000')] as $s) {
            Account::create(['student_id' => $s->id, 'account_month_id' => $month->id, 'tuition' => 350, 'total' => 350]);
        }

        $page = $this->actingAs($this->user('admin'))->get(route('account_month.edit', $month))->assertOk();
        $this->assertSame(2, substr_count($page->getContent(), 'data-family="60121112222"'));
        $this->assertSame(2, substr_count($page->getContent(), 'fa-children'));
        $page->assertSee('December 2026');
    }
}
