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
        $this->assertEquals(2362.95, $s->employer_total_paid);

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
        $this->assertSame(-2362.95, (float) $bank->fresh()->amount);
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
}
