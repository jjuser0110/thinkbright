<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassAttendance;
use App\Models\OneToOneClass;
use App\Models\Salary;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HandlingCommissionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $lim;
    private User $amy;
    private User $ben;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-31 20:00');
        $this->admin = $this->user('Admin', 'admin');
        $this->lim = $this->user('Lim', 'teacher');
        $this->amy = $this->user('Amy', 'teacher', $this->lim->id);
        $this->ben = $this->user('Ben', 'teacher', $this->lim->id);
        $this->actingAs($this->admin);

        // Amy teaches two Monday lessons in March (RM220 / 4 = RM55, 50% = RM27.50, handling 10% = RM2.75).
        $student = Student::create(['name' => 'Ali', 'is_active' => 1]);
        $class = OneToOneClass::create(['student_id' => $student->id, 'teacher_id' => $this->amy->id, 'subject' => 'Maths', 'day' => 1,
            'start_time' => '15:00', 'end_time' => '16:30', 'monthly_fee' => 220, 'commission_percent' => 50, 'start_date' => '2027-01-01', 'is_active' => true]);
        foreach (['2027-03-01', '2027-03-08'] as $d) {
            ClassAttendance::create(['attendable_type' => OneToOneClass::class, 'attendable_id' => $class->id, 'date' => $d, 'student_id' => $student->id, 'status' => 'present']);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $name, string $role, ?int $handler = null): User
    {
        $u = new User(['name' => $name, 'username' => strtolower($name).'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x', 'handling_teacher_id' => $handler]);
        $u->branch_id = Branch::orderBy('id')->value('id');
        $u->save();

        return $u;
    }

    public function test_teacher_list_and_admin_page_show_who_handles_whom(): void
    {
        $this->get(route('user.index'))->assertOk()->assertSee('Handling teacher')->assertSee(route('user.handling', $this->lim))->assertSee('Amy, Ben');
        $this->get(route('user.handling', [$this->lim, 'month' => '2027-03']))->assertOk()
            ->assertSee('Teachers handled by Lim')->assertSee('Amy')->assertSee('Ben')->assertSee('RM 2.75')->assertSee('RM 5.50');
        $this->get(route('user.handling', [$this->lim, 'month' => '2027-02']))->assertOk()->assertSee('RM 0.00')->assertDontSee('RM 5.50');
        $this->actingAs($this->amy)->get(route('user.handling', $this->lim))->assertForbidden();
    }

    public function test_handling_teacher_sees_their_teachers_on_my_classes(): void
    {
        $this->actingAs($this->lim)->get(route('my_classes.index', ['month' => '2027-03']))->assertOk()
            ->assertSee('Teachers I handle')->assertSee('Amy')->assertSee('RM 5.50');
        $this->actingAs($this->amy)->get(route('my_classes.index'))->assertOk()->assertDontSee('Teachers I handle');
    }

    public function test_payslip_and_payroll_report_split_teaching_and_handling(): void
    {
        $this->actingAs(User::forceCreate(['name' => 'Owner', 'username' => 'owner_'.uniqid(), 'role' => 'superadmin', 'is_active' => 1, 'password' => 'x']));   // Payroll is superadmin only
        $this->get(route('salary.prefill', ['user_id' => $this->lim->id, 'year_month' => '2027-03']))->assertOk()
            ->assertJson(['commission' => '0.00', 'handling_commission' => '5.50']);
        $this->get(route('salary.prefill', ['user_id' => $this->amy->id, 'year_month' => '2027-03']))->assertOk()
            ->assertJson(['commission' => '55.00', 'handling_commission' => '0.00']);
        $this->get(route('salary.create'))->assertOk()->assertSee('Teaching commission')->assertSee('name="handling_commission"', false);

        Salary::create(['user_id' => $this->lim->id, 'year_month' => '2027-03', 'month' => '03', 'year' => '2027', 'payment_date' => '2027-03-31',
            'basic' => 2000, 'commission' => 10, 'handling_commission' => 5.5, 'gross_pay' => 2015.5, 'net_pay' => 2015.5, 'employer_total_paid' => 2015.5]);
        $this->get(route('report.index', ['from' => '2027-03', 'to' => '2027-03', 'type' => 'payroll']))->assertOk()
            ->assertSee('Handling commission')->assertSee('5.50');
    }
}
