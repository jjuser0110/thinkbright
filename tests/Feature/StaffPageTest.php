<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\LeaveApplication;
use App\Models\OneToOneClass;
use App\Models\Salary;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Staff page, the payroll sheet's links to it, and Branch in the form summary. */
class StaffPageTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $name, string $role, ?int $branch, array $more = []): User
    {
        return User::forceCreate(['name' => $name, 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x', 'branch_id' => $branch] + $more);
    }

    public function test_admin_sees_the_staff_page_without_pay_and_superadmin_with_pay(): void
    {
        $branch = Branch::orderBy('id')->value('id');
        $admin = $this->person('Boss', 'admin', $branch);
        $amy = $this->person('Amy Teacher', 'teacher', $branch, ['basic_salary' => 2345, 'contact' => '0123456789']);
        $bob = $this->person('Bob Handled', 'teacher', $branch, ['handling_teacher_id' => $amy->id]);
        $this->actingAs($admin);
        $student = Student::create(['name' => 'Kid One', 'is_active' => 1]);
        OneToOneClass::create(['student_id' => $student->id, 'teacher_id' => $amy->id, 'subject' => 'Maths', 'day' => 1, 'start_time' => '15:00', 'end_time' => '16:30',
            'monthly_fee' => 200, 'commission_percent' => 50, 'start_date' => today()->subMonth(), 'is_active' => true]);
        LeaveApplication::create(['user_id' => $amy->id, 'type' => 'annual', 'start_date' => today()->subDays(3), 'end_date' => today()->subDays(3), 'days' => 1, 'reason' => 'Family trip', 'status' => 'approved']);
        $salary = Salary::make(['user_id' => $amy->id, 'year_month' => '2026-11', 'year' => '2026', 'month' => '11', 'payment_date' => '2026-12-01', 'basic' => 2345])->fillTotals();
        $salary->save();

        $this->get(route('user.index'))->assertOk()->assertSee(route('user.show', $amy));
        $this->get(route('user.show', $amy))->assertOk()->assertSee('Amy Teacher')->assertSee('0123456789')->assertSee('Kid One')->assertSee('Family trip')
            ->assertSee(route('user.show', $bob))->assertSee('Pay settings')->assertSee('Payslips')->assertSee('2,345.00');

        $this->actingAs($this->person('Owner', 'superadmin', null));
        $this->get(route('user.show', $amy))->assertOk()->assertSee('Pay settings')->assertSee('2,345.00')->assertSee(route('salary.edit', $salary))->assertSee(route('salary.run', ['month' => '2026-11']));
    }

    public function test_staff_page_is_closed_to_teachers_other_branches_and_for_parents(): void
    {
        $branch = Branch::orderBy('id')->value('id');
        $other = Branch::forceCreate(['name' => 'Other branch '.uniqid(), 'is_active' => 1])->id;
        $amy = $this->person('Amy Teacher', 'teacher', $branch);
        $parent = $this->person('Some Parent', 'parent', $branch);

        $this->actingAs($this->person('Other Boss', 'admin', $other))->get(route('user.show', $amy))->assertNotFound();
        $this->actingAs($this->person('Boss', 'admin', $branch))->get(route('user.show', $parent))->assertNotFound();
        $response = $this->actingAs($amy)->get(route('user.show', $amy));
        $this->assertNotSame(200, $response->getStatusCode());
    }

    public function test_payroll_sheet_links_name_to_staff_page_and_amounts_to_salary_until_paid(): void
    {
        $amy = $this->person('Amy Teacher', 'teacher', Branch::orderBy('id')->value('id'), ['basic_salary' => 2000]);
        $this->actingAs($this->person('Owner', 'superadmin', null));

        $page = $this->get(route('salary.run', ['month' => '2026-11']))->assertOk();
        $salary = Salary::where('user_id', $amy->id)->sole();
        $page->assertSee('<a href="'.route('user.show', $amy).'" class="text-body font-weight-bold">Amy Teacher</a>', false)
            ->assertSee(route('salary.edit', $salary).'#basic', false)->assertSee('data-field="overtime"', false)
            ->assertDontSee(route('salary.edit', $salary).'#overtime', false);   // still changed in place

        $this->post(route('salary.mark_paid', $salary), ['paid_date' => '2026-12-05', 'to' => 'month']);
        $this->get(route('salary.run', ['month' => '2026-11']))->assertSee(route('user.show', $amy))
            ->assertDontSee(route('salary.edit', $salary).'#basic', false)->assertDontSee('data-field="overtime"', false);
    }

    public function test_form_summary_shows_branch_for_superadmin_only(): void
    {
        $pages = ['account_month.create', 'extra_received.create', 'recurring_expense.create'];
        $this->actingAs($this->person('Owner', 'superadmin', null));
        foreach ($pages as $page) {
            $this->get(route($page))->assertOk()->assertSee('data-summary-of="branch_id"', false)->assertSee('name="branch_id"', false);
        }
        $this->actingAs($this->person('Boss', 'admin', Branch::orderBy('id')->value('id')));
        foreach ($pages as $page) {
            $this->get(route($page))->assertOk()->assertDontSee('data-summary-of="branch_id"', false);
        }
    }
}
