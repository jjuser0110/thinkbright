<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Salary;
use App\Models\User;
use App\Support\Payroll;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admins have Payroll for the staff of their own branch; a superadmin's pay and the payroll report are for the superadmin. */
class PayrollSuperadminOnlyTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, ?int $branch, array $extra = []): User
    {
        $u = new User(['name' => ucfirst($role).' Person', 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $u->forceFill($extra)->branch_id = $branch;
        $u->save();

        return $u;
    }

    public function test_admin_opens_payroll_but_not_reports(): void
    {
        $branch = Branch::orderBy('id')->value('id');
        $admin = $this->user('admin', $branch);

        $this->actingAs($admin)->get(route('salary.index'))->assertOk();
        $this->get(route('report.index', ['type' => 'payroll']))->assertForbidden();
        $this->get(route('report.index'))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertSee(route('salary.index'));

        $this->actingAs($this->user('superadmin', null))->get(route('salary.index'))->assertOk();
        $this->get(route('report.index', ['type' => 'payroll']))->assertOk();
        $this->get(route('dashboard'))->assertOk()->assertSee(route('salary.index'));
    }

    public function test_admin_sees_salary_expense_without_the_persons_name(): void
    {
        $branch = Branch::orderBy('id')->value('id');
        $amy = $this->user('teacher', $branch, ['name' => 'Amy Zhang']);
        $account = BankAccount::create(['bank_id' => 1, 'account_name' => 'Centre', 'capital' => 0, 'amount' => 0]);
        $salary = Salary::create(['user_id' => $amy->id, 'year_month' => '2026-12', 'month' => '12', 'year' => '2026', 'payment_date' => '2026-12-31', 'employer_total_paid' => 900]);
        $salary->branch_id = $branch;
        $salary->save();
        Payroll::markPaid($salary, $account->id, '2026-12-31');

        $this->actingAs($this->user('admin', $branch));
        $this->get(route('payment.index', ['month' => '2026-12']))->assertOk()->assertSee('Salaries')->assertSee('900')
            ->assertDontSee('Amy Zhang')->assertDontSee(route('salary.pay', $salary));
        $this->get(route('bank_account.transaction', $account))->assertOk()->assertSee('Salaries')->assertSee('900')->assertDontSee('Amy Zhang')->assertDontSee(route('salary.pay', $salary));
        $this->get(route('payment.edit', Payroll::expense($salary)))->assertRedirect(route('payment.index'));

        $this->actingAs($this->user('superadmin', null));
        $this->get(route('payment.index', ['month' => '2026-12']))->assertOk()->assertSee('Amy Zhang')->assertSee(route('salary.pay', $salary));
    }

    public function test_admin_sets_the_pay_of_staff_but_not_of_a_superadmin(): void
    {
        $branch = Branch::orderBy('id')->value('id');
        $amy = $this->user('teacher', $branch, ['basic_salary' => 2000, 'epf' => 100]);

        $this->actingAs($this->user('admin', $branch));
        $this->get(route('user.edit', $amy))->assertOk()->assertSee('name="basic_salary"', false)->assertSee('name="allowances"', false);
        $this->get(route('user.index'))->assertOk()->assertDontSee('Basic salary');
        $this->post(route('user.update', $amy), ['name' => 'Amy New', 'basic_salary' => 9999, 'epf' => 1, 'is_active' => 1, 'no_of_annual_leave' => 14])->assertRedirect();
        $amy->refresh();
        $this->assertSame('Amy New', $amy->name);
        $this->assertSame(14, (int) $amy->no_of_annual_leave);
        $this->assertEquals(9999, $amy->basic_salary);
        $this->assertEquals(100, $amy->epf);   // the old RM column is not on the form

        $boss = $this->user('superadmin', $branch, ['basic_salary' => 5000]);
        $this->get(route('user.edit', $boss))->assertDontSee('name="basic_salary"', false);
        $this->post(route('user.update', $boss), ['name' => $boss->name, 'basic_salary' => 1, 'is_active' => 1, 'contributions' => ['form' => 1]]);
        $this->assertEquals(5000, $boss->fresh()->basic_salary);
        $this->assertTrue(\App\Support\Statutory::own($boss->id)['epf']);

        $this->actingAs($this->user('superadmin', null));
        $this->get(route('user.edit', $amy))->assertOk()->assertSee('name="basic_salary"', false);
        $this->post(route('user.update', $amy), ['name' => 'Amy New', 'role' => 'teacher', 'basic_salary' => 2500, 'is_active' => 1])->assertRedirect();
        $this->assertEquals(2500, $amy->fresh()->basic_salary);
    }

    public function test_admin_runs_payroll_for_own_branch_staff_but_never_a_superadmin(): void
    {
        $branch = Branch::orderBy('id')->value('id');
        $other = Branch::create(['name' => 'Other Branch', 'code' => 'OTH'])->id;
        $amy = $this->user('teacher', $branch, ['name' => 'Amy Zhang', 'basic_salary' => 2800]);
        $far = $this->user('teacher', $other, ['name' => 'Far Teacher', 'basic_salary' => 1000]);
        $boss = $this->user('superadmin', $branch, ['name' => 'Big Boss']);
        $make = function (User $u, ?int $b) {
            $s = Salary::make(['user_id' => $u->id, 'year_month' => '2026-10', 'month' => '10', 'year' => '2026', 'payment_date' => '2026-10-31', 'basic' => 7777])->fillTotals();
            $s->branch_id = $b;
            $s->save();

            return $s;
        };
        $bossPay = $make($boss, $branch);
        $farPay = $make($far, $other);
        $amyPay = $make($amy, $branch);
        $account = fn (int $b) => tap(BankAccount::create(['bank_id' => 1, 'account_name' => 'Acc '.$b, 'capital' => 0, 'amount' => 0]), fn ($a) => $a->forceFill(['branch_id' => $b])->save());
        [$mine, $theirs] = [$account($branch), $account($other)];

        $this->actingAs($this->user('admin', $branch));
        $this->get(route('salary.run', ['month' => '2026-10']))->assertOk()->assertSee('Amy Zhang')->assertDontSee('Big Boss')->assertDontSee('Far Teacher');
        $this->get(route('salary.index'))->assertOk()->assertSee('7,777.00')->assertDontSee('15,554.00');
        $this->get(route('salary.create'))->assertOk()->assertSee('Amy Zhang')->assertDontSee('Big Boss')->assertDontSee('Far Teacher');
        $this->get(route('user.show', $amy))->assertOk()->assertSee(route('salary.edit', $amyPay));

        // Another branch's or a superadmin's salary: nothing opens, nothing changes.
        foreach ([$bossPay, $farPay] as $s) {
            $this->get(route('salary.edit', $s))->assertNotFound();
            $this->get(route('salary.pay', $s))->assertNotFound();
            $this->post(route('salary.destroy', $s))->assertNotFound();
            $this->post(route('salary.update', $s), ['user_id' => $s->user_id, 'year_month' => '2026-10', 'basic' => 1])->assertNotFound();
            $this->post(route('salary.mark_paid', $s), ['paid_date' => '2026-10-31'])->assertNotFound();
            $this->postJson(route('salary.cell', $s), ['field' => 'extra', 'value' => 5])->assertNotFound();
            $this->postJson(route('salary.pdfDetails'), ['salary_id' => $s->id])->assertNotFound();
        }
        foreach ([$boss, $far] as $u) {
            $this->getJson(route('salary.prefill', ['user_id' => $u->id, 'year_month' => '2026-11']))->assertForbidden();
            $this->post(route('salary.store'), ['user_id' => $u->id, 'year_month' => '2026-11'])->assertForbidden();
            $this->post(route('salary.update', $amyPay), ['user_id' => $u->id, 'year_month' => '2026-10'])->assertForbidden();
        }
        $this->post(route('salary.pay_selected'), ['salary_ids' => [$bossPay->id, $farPay->id], 'paid_date' => '2026-10-31', 'year_month' => '2026-10']);
        $this->post(route('salary.mark_paid', $amyPay), ['paid_date' => '2026-10-31', 'bank_account_id' => $theirs->id])->assertSessionHasErrors('bank_account_id');
        $this->assertSame(0, Salary::withoutGlobalScopes()->whereNotNull('paid_at')->count());
        $this->post(route('salary.destroy_month', '2026-10'));
        $this->assertNotNull($bossPay->fresh());
        $this->assertNotNull(Salary::allBranches()->find($farPay->id));
        $this->assertNull(Salary::find($amyPay->id));

        // Own staff: create, pay from the own bank account, payslip.
        $this->post(route('salary.store'), ['user_id' => $amy->id, 'year_month' => '2026-11', 'payment_date' => '2026-11-30', 'basic' => 2800])->assertRedirect();
        $new = Salary::where('user_id', $amy->id)->where('year_month', '2026-11')->sole();
        $this->post(route('salary.mark_paid', $new), ['paid_date' => '2026-11-30', 'bank_account_id' => $mine->id])->assertSessionHasNoErrors();
        $this->assertTrue($new->fresh()->isPaid());
        $this->postJson(route('salary.pdfDetails'), ['salary_id' => $new->id])->assertOk();

        // Teachers still have no Payroll.
        $this->actingAs($amy)->get(route('salary.index'))->assertForbidden();
    }
}
