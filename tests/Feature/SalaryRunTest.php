<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Salary;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Month-end salary on one page, a short form, no duplicates. */
class SalaryRunTest extends TestCase
{
    use RefreshDatabase;

    public function test_run_month_creates_filled_salaries_once(): void
    {
        $branch = Branch::orderBy('id')->value('id');
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = $branch;
        $admin->save();
        $amy = new User(['name' => 'Amy Teacher', 'username' => 'amy_'.uniqid(), 'role' => 'teacher', 'is_active' => 1, 'password' => 'x',
            'basic_salary' => 2000]);
        $amy->branch_id = $branch;
        $amy->save();
        $ben = new User(['name' => 'Ben Teacher', 'username' => 'ben_'.uniqid(), 'role' => 'teacher', 'is_active' => 1, 'password' => 'x']);
        $ben->branch_id = $branch;
        $ben->save();
        // Payroll is for the superadmin only; an admin is a login only and has no salary.
        $this->actingAs(User::forceCreate(['name' => 'Owner', 'username' => 'owner_'.uniqid(), 'role' => 'superadmin', 'is_active' => 1, 'password' => 'x']));

        $this->get(route('salary.index'))->assertOk()->assertSee('New month')->assertSee(route('salary.run', ['month' => now()->subMonthNoOverflow()->format('Y-m')]));
        $this->get(route('dashboard'))->assertSeeInOrder([route('account_month.index'), route('payment.index'), route('user.index'), route('salary.index'), route('leave.index')]);   // Finance, then Teachers

        // Opening a month fills everyone in: basic, EPF etc. worked out, no Create step.
        $this->get(route('salary.run', ['month' => '2026-11']))->assertOk()->assertSee('Amy Teacher')->assertSee('2,000.00')->assertDontSee('Create salaries')->assertSee('fa-pencil-alt', false);
        $s = Salary::where('user_id', $amy->id)->sole();
        $this->assertSame(2, Salary::count());   // Amy and Ben: admins are not on the payroll
        $this->post(route('salary.add_one', $admin), ['year_month' => '2026-11'])->assertForbidden();

        // Click-to-change amounts: overtime, bonus, advance; totals follow.
        foreach (['overtime' => 50, 'extra' => 100, 'advance' => 30] as $field => $value) {
            $this->postJson(route('salary.cell', $s), ['field' => $field, 'value' => $value])->assertOk();
        }
        $this->postJson(route('salary.cell', $s), ['field' => 'basic', 'value' => 1])->assertUnprocessable();
        $s->refresh();
        $this->assertEquals(2050, $s->gross_pay);       // 2000 + 50 overtime
        // EPF on 2,100 (bonus, no overtime). SOCSO and EIS on 2,050 (overtime, no bonus).
        $this->assertEquals([231, 10.25, 4.1, 273, 35.85, 4.1], [$s->epf, $s->socso, $s->employee_s_p, $s->employer_epf, $s->employer_socso, $s->employer_s_p]);
        $this->assertEquals(275.35, $s->total_deduction);   // + 30 advance
        $this->assertEquals(1874.65, $s->net_pay);          // 2050 - 275.35 + 100
        $this->assertEquals(2462.95, $s->employer_total_paid);   // 2050 + 100 bonus + 312.95 employer EPF, SOCSO, EIS

        // A removed row is not brought back; it gets an Add button instead.
        $benPay = Salary::where('user_id', $ben->id)->sole();
        $this->post(route('salary.destroy', $benPay))->assertRedirect(route('salary.run', ['month' => '2026-11']));
        $this->get(route('salary.run', ['month' => '2026-11']))->assertSee('No salary this month.')->assertSee(route('salary.add_one', $ben));
        $this->assertSame(0, Salary::where('user_id', $ben->id)->count());
        $this->post(route('salary.add_one', $ben), ['year_month' => '2026-11']);
        $this->post(route('salary.add_one', $ben), ['year_month' => '2026-11']);
        $this->assertSame(1, Salary::where('user_id', $ben->id)->count());

        // Salary list: one row per month with its totals and an Open button.
        $this->get(route('salary.index'))->assertOk()->assertSee('November')->assertSee('<td>2026</td>', false)->assertSee('1,874.65')
            ->assertSee(route('salary.run', ['month' => '2026-11']))->assertSee(route('salary.run', ['month' => '2026-12']));   // New month = the next one

        // The single form refuses a second salary for the same month, and shows the short layout.
        $this->post(route('salary.store'), ['user_id' => $amy->id, 'year_month' => '2026-11', 'payment_date' => '2026-12-05', 'basic' => 1])
            ->assertSessionHasErrors('year_month');
        $this->get(route('salary.create'))->assertOk()->assertSee('Bonus')->assertSee('data-sum="net_pay"', false)->assertSee('data-sum="employer_total_paid"', false)->assertDontSee('Fill basic salary');

        // Tick Paid: bank + date, back to the month; the row shows date and bank; untick undoes it.
        $bank = \App\Models\BankAccount::create(['bank_id' => 1, 'account_name' => 'Centre', 'capital' => 0, 'amount' => 0]);
        $this->post(route('salary.mark_paid', $s), ['bank_account_id' => $bank->id, 'paid_date' => '2026-12-05', 'to' => 'month'])
            ->assertRedirect(route('salary.run', ['month' => '2026-11']));
        $this->assertTrue($s->fresh()->isPaid());
        $this->assertSame(-2462.95, (float) $bank->fresh()->amount);
        $this->get(route('salary.run', ['month' => '2026-11']))->assertSee('05 Dec')->assertSee('Centre')->assertSee('Payslip')->assertDontSee('>Receipt<', false);
        $this->postJson(route('salary.cell', $s), ['field' => 'overtime', 'value' => 1])->assertStatus(422);   // paid: locked
        $this->post(route('salary.pdfDetails'), ['salary_id' => $s->id])->assertOk();   // payslip once paid
        $this->post(route('salary.mark_unpaid', $s), ['to' => 'month'])->assertRedirect(route('salary.run', ['month' => '2026-11']));
        $this->assertFalse($s->fresh()->isPaid());
        $this->post(route('salary.pdfDetails'), ['salary_id' => $s->id])->assertStatus(422);   // no payslip while not paid
        $this->get(route('salary.run', ['month' => '2026-11']))->assertDontSee('openPDF({', false);
        $this->assertSame(0.0, (float) $bank->fresh()->amount);

        // Pay all not paid at once.
        $this->post(route('salary.pay_selected'), ['salary_ids' => Salary::pluck('id')->all(), 'bank_account_id' => $bank->id, 'paid_date' => '2026-12-05', 'year_month' => '2026-11'])
            ->assertRedirect(route('salary.run', ['month' => '2026-11']));
        $this->assertSame(0, Salary::whereNull('paid_at')->count());

        // Salary is not a manual expense category any more.
        $this->get(route('payment.create'))->assertDontSee('value="salary"', false);
    }

