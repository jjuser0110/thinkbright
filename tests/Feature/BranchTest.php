<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\BranchTransfer;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Support\BranchPerformance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchTest extends TestCase
{
    use RefreshDatabase;

    private Branch $kepong;
    private Branch $puchong;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kepong = Branch::orderBy('id')->first(); // made by the migration
        $this->puchong = Branch::create(['name' => 'Puchong', 'is_active' => true]);
    }

    private function user(string $role, ?Branch $branch): User
    {
        $user = new User(['name' => ucfirst($role), 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $user->branch_id = $branch?->id;
        $user->save();

        return $user;
    }

    private function student(string $name, Branch $branch): Student
    {
        $student = new Student(['name' => $name, 'is_active' => 1]);
        $student->branch_id = $branch->id;
        $student->save();

        return $student;
    }

    public function test_admin_only_sees_and_opens_own_branch(): void
    {
        $mine = $this->student('Ali Kepong', $this->kepong);
        $other = $this->student('Bala Puchong', $this->puchong);
        $admin = $this->user('admin', $this->kepong);

        $this->actingAs($admin)->get(route('student.index'))
            ->assertOk()->assertSee('Ali Kepong')->assertDontSee('Bala Puchong');
        $this->actingAs($admin)->get(route('student.edit', $mine))->assertOk();
        $this->actingAs($admin)->get(route('student.edit', $other))->assertNotFound();
    }

    public function test_new_record_goes_to_admins_branch_even_if_another_is_posted(): void
    {
        $admin = $this->user('admin', $this->puchong);

        $this->actingAs($admin)->post(route('student.store'), ['name' => 'New Kid', 'is_active' => 1, 'branch_id' => $this->kepong->id])
            ->assertRedirect();

        $this->assertSame($this->puchong->id, Student::allBranches()->where('name', 'New Kid')->value('branch_id'));
    }

    public function test_superadmin_sees_all_branches_and_can_pick_one(): void
    {
        $this->student('Ali Kepong', $this->kepong);
        $this->student('Bala Puchong', $this->puchong);
        $boss = $this->user('superadmin', null);

        $this->actingAs($boss)->get(route('student.index'))->assertSee('Ali Kepong')->assertSee('Bala Puchong');

        $this->actingAs($boss)->post(route('branch.switch'), ['branch_id' => $this->puchong->id]);
        $this->actingAs($boss)->get(route('student.index'))->assertDontSee('Ali Kepong')->assertSee('Bala Puchong');

        $this->actingAs($boss)->post(route('student.store'), ['name' => 'Chosen Kid', 'is_active' => 1, 'branch_id' => $this->kepong->id]);
        $this->assertSame($this->kepong->id, Student::allBranches()->where('name', 'Chosen Kid')->value('branch_id'));
    }

    public function test_teacher_and_admin_cannot_manage_branches(): void
    {
        foreach (['teacher', 'admin'] as $role) {
            $this->actingAs($this->user($role, $this->kepong))->get(route('branch.index'))->assertForbidden();
        }
        $this->actingAs($this->user('teacher', $this->kepong))->get(route('branch.performance'))->assertForbidden();
    }

    public function test_billing_month_only_bills_its_own_branch(): void
    {
        $this->student('Ali Kepong', $this->kepong);
        $this->student('Bala Puchong', $this->puchong);
        $boss = $this->user('superadmin', null);

        $this->actingAs($boss)->post(route('account_month.store'), ['month' => '2027-01', 'branch_id' => $this->puchong->id]);

        $month = AccountMonth::allBranches()->firstOrFail();
        $this->assertSame($this->puchong->id, $month->branch_id);
        $bills = Account::allBranches()->with('student')->get();
        $this->assertSame(['Bala Puchong'], $bills->pluck('student.name')->all());
        $this->assertSame([$this->puchong->id], $bills->pluck('branch_id')->unique()->values()->all());
    }

    public function test_transfer_moves_student_but_old_bills_stay(): void
    {
        $student = $this->student('Ali', $this->kepong);
        $month = new AccountMonth(['month' => '01', 'year' => '2026', 'is_active' => 1]);
        $month->branch_id = $this->kepong->id;
        $month->save();
        $bill = Account::create(['student_id' => $student->id, 'account_month_id' => $month->id, 'total' => 100, 'paid' => now()]);
        $boss = $this->user('superadmin', null);

        $this->actingAs($boss)->post(route('branch.transfer.store'), [
            'people' => ['student:'.$student->id], 'to_branch_id' => $this->puchong->id, 'note' => 'Moved house',
        ])->assertRedirect();

        $this->assertSame($this->puchong->id, $student->fresh()->branch_id);
        $this->assertSame($this->kepong->id, $bill->fresh()->branch_id);
        $this->assertDatabaseHas('branch_transfers', ['transferable_id' => $student->id, 'from_branch_id' => $this->kepong->id, 'to_branch_id' => $this->puchong->id]);

        // The Kepong admin still sees the old bill with the student's name.
        $this->actingAs($this->user('admin', $this->kepong))->get(route('account_month.edit', $month))->assertOk()->assertSee('Ali');
    }

    public function test_performance_adds_up_per_branch(): void
    {
        foreach ([[$this->kepong, 500], [$this->puchong, 300]] as [$branch, $amount]) {
            $payment = new Payment(['month' => '03', 'year' => '2026', 'title' => 'Rent', 'amount' => $amount]);
            $payment->branch_id = $branch->id;
            $payment->save();
        }

        $perf = new BranchPerformance([$this->kepong->id, $this->puchong->id], 202601, 202612);

        $this->assertEquals(500, $perf->byBranch()[$this->kepong->id]['expenses']);
        $this->assertEquals(800, $perf->total()['expenses']);
        $this->assertEquals(-800, $perf->byMonth()[202603]['net']);

        $this->actingAs($this->user('superadmin', null))->get(route('branch.performance', ['branch' => $this->puchong->id]))->assertOk()->assertSee('300.00');
        $this->actingAs($this->user('admin', $this->puchong))->get(route('branch.performance'))->assertForbidden();
    }

    public function test_payslip_header_uses_the_branch_business_name(): void
    {
        $this->puchong->update(['display_name' => 'Think Bright Puchong', 'address' => implode(PHP_EOL, ['8, Jalan Kenari 5,', '47100 Puchong']), 'phone' => '03-8070 2266']);
        $teacher = $this->user('teacher', $this->puchong);
        $salary = \App\Models\Salary::create(['user_id' => $teacher->id, 'month' => '01', 'year' => '2026', 'year_month' => '2026-01']);
        $salary->forceFill(['paid_at' => now()])->save();   // payslips are for paid salaries

        $this->actingAs($this->user('superadmin', null))->post(route('salary.pdfDetails'), ['salary_id' => $salary->id])
            ->assertOk()
            ->assertJsonPath('header.name', 'THINK BRIGHT PUCHONG')
            ->assertJsonPath('header.lines', ['8, Jalan Kenari 5,', '47100 Puchong', 'Contact : 03-8070 2266']);
    }

    public function test_salary_month_opens_in_the_branch_of_the_row(): void
    {
        $this->travelTo('2027-03-31 12:00');   // a month that has not started cannot be opened
        $amy = $this->user('teacher', $this->kepong);
        $bob = $this->user('teacher', $this->puchong);
        foreach ([[$amy, $this->kepong], [$bob, $this->puchong]] as [$t, $b]) {
            $s = new \App\Models\Salary(['user_id' => $t->id, 'month' => '02', 'year' => '2027', 'year_month' => '2027-02', 'net_pay' => 100]);
            $s->branch_id = $b->id;
            $s->save();
        }
        $boss = $this->user('superadmin', null);

        // All branches: one row per month for the whole company; opening it lists both branches, nothing new is made.
        $this->actingAs($boss)->get(route('salary.index'))->assertOk()->assertSee(collect([$this->kepong->name, 'Puchong'])->sort()->join(', '))->assertSee(route('salary.run', ['month' => '2027-02']));
        $this->get(route('salary.run', ['month' => '2027-02']))->assertOk()->assertSee('All branches')
            ->assertSee(route('salary.edit', \App\Models\Salary::allBranches()->where('user_id', $amy->id)->value('id')))->assertSee(route('salary.edit', \App\Models\Salary::allBranches()->where('user_id', $bob->id)->value('id')));
        $this->assertSame(2, \App\Models\Salary::allBranches()->where('year_month', '2027-02')->count());

        // New month from All branches: each teacher's salary goes to their own branch.
        $this->get(route('salary.run', ['month' => '2027-03']))->assertOk();
        $this->assertSame($this->kepong->id, \App\Models\Salary::allBranches()->where('year_month', '2027-03')->where('user_id', $amy->id)->value('branch_id'));
        $this->assertSame($this->puchong->id, \App\Models\Salary::allBranches()->where('year_month', '2027-03')->where('user_id', $bob->id)->value('branch_id'));

        // A branch link (or the branch picked at the top) shows that branch only.
        $this->get(route('salary.run', ['month' => '2027-02', 'branch' => $this->puchong->id]))->assertOk()->assertSee('Puchong')
            ->assertSee(route('salary.edit', \App\Models\Salary::allBranches()->where('user_id', $bob->id)->value('id')))->assertDontSee(route('salary.edit', \App\Models\Salary::allBranches()->where('user_id', $amy->id)->value('id')));

        // A branch admin stays in the own branch, whatever the link says.
        $this->actingAs($this->user('admin', $this->kepong))->get(route('salary.run', ['month' => '2027-02', 'branch' => $this->puchong->id]))
            ->assertOk()->assertDontSee('Puchong')->assertSee(route('salary.edit', \App\Models\Salary::allBranches()->where('user_id', $amy->id)->where('year_month', '2027-02')->value('id')));
    }
}
