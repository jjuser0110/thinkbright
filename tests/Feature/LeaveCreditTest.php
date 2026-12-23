<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\DaycareAttendance;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentLeave;
use App\Models\User;
use App\Support\FeeBreakdown;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Days off come off daycare services and transport; ones marked after a bill was paid come off the next bill. */
class LeaveCreditTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 10:00');
        $branch = Branch::orderBy('id')->value('id');
        foreach (['admin', 'parent'] as $role) {
            $u = new User(['name' => ucfirst($role), 'username' => $role.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
            $u->branch_id = $branch;
            $u->save();
            $this->{$role} = $u;
        }
        Setting::set('bill_by_attendance', 1);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function student(array $services): Student
    {
        $s = new Student(['name' => 'Ali', 'is_active' => 1]);
        $s->forceFill($services);
        $s->branch_id = Branch::orderBy('id')->value('id');
        $s->save();

        return $s;
    }

    private function leave(Student $s, string $from, string $to): StudentLeave
    {
        $leave = StudentLeave::create(['student_id' => $s->id, 'start_date' => $from, 'end_date' => $to, 'reason' => 'Trip', 'applied_by' => $this->parent->id]);
        $leave->markAttendance();

        return $leave;
    }

    private function month(string $mm, string $yyyy = '2027'): AccountMonth
    {
        return AccountMonth::firstOrCreate(['month' => $mm, 'year' => $yyyy], ['is_active' => 1]);
    }

    private function pay(Student $s, AccountMonth $m, float $tuition, string $on): Account
    {
        $bill = Account::create(['student_id' => $s->id, 'account_month_id' => $m->id, 'tuition' => $tuition, 'total' => $tuition]);
        $this->actingAs($this->admin)->postJson(route('account_month.pay', $m), ['account_id' => $bill->id, 'paid_date' => $on, 'paid_method' => 'cash'])->assertOk();

        return $bill->fresh();
    }

    public function test_days_off_of_a_month_come_off_the_next_bill_not_their_own(): void
    {
        $ali = $this->student(['daycare' => 1, 'daycare_fee' => 350, 'transport' => 1, 'transport_fee' => 120]);
        $this->leave($ali, '2026-12-23', '2026-12-23');
        DaycareAttendance::create(['student_id' => $ali->id, 'date' => '2026-12-22', 'status' => 'absent']); // marked by the teacher

        $dec = FeeBreakdown::for($ali->fresh(), 2026, 12);
        $this->assertSame([350.0, 120.0], [$dec['daycare']['amount'], $dec['transport']['amount']]);
        $jan = FeeBreakdown::for($ali->fresh(), 2027, 1);
        // December has 23 weekdays: RM350 x 2 / 23 = RM30.43, RM120 x 2 / 23 = RM10.43 (rounded once).
        $this->assertSame([319.57, 109.57], [$jan['daycare']['amount'], $jan['transport']['amount']]);
        $this->assertSame('leave Dec 2026 (2 days) -RM30.43', FeeBreakdown::creditNote($jan['daycare']));
        $this->assertSame(109.57, $ali->fresh()->monthlyCharges(2027, 1)['transport']);
    }

    public function test_paid_in_advance_later_days_go_on_the_next_unpaid_bill_once_and_go_when_cancelled(): void
    {
        $ali = $this->student(['daycare' => 1, 'daycare_fee' => 350]);
        $this->leave($ali, '2026-12-22', '2026-12-22');
        $jan = $this->pay($ali, $this->month('01'), 334.78, '2026-12-23'); // took the 22nd off
        $this->assertSame(['2026-12' => 1], $jan->leave_days_used);
        $this->assertSame(['Dec 2026'], array_column(FeeBreakdown::for($ali->fresh(), 2027, 1)['daycare']['credits'], 'month')); // the paid bill shows what it took

        $late = $this->leave($ali, '2026-12-28', '2026-12-29'); // after January was paid
        foreach ([1, 2] as $time) { // worked out again: still 2 days, never 3
            $feb = FeeBreakdown::for($ali->fresh(), 2027, 2)['daycare'];
            $this->assertSame([['Dec 2026', 2]], array_map(fn ($c) => [$c['month'], $c['days']], $feb['credits']));
        }

        $late->unmarkAttendance(); // cancelled before February is paid: the credit goes
        $this->assertSame(350.0, FeeBreakdown::for($ali->fresh(), 2027, 2)['daycare']['amount']);

        $this->leave($ali, '2026-12-30', '2026-12-30');
        $feb = $this->pay($ali, $this->month('02'), 334.78, '2026-12-23');
        $this->assertSame(['2026-12' => 1], $feb->leave_days_used);
        $this->assertSame([], FeeBreakdown::for($ali->fresh(), 2027, 3)['daycare']['credits']); // never twice
    }

    public function test_with_two_months_paid_in_advance_the_credit_lands_on_the_third(): void
    {
        $ali = $this->student(['daycare' => 1, 'daycare_fee' => 300]);
        $this->pay($ali, $this->month('01'), 300, '2026-12-23');
        $this->pay($ali, $this->month('02'), 300, '2026-12-23');
        Carbon::setTestNow('2027-01-20 10:00');
        $this->leave($ali, '2027-01-18', '2027-01-19'); // 2 days in January

        $this->assertSame(300.0, FeeBreakdown::for($ali->fresh(), 2027, 2)['daycare']['amount']); // paid: never changes
        $mar = FeeBreakdown::for($ali->fresh(), 2027, 3)['daycare'];
        $this->assertSame([['Jan 2027', 2]], array_map(fn ($c) => [$c['month'], $c['days']], $mar['credits']));

        $this->pay($ali, $this->month('03'), $mar['amount'], '2027-01-20');
        $this->assertSame([], FeeBreakdown::for($ali->fresh(), 2027, 4)['daycare']['credits']);
    }

    public function test_a_bill_paid_before_this_rule_kept_its_own_months_days(): void
    {
        Setting::set('bill_next_month_since', '2026-12-23 12:00:00'); // the December bill was paid before it
        $ali = $this->student(['daycare' => 1, 'daycare_fee' => 350]);
        DaycareAttendance::create(['student_id' => $ali->id, 'date' => '2026-12-01', 'status' => 'absent']);
        // Paid before this rule: nothing kept on it.
        Account::withoutEvents(fn () => Account::create(['student_id' => $ali->id, 'account_month_id' => $this->month('12', '2026')->id, 'tuition' => 334.78, 'total' => 334.78, 'paid' => now()]));
        Carbon::setTestNow('2026-12-28 10:00');
        DaycareAttendance::create(['student_id' => $ali->id, 'date' => '2026-12-28', 'status' => 'absent']);
        // 1 Dec was already off the December bill; only 28 Dec comes off January.
        $this->assertSame([['Dec 2026', 1]], array_map(fn ($c) => [$c['month'], $c['days']], FeeBreakdown::for($ali->fresh(), 2027, 1)['daycare']['credits']));
    }

    public function test_days_off_of_a_stopped_service_come_off_the_total_and_the_rest_goes_on(): void
    {
        Setting::set('bill_next_month_since', '2026-11-01 00:00:00');
        $ali = $this->student(['daycare' => 1, 'daycare_fee' => 345]);
        foreach (['2026-12-01', '2026-12-02', '2026-12-03'] as $d) {
            DaycareAttendance::create(['student_id' => $ali->id, 'date' => $d, 'status' => 'absent']);
        }
        Account::create(['student_id' => $ali->id, 'account_month_id' => $this->month('12', '2026')->id, 'tuition' => 345, 'total' => 345, 'paid' => now()]);
        // From January only transport: the December days (345 / 23 x 3 = RM45) can not come off daycare.
        $ali->forceFill(['daycare' => 0, 'transport' => 1, 'transport_fee' => 20])->save();
        $jan = Account::create(['student_id' => $ali->id, 'account_month_id' => $this->month('01')->id]);
        $feb = Account::create(['student_id' => $ali->id, 'account_month_id' => $this->month('02')->id]);

        $this->actingAs($this->admin)->get(route('account_month.edit', $this->month('01')))->assertOk()->assertSee(__('Credit'));
        $jan = $jan->fresh();
        // Transport RM20 (no transport on the December bill: its days off do not come off it), all taken by the credit; RM25 left.
        $this->assertEquals([20, 20, 25, 0], [(float) $jan->transport, (float) $jan->credit, (float) $jan->credit_left, (float) $jan->total]);

        // The RM25 left goes on February's bill, once, also after January is paid.
        $this->post(route('account_month.pay', $this->month('01')), ['account_id' => $jan->id, 'paid_date' => '2026-12-23'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get(route('account_month.edit', $this->month('02')))->assertOk();
        $feb = $feb->fresh();
        $this->assertEquals([20, 20, 5, 0], [(float) $feb->transport, (float) $feb->credit, (float) $feb->credit_left, (float) $feb->total]);
        $this->assertEquals(['2026-12' => 3], $jan->fresh()->leave_days_used);

        // Marked not paid again: it keeps no days.
        $this->post(route('account_month.cell', $this->month('01')), ['account_id' => $jan->id, 'field' => 'paid', 'value' => 'no']);
        $this->assertSame([], $jan->fresh()->leave_days_used);
    }

    public function test_credit_has_its_own_report_line_and_a_receipt_takes_no_more_than_its_items(): void
    {
        $ali = $this->student(['daycare' => 1, 'daycare_fee' => 100]);
        $bill = Account::create(['student_id' => $ali->id, 'account_month_id' => $this->month('01')->id,
            'tuition' => 100, 'transport' => 20, 'credit' => 30, 'total' => 90, 'paid' => now(), 'receipt_no' => '2026120001']);

        $this->assertEquals(['daycare' => 100, 'transport' => 20, 'credit' => -30], FeeBreakdown::services($bill->fresh()));

        $this->actingAs($this->admin)->postJson(route('receipt.pdfDetails'), ['account_id' => $bill->id, 'selected_field' => ['tuition', 'transport']])
            ->assertOk()->assertJsonPath('total', 90);
        // Only transport: the credit stops at RM20, the receipt is never below zero.
        $this->actingAs($this->admin)->postJson(route('receipt.pdfDetails'), ['account_id' => $bill->id, 'selected_field' => ['transport']])
            ->assertOk()->assertJsonPath('total', 0);
    }

    public function test_an_old_way_bill_of_the_switch_month_is_worked_out_once_more_when_opened_later(): void
    {
        Setting::set('bill_next_month_since', '2026-12-23 12:00:00');
        $ali = $this->student(['daycare' => 1, 'daycare_fee' => 350]);
        DaycareAttendance::create(['student_id' => $ali->id, 'date' => '2026-12-01', 'status' => 'absent']);
        // December's bill was worked out the old way (its own day off taken) and is still unpaid.
        $dec = Account::create(['student_id' => $ali->id, 'account_month_id' => $this->month('12', '2026')->id, 'tuition' => 334.78, 'total' => 334.78]);
        $jan = Account::create(['student_id' => $ali->id, 'account_month_id' => $this->month('01')->id, 'tuition' => 350, 'total' => 350]);

        Carbon::setTestNow('2027-01-05 10:00');
        $this->actingAs($this->admin)->get(route('account_month.edit', $this->month('12', '2026')))->assertOk();
        $this->assertEquals([350, []], [(float) $dec->fresh()->tuition, $dec->fresh()->leave_days_used]); // full, marked
        $this->actingAs($this->admin)->get(route('account_month.edit', $this->month('01')))->assertOk();
        $this->assertEquals(334.78, (float) $jan->fresh()->tuition); // the day off counted once, on January

        // Only once: a typed change to December stays.
        $dec->fresh()->update(['tuition' => 300]);
        $this->actingAs($this->admin)->get(route('account_month.edit', $this->month('12', '2026')))->assertOk();
        $this->assertEquals(300, (float) $dec->fresh()->tuition);
    }

    public function test_lunch_only_student_parent_leave_takes_lunch_off_next_month(): void
    {
        $ali = $this->student(['daycare' => 0, 'lunch' => 1, 'lunch_fee' => 100]);
        $this->leave($ali, '2027-01-11', '2027-01-12');
        $this->assertSame(2, DaycareAttendance::where('student_id', $ali->id)->where('status', 'leave')->count());
        $this->assertSame(100.0, FeeBreakdown::for($ali->fresh(), 2027, 1)['lunch']['amount']);
        $this->assertSame(round(100 - 100 * 2 / Setting::weekdaysIn(2027, 1), 2), FeeBreakdown::for($ali->fresh(), 2027, 2)['lunch']['amount']);
    }
}