    public function test_joining_or_leaving_mid_month_is_paid_by_days_and_a_teacher_who_left_stays_on_that_months_sheet(): void
    {
        \Carbon\Carbon::setTestNow('2027-01-20 09:00');
        $branch = Branch::orderBy('id')->value('id');
        $user = function (string $name, array $more = [], string $role = 'teacher') use ($branch) {
            $u = new User($more + ['name' => $name, 'username' => $name.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x', 'basic_salary' => 3100]);
            $u->branch_id = $branch;
            $u->save();

            return $u;
        };
        $admin = $user('Boss', [], 'admin');
        $old = $user('Old', ['join_date' => '2026-01-01']);
        $new = $user('New', ['join_date' => '2026-12-22']);                 // 10 of 31 days
        $later = $user('Later', ['join_date' => '2027-01-04']);             // not here yet in December
        $gone = $user('Gone', ['is_active' => 0]);                          // left long ago, nothing known
        $this->actingAs($admin);
        $save = fn (User $u, array $more) => $this->post(route('user.update', $u), $more + ['name' => $u->name, 'is_active' => 1, 'basic_salary' => 3100,
            'join_date' => $u->join_date?->toDateString()])->assertRedirect()->assertSessionHasNoErrors();

        // Made Inactive: the last day is filled in (today) and can be changed.
        $left = $user('Left', ['join_date' => '2026-01-01']);
        $save($left, ['is_active' => 0]);
        $this->assertSame('2027-01-20', $left->fresh()->last_day->toDateString());
        $save($left, ['is_active' => 0, 'last_day' => '2026-12-15']);       // 15 of 31 days

        $this->get(route('salary.run', ['month' => '2026-12']))->assertOk()->assertSee('Left 15 Dec 2026')->assertSee('10/31 days')->assertSee('15/31 days');
        $basic = fn (User $u) => ($s = Salary::where('user_id', $u->id)->where('month', '12')->first()) ? (float) $s->basic : null;
        $this->assertSame([3100.0, 1000.0, null, null, 1500.0], array_map($basic, [$old, $new, $later, $gone, $left]));
        $this->getJson(route('salary.prefill', ['user_id' => $new->id, 'year_month' => '2026-12']))->assertJson(['basic' => '1000.00']);
        $this->getJson(route('salary.prefill', ['user_id' => $new->id, 'year_month' => '2027-01']))->assertJson(['basic' => '3100.00']);

        // Another last day: the unpaid salary follows (EPF too), but not one the admin typed.
        $save($left, ['is_active' => 0, 'last_day' => '2026-12-20']);
        $s = Salary::where('user_id', $left->id)->sole();
        $this->assertEquals([2000, 220], [$s->basic, $s->epf]);
        $s->update(['basic' => 1800]);
        $save($left, ['is_active' => 0, 'last_day' => '2026-12-21']);
        $this->assertEquals(1800, $s->fresh()->basic);

        // January: Left is gone from the list. Active again: no last day any more.
        $this->get(route('salary.run', ['month' => '2027-01']))->assertOk();
        $this->assertSame(0, Salary::where('user_id', $left->id)->where('month', '01')->count());
        $save($left, ['is_active' => 1, 'last_day' => '2026-12-21']);
        $this->assertNull($left->fresh()->last_day);
        $this->post(route('user.update', $old), ['name' => 'Old', 'is_active' => 1, 'join_date' => '2026-01-01', 'last_day' => '2025-01-01'])->assertSessionHasErrors('last_day');
        \Carbon\Carbon::setTestNow();
    }
}
