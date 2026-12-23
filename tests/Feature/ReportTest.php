<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\ExtraReceived;
use App\Models\Payment;
use App\Models\Salary;
use App\Models\Student;
use App\Models\User;
use App\Support\LunchList;
use App\Support\Payroll;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private Branch $main;
    private Branch $second;
    private User $admin;
    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->main = Branch::orderBy('id')->first();
        $this->second = Branch::create(['name' => 'Second branch', 'is_active' => true]);
        $this->admin = $this->user('admin', $this->main);
        $this->boss = $this->user('superadmin', null);

        $this->actingAs($this->admin);
        $month = AccountMonth::create(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $ali = Student::create(['name' => 'Ali', 'is_active' => 1]);
        $abu = Student::create(['name' => 'Abu', 'is_active' => 1]);
        Account::create(['student_id' => $ali->id, 'account_month_id' => $month->id, 'total' => 500, 'paid' => '2026-12-05']);
        Account::create(['student_id' => $abu->id, 'account_month_id' => $month->id, 'total' => 300]);
        ExtraReceived::create(['month' => '12', 'year' => '2026', 'title' => 'Hall rental', 'amount' => 200]);
        Payment::create(['month' => '12', 'year' => '2026', 'title' => 'Driver December', 'amount' => 400, 'category' => 'transport']);
        Payment::create(['month' => '12', 'year' => '2026', 'title' => 'TNB bill', 'amount' => 100, 'category' => 'electricity']);
        $salary = Salary::create(['user_id' => $this->admin->id, 'year_month' => '2026-12', 'month' => '12', 'year' => '2026', 'payment_date' => '2026-12-31', 'net_pay' => 1000, 'employer_total_paid' => 1100]);
        Payroll::markPaid($salary, null, '2026-12-31');
        LunchList::save(Carbon::parse('2026-12-07'), [$ali->id], [], 0, 5, null);

        // The second branch's money.
        $other = $this->user('admin', $this->second);
        $this->actingAs($other);
        Payment::create(['month' => '12', 'year' => '2026', 'title' => 'Second rent', 'amount' => 999, 'category' => 'rent']);
    }

    private function user(string $role, ?Branch $branch): User
    {
        $u = new User(['name' => ucfirst($role).' '.uniqid(), 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $u->branch_id = $branch?->id;
        $u->save();

        return $u;
    }

    public function test_one_branch_reports_for_the_superadmin_only(): void
    {
        $q = ['from' => '2026-12', 'to' => '2026-12', 'branch' => $this->main->id];
        $this->actingAs($this->admin)->get(route('report.index', $q))->assertForbidden();
        $this->actingAs($this->boss);

        // Summary: collected 500, extra 200, expenses 400 + 100 + lunch 5, salary 1100 (once), net 500+200-505-1100.
        $this->get(route('report.index', $q))->assertOk()
            ->assertSee('500.00')->assertSee('1,100.00')->assertSee('-905.00')->assertDontSee('999.00');
        $this->get(route('report.index', $q + ['type' => 'billing', 'status' => 'unpaid']))->assertOk()->assertSee('Abu')->assertDontSee('>Ali<', false);
        $this->get(route('report.index', $q + ['type' => 'income']))->assertOk()->assertSee('Hall rental');
        $this->get(route('report.index', $q + ['type' => 'expenses', 'category' => 'transport']))->assertOk()->assertSee('Driver December')->assertDontSee('TNB bill');
        $this->get(route('report.index', $q + ['type' => 'lunch']))->assertOk()->assertSee('5.00');
        $this->get(route('report.index', $q + ['type' => 'transport']))->assertOk()->assertSee('Driver December');
        $this->actingAs($this->boss)->get(route('report.index', $q + ['type' => 'payroll']))->assertOk()->assertSee('1,000.00')->assertSee('Paid');
    }

    public function test_superadmin_sees_all_branches_or_one_and_teachers_cannot(): void
    {
        $q = ['from' => '2026-12', 'to' => '2026-12', 'type' => 'expenses'];
        $this->actingAs($this->boss)->get(route('report.index', $q))->assertOk()->assertSee('All branches')->assertSee('Second rent')->assertSee('TNB bill');
        $this->actingAs($this->boss)->get(route('report.index', $q + ['branch' => $this->second->id]))->assertOk()->assertSee('Second rent')->assertDontSee('TNB bill');

        $this->actingAs($this->user('teacher', $this->main))->get(route('report.index'))->assertForbidden();
    }

    public function test_summary_lists_every_expense_and_adds_up(): void
    {
        $this->actingAs($this->boss)->post(route('branch.switch'), ['branch_id' => $this->main->id]);
        $html = $this->get(route('report.index', ['from' => '2026-12', 'to' => '2026-12']))->assertOk()
            ->assertSeeInOrder(['Money in', 'Fees collected', 'Other income', 'Total income', 'Money out', 'Salaries', 'Transport', 'Electricity', 'Total expenses', 'Net profit', 'Fees not collected yet'])
            ->assertSee('Nov 2026')->assertSee('last month')->assertSee('Change')->assertSee('Share')
            // Each line links to its list.
            ->assertSee(route('report.index', ['from' => '2026-12', 'to' => '2026-12', 'type' => 'transport']))
            ->assertSee(route('report.index', ['from' => '2026-12', 'to' => '2026-12', 'type' => 'expenses', 'category' => 'electricity']))
            ->getContent();
        // Lines add up: 1,100 salary + 400 transport + 100 electricity + 5 lunch = 1,605; 700 - 1,605 = -905.
        $this->assertStringContainsString('1,605.00', $html);
        $this->assertStringContainsString('-905.00', $html);

        $this->post(route('branch.switch'), []);
        // A range: one column per month and a total; the boss on all branches also gets a per-branch table.
        $this->actingAs($this->boss)->get(route('report.index', ['from' => '2026-11', 'to' => '2026-12']))->assertOk()
            ->assertSeeInOrder(['Nov 2026', 'Dec 2026', 'Total'])->assertSee('Compare branches')->assertSee('Money in')->assertSee('Second branch')->assertSee('999.00');
    }

    public function test_only_paid_salaries_are_money_out(): void
    {
        $this->actingAs($this->admin);
        // A second salary for December, not paid yet: shown apart, not in money out.
        Salary::create(['user_id' => $this->admin->id, 'year_month' => '2026-12', 'month' => '12', 'year' => '2026', 'net_pay' => 2000, 'employer_total_paid' => 2222]);
        $this->actingAs($this->boss)->post(route('branch.switch'), ['branch_id' => $this->main->id]);
        $html = $this->get(route('report.index', ['from' => '2026-12', 'to' => '2026-12']))->assertOk()
            ->assertSeeInOrder(['Total expenses', '1,605.00', 'Net profit', 'Fees not collected yet', 'Salaries not paid yet', '2,222.00'])
            ->getContent();
        $this->assertStringNotContainsString('3,827.00', $html);
    }

    public function test_billing_is_split_by_service_and_always_adds_up(): void
    {
        $this->actingAs($this->admin);
        $month = AccountMonth::first();
        $kid = Student::create(['name' => 'Siti', 'is_active' => 1, 'daycare' => 1, 'daycare_fee' => 300, 'bath' => 1, 'bath_fee' => 40, 'lunch' => 1, 'lunch_fee' => 90]);
        $bill = Account::create(['student_id' => $kid->id, 'account_month_id' => $month->id, 'tuition' => 300, 'food' => 130, 'transport' => 80, 'deposit' => 50, 'total' => 560, 'paid' => '2026-12-06'])->load('student', 'month');
        $split = fn () => collect(\App\Support\FeeBreakdown::services($bill))->sortKeys()->all();
        $this->assertEquals(['bath' => 40, 'daycare' => 300, 'lunch' => 90, 'other' => 50, 'transport' => 80], $split());

        $this->actingAs($this->boss)->get(route('report.index', ['from' => '2026-12', 'to' => '2026-12', 'type' => 'billing', 'branch' => $this->main->id]))->assertOk()
            ->assertSeeInOrder(['By service', 'Daycare', '300.00', 'Bath', '40.00', 'Lunch', '90.00', 'Transport', '80.00', 'Deposit, material', '850.00', 'Total', '1,360.00']);

        // The fee changed afterwards: the food can not be split, and says so.
        $bill->student->lunch_fee = 100;
        $this->assertEquals(['daycare' => 300, 'food' => 130, 'other' => 50, 'transport' => 80], $split());
    }

    public function test_lunch_report_has_tea_break_and_prices_typed(): void
    {
        Carbon::setTestNow('2026-12-08 10:00');
        $this->actingAs($this->admin);
        [$ali, $abu] = [Student::where('name', 'Ali')->first(), Student::where('name', 'Abu')->first()];
        LunchList::save(Carbon::parse('2026-12-08'), [$ali->id], [], 0, 5, null, [], false, ['students' => [$ali->id, $abu->id], 'teachers' => [], 'extra' => 1], ['lunch' => [$ali->id => 6], 'tea_break' => [$ali->id => 3, $abu->id => 2.5]]);
        $this->actingAs($this->boss)->get(route('report.index', ['from' => '2026-12', 'to' => '2026-12', 'type' => 'lunch', 'branch' => $this->main->id]))->assertOk()
            ->assertSee('Lunch &amp; tea break', false)->assertSeeInOrder(['Tea break portions', '3', 'Added to bills', '11.50', 'Tue 08/12/2026', '>3<', '11.50'], false);
        Carbon::setTestNow();
    }

    public function test_performance_splits_costs_and_counts_students_by_service(): void
    {
        $this->actingAs($this->admin);
        \App\Models\Food::create(['month' => '12', 'year' => '2026', 'item' => 'Rice', 'total' => 20]);
        Student::create(['name' => 'Siti', 'is_active' => 1, 'daycare' => 1, 'bath_lunch' => 1]);
        Student::create(['name' => 'Gone', 'is_active' => 0, 'daycare' => 1]);
        $perf = new \App\Support\BranchPerformance([$this->main->id], 202612, 202612);
        $t = $perf->total();
        $this->assertEquals([25, 400, 100, 1100, 1625], [$t['lunch'], $t['transport'], $t['other_costs'], $t['salary'], $t['costs']]);
        $this->assertSame(['daycare' => 1, 'bath_lunch' => 1, 'bath' => 0, 'lunch' => 0, 'tea_break' => 0, 'transport' => 0, 'one_to_one' => 0, 'secondary' => 0], $perf->serviceCounts()[$this->main->id]);

        $this->actingAs($this->boss)->get(route('branch.performance', ['from' => '2026-12', 'to' => '2026-12', 'branch' => 0]))->assertOk()
            ->assertSeeInOrder(['Compare branches', 'Lunch', 'Transport', 'Other expenses', 'Students by service', 'Bath &amp; Lunch', 'Month by month'], false);
        // The old food record is under Lunch in the Expenses report, also when only Lunch is picked.
        $q = ['from' => '2026-12', 'to' => '2026-12', 'type' => 'expenses', 'branch' => $this->main->id];
        $this->get(route('report.index', $q))->assertSee('Rice')->assertDontSee('Food purchase');
        $this->get(route('report.index', $q + ['category' => 'lunch']))->assertSee('Rice')->assertSee('25.00')->assertDontSee('TNB bill');
    }
}
