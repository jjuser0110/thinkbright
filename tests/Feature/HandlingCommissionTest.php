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

    public function test_the_handling_percent_is_set_on_the_handled_teacher(): void
    {
        $lim = fn () => \App\Support\Commission::forTeacher($this->lim->fresh(), 2027, 3)['handling'];
        $save = fn (array $more) => $this->post(route('user.update', $this->amy), ['name' => 'Amy', 'is_active' => 1] + $more)->assertSessionHasNoErrors();
        // Default 10%: 2 lessons x RM27.50 x 10% = RM5.50. A % on Lim's own page says nothing about the teachers Lim handles.
        $this->assertEquals(5.5, $lim());
        $this->lim->update(['handling_commission_percent' => 50]);
        $this->assertEquals(5.5, $lim());

        // Amy's 20% goes to Lim for Amy's lessons only; Ben stays on the default.
        $save(['handling_teacher_id' => $this->lim->id, 'handling_commission_percent' => 20]);
        $this->assertEquals(11.0, $lim());
        $this->assertSame(10.0, \App\Support\Commission::handlingPercent($this->ben->fresh()));
        $this->get(route('user.show', $this->amy))->assertOk()->assertSee('Lim · 20%');
        $this->get(route('user.handling', [$this->lim, 'month' => '2027-03']))->assertOk()->assertSee('20%')->assertSee('10%')->assertSee('RM 11.00');

        // Empty = default. No handling teacher = no %, and the box is hidden.
        $save(['handling_teacher_id' => $this->lim->id, 'handling_commission_percent' => '']);
        $this->assertEquals(5.5, $lim());
        $this->get(route('user.edit', $this->amy))->assertOk()->assertDontSee('id="handling-percent"  hidden', false);
        $save(['handling_teacher_id' => '', 'handling_commission_percent' => 20]);
        $this->assertNull($this->amy->fresh()->handling_commission_percent);
        $this->assertEquals(0.0, $lim());
        $this->assertMatchesRegularExpression('/id="handling-percent"\s+hidden/', $this->get(route('user.edit', $this->amy))->getContent());
    }

    public function test_unpaid_commission_follows_attendance_and_typed_or_paid_amounts_stay(): void
    {
        $attend = fn (string $d) => ClassAttendance::create(['attendable_type' => OneToOneClass::class, 'attendable_id' => OneToOneClass::value('id'), 'date' => $d,
            'student_id' => Student::value('id'), 'status' => 'present']);
        $sheet = fn () => $this->get(route('salary.run', ['month' => '2027-03']))->assertOk();
        $pay = fn (User $u) => Salary::where('user_id', $u->id)->where('year_month', '2027-03')->sole();
        $form = fn (Salary $s, array $more) => $more + $s->only(['user_id', 'year_month', 'payment_date', 'basic', 'commission', 'handling_commission', 'epf', 'employer_epf', 'socso', 'employer_socso', 'employee_s_p', 'employer_s_p']);
        $this->amy->update(['basic_salary' => 2000]);

        // Sheet made with two lessons; a third one is marked later: commission, EPF and net pay follow.
        $sheet();
        $this->assertEquals([55, 5.5], [$pay($this->amy)->commission, $pay($this->lim)->handling_commission]);
        $net = $pay($this->amy)->net_pay;
        $epf = $pay($this->amy)->epf;
        $attend('2027-03-15');
        $sheet()->assertSee('82.50')->assertSee('aria-current="page">Payroll 03/2027</span>', false)->assertSee('<a href="'.route('salary.index').'" class="tb-topcrumb-root">Payroll</a>', false);
        $amy = $pay($this->amy);
        $this->assertEquals([82.5, 8.25], [$amy->commission, $pay($this->lim)->handling_commission]);
        $this->assertGreaterThan($epf, $amy->epf);
        $this->assertGreaterThan($net, $amy->net_pay);

        // The form opened before a lesson was marked and saved as it was: still automatic, so are the contributions.
        $old = $form($amy, []);
        $attend('2027-03-22');
        $this->post(route('salary.update', $amy), $old)->assertSessionHasNoErrors();
        $this->assertEquals(110, $pay($this->amy)->commission);
        $this->assertEquals(\App\Support\Statutory::for($pay($this->amy))['epf'], $pay($this->amy)->epf);

        // Typed by hand: stays (pencil on the sheet). Emptied: automatic again.
        $this->post(route('salary.update', $amy), $form($pay($this->amy), ['commission' => 99]))->assertSessionHasNoErrors();
        $attend('2027-03-29');
        $sheet()->assertSee('99.00')->assertSee('137.50');   // 137.50: what it would be, beside the pencil
        $this->get(route('salary.edit', $amy))->assertOk();
        $this->assertEquals(99, $pay($this->amy)->commission);
        $this->post(route('salary.update', $amy), $form($pay($this->amy), ['commission' => '']))->assertSessionHasNoErrors();
        $this->assertEquals(137.5, $pay($this->amy)->commission);

        // Paid: never changes, also when it is marked not paid again.
        $this->post(route('salary.mark_paid', $amy), ['paid_date' => '2027-03-31'])->assertSessionHasNoErrors();
        ClassAttendance::where('date', '2027-03-29')->delete();
        $sheet();
        $this->get(route('salary.edit', $amy))->assertOk();
        $this->assertEquals(137.5, $pay($this->amy)->commission);
        $this->post(route('salary.mark_unpaid', $amy));
        $sheet();
        $this->assertEquals(137.5, $pay($this->amy)->commission);
    }

    public function test_payroll_stops_at_this_month_but_later_months_already_made_can_be_seen(): void
    {
        $this->get(route('salary.run', ['month' => '2027-04']))->assertRedirect(route('salary.run', ['month' => '2027-03']))->assertSessionHas('error');
        $this->post(route('salary.store'), ['user_id' => $this->amy->id, 'year_month' => '2027-04'])->assertSessionHasErrors('year_month');
        $this->post(route('salary.add_one', $this->amy), ['year_month' => '2027-04'])->assertSessionHasErrors('year_month');
        $this->post(route('salary.store_run'), ['year_month' => '2027-04', 'payment_date' => '2027-04-30', 'rows' => [$this->amy->id => ['include' => 1]]])->assertSessionHasErrors('year_month');
        $this->assertSame(0, Salary::where('year_month', '2027-04')->count());
        $this->get(route('salary.index'))->assertOk()->assertSee('fa-plus me-1"></i>New month (Feb 2027)', false);

        $later = Salary::create(['user_id' => $this->amy->id, 'year_month' => '2027-12', 'month' => '12', 'year' => '2027', 'payment_date' => '2027-12-31', 'basic' => 100]);
        $this->get(route('salary.run', ['month' => '2027-12']))->assertOk()->assertSee('Amy')->assertDontSee(route('salary.add_one', $this->ben));
        $this->get(route('salary.index'))->assertOk()->assertSee(route('salary.run', ['month' => '2027-12']))->assertSee('Feb 2027')->assertDontSee('Jan 2028');
        $this->post(route('salary.update', $later), ['user_id' => $this->amy->id, 'year_month' => '2027-12', 'basic' => 120])->assertSessionHasNoErrors();
        $this->post(route('salary.update', $later), ['user_id' => $this->amy->id, 'year_month' => '2027-11', 'basic' => 120])->assertSessionHasErrors('year_month');

        // This month made: nothing newer to add.
        $this->get(route('salary.run', ['month' => '2027-03']))->assertOk();
        $this->get(route('salary.index'))->assertOk()->assertDontSee('fa-plus me-1"></i>New month', false);
    }
}
