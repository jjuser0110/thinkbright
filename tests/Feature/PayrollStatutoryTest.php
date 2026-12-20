<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Salary;
use App\Models\User;
use App\Support\Statutory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** EPF, SOCSO and EIS filled in by themselves, typed amounts kept, parents never on the payroll. */
class PayrollStatutoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->person('Owner', 'superadmin'));
    }

    private function person(string $name, string $role, array $more = []): User
    {
        return User::forceCreate(['name' => $name, 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x',
            'branch_id' => $role === 'superadmin' ? null : Branch::orderBy('id')->value('id')] + $more);
    }

    private function amounts(Salary $s): array
    {
        return array_map('floatval', $s->fresh()->only(Statutory::FIELDS));
    }

    public function test_new_month_is_filled_in_without_parents_and_typed_amounts_stay(): void
    {
        $amy = $this->person('Amy Teacher', 'teacher', ['basic_salary' => 2800, 'ic' => '900101145678']);
        $old = $this->person('Old Teacher', 'teacher', ['basic_salary' => 2800, 'ic' => '600101145678']);
        $this->person('Some Parent', 'parent');

        $this->get(route('salary.run', ['month' => '2026-11']))->assertOk()->assertSee('308.00')->assertDontSee('Some Parent');
        $this->assertSame(2, Salary::count());
        $salary = Salary::where('user_id', $amy->id)->sole();
        $this->assertEquals(Statutory::amounts(['basic' => 2800]), $this->amounts($salary));
        $this->assertEquals(2800 - 308 - 13.75 - 5.5, $salary->net_pay);
        $this->assertNull(Salary::where('user_id', $old->id)->sole()->epf);   // 60 or older: typed by hand

        // Typed by hand: stays when overtime changes; the automatic ones follow.
        $this->post(route('salary.update', $salary), ['user_id' => $amy->id, 'year_month' => '2026-11', 'payment_date' => '2026-12-05', 'basic' => 2800, 'epf' => 400,
            'socso' => 13.75, 'employee_s_p' => 5.5, 'employer_epf' => 364, 'employer_socso' => 48.15, 'employer_s_p' => 5.5])->assertRedirect();
        $this->postJson(route('salary.cell', $salary), ['field' => 'overtime', 'value' => 100])->assertOk();
        $this->assertEquals(['epf' => 400.0, 'socso' => 14.25, 'employee_s_p' => 5.7, 'employer_epf' => 364.0, 'employer_socso' => 49.85, 'employer_s_p' => 5.7], $this->amounts($salary));
        $this->get(route('salary.run', ['month' => '2026-11']))->assertSee('Manual (automatic: 308.00)');
        $this->get(route('salary.edit', $salary))->assertOk()->assertSee('data-use-auto="epf"', false)->assertSee('Company cost');

        // Emptied = automatic again; 0 = none.
        $this->post(route('salary.update', $salary), ['user_id' => $amy->id, 'year_month' => '2026-11', 'basic' => 2800, 'epf' => '', 'socso' => 0]);
        $this->assertEquals([308.0, 0.0], [$this->amounts($salary)['epf'], $this->amounts($salary)['socso']]);
    }

    public function test_paid_and_existing_rows_do_not_change_by_themselves(): void
    {
        $amy = $this->person('Amy Teacher', 'teacher', ['basic_salary' => 2800]);
        $row = fn (string $ym) => ['user_id' => $amy->id, 'year_month' => $ym, 'year' => substr($ym, 0, 4), 'month' => substr($ym, 5), 'payment_date' => $ym.'-28', 'basic' => 2800];
        $unpaid = Salary::make($row('2026-10'))->fillTotals();
        $unpaid->save();
        $paid = Salary::make($row('2026-09'))->fillTotals();
        $paid->save();
        $paid->forceFill(['paid_at' => '2026-09-30'])->save();

        foreach (['2026-10', '2026-09'] as $month) {
            $this->get(route('salary.run', ['month' => $month]))->assertOk();
        }
        $this->get(route('salary.edit', $paid))->assertOk();
        $this->assertNull($unpaid->fresh()->epf);
        $this->post(route('salary.update', $paid), $row('2026-09'))->assertRedirect();
        $this->assertNull($paid->fresh()->epf);
        $this->post(route('salary.update', $unpaid), $row('2026-10'))->assertRedirect();   // opened and saved
        $this->assertEquals(308, $unpaid->fresh()->epf);
    }

    public function test_staff_form_switches_and_own_percent(): void
    {
        $amy = $this->person('Amy Teacher', 'teacher', ['basic_salary' => 2800, 'epf' => 111]);   // the old RM column is no longer used
        $old = $this->person('Old Teacher', 'teacher', ['basic_salary' => 5500, 'ic' => '600101145678']);
        $ben = $this->person('Ben Teacher', 'teacher', ['basic_salary' => 2800]);
        $this->get(route('user.create'))->assertOk()->assertSee('placeholder="Default 13%"', false)->assertSee('placeholder="Default 1.75%"', false)->assertSee('type="text" inputmode="decimal"', false);
        $this->get(route('user.edit', $amy))->assertOk()->assertSee('name="contributions[epf]" value="1" checked', false)->assertDontSee('name="epf"', false)->assertSee('data-group="epf"', false)->assertDontSee('Estimated pay')->assertDontSee('Company cost')
            ->assertDontSee('Earns the handling')->assertDontSee('Commission from completed')->assertDontSee('Filled into a new payslip');

        $save = fn (User $u, array $own) => $this->post(route('user.update', $u), ['name' => $u->name, 'role' => 'teacher', 'is_active' => 1,
            'basic_salary' => $u->basic_salary, 'contributions' => $own + ['form' => 1]]);
        $save($amy, ['epf_employee' => 9, 'socso' => 1, 'socso_employee' => 1, 'socso_employer' => 0, 'sip' => 1])->assertSessionHasNoErrors();   // EPF off
        $save($old, ['epf' => 1, 'epf_employee' => 0, 'epf_employer' => 4, 'socso' => 1])->assertSessionHasNoErrors();
        $save($ben, ['epf' => 1, 'epf_employee' => 2, 'epf_employer' => 2, 'socso' => 1, 'sip' => 1])->assertSessionHasNoErrors();
        $save($ben, ['epf' => 1, 'epf_employee' => 200])->assertSessionHasErrors('contributions.epf_employee');
        $this->assertEquals([false, 9], [Statutory::own($amy->id)['epf'], Statutory::own($amy->id)['epf_employee']]);   // kept while off
        $this->assertEquals(111, $amy->fresh()->epf);
        $this->get(route('user.show', $amy))->assertOk()->assertSee('Off');

        $this->get(route('salary.run', ['month' => '2026-11']))->assertOk()->assertDontSee('Manual (automatic');
        $s = Salary::where('user_id', $amy->id)->sole();
        $this->assertEquals(['epf' => 0.0, 'socso' => 27.5, 'employee_s_p' => 5.5, 'employer_epf' => 0.0, 'employer_socso' => 0.0, 'employer_s_p' => 5.5], $this->amounts($s));
        $this->assertEquals(2767, $s->net_pay);
        $s = Salary::where('user_id', $old->id)->sole();   // 60 or older: own EPF %, also above RM5,000; SOCSO typed by hand; EIS off
        $this->assertEquals([0, 220, null, 0], [$s->epf, $s->employer_epf, $s->socso, $s->employee_s_p]);
        $s = Salary::where('user_id', $ben->id)->sole();
        $this->assertEquals([56, 56, 13.75], [$s->epf, $s->employer_epf, $s->socso]);

        // Added with a new person; an admin can also set them.
        $this->post(route('user.store'), ['name' => 'New One', 'username' => 'new_one', 'password' => 'start-pass-1', 'role' => 'admin', 'is_active' => 1, 'contributions' => ['form' => 1, 'sip' => 1]])->assertSessionHasNoErrors();
        $this->assertSame('teacher', User::where('username', 'new_one')->sole()->role);   // a posted role is ignored
        $this->assertFalse(Statutory::own(User::where('username', 'new_one')->sole()->id)['epf']);
        $this->actingAs($this->person('Branch Admin', 'admin'));
        $this->get(route('user.create'))->assertOk()->assertSee('contributions[epf]', false);
        $this->get(route('user.edit', $amy))->assertOk()->assertSee('contributions[epf]', false)->assertSee('name="basic_salary"', false);
        $save($amy, ['epf' => 1, 'epf_employee' => 10])->assertSessionHasNoErrors();
        $this->assertEquals([true, 10], [Statutory::own($amy->id)['epf'], Statutory::own($amy->id)['epf_employee']]);
        $this->assertEquals(2800, $amy->fresh()->basic_salary);

        // A superadmin's are for a superadmin only.
        $boss = $this->person('Other Owner', 'superadmin');
        $this->assertFalse(Statutory::canSet(auth()->user(), $boss));
        $this->get(route('user.edit', $boss))->assertDontSee('contributions[', false);
        $save($boss, []);
        $this->assertTrue(Statutory::own($boss->id)['epf']);
    }

    /** The default rates are in the code only: no page, and values saved by the old page are ignored. */
    public function test_default_rates_are_constants_without_a_setting_page(): void
    {
        $this->assertEquals(['epf_employee' => 11, 'epf_employer' => 13, 'epf_employer_high' => 12, 'socso_employee' => 0.5, 'socso_employer' => 1.75,
            'sip_employee' => 0.2, 'sip_employer' => 0.2, 'ceiling' => 6000], Statutory::DEFAULTS);
        \App\Models\Setting::set('payroll_epf_employee', '9');
        $amy = $this->person('Amy', 'teacher');
        $this->assertEquals(11, Statutory::config($amy)['epf_employee']);

        $this->actingAs($this->person('Owner', 'superadmin'));
        $this->get('/payroll-setting')->assertNotFound();
        $this->get(route('user.index'))->assertOk()->assertDontSee('Payroll Setting');
        $this->get(route('user.edit', $amy))->assertOk()->assertSee('placeholder="Default 11%', false);

        Statutory::saveOwn($amy->id, ['epf_employee' => 8] + Statutory::own($amy->id));
        $this->assertEquals([8, 13], [Statutory::config($amy)['epf_employee'], Statutory::config($amy)['epf_employer']]);
    }
}
