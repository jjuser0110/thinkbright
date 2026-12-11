<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassAttendance;
use App\Models\LeaveApplication;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\User;
use App\Support\Commission;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherHrTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::orderBy('id')->value('id');
        $this->admin = $this->user('admin');
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, array $attrs = []): User
    {
        $user = new User(['name' => ucfirst($role).' '.uniqid(), 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x'] + $attrs);
        $user->branch_id = $this->branch;
        $user->save();

        return $user;
    }

    /** A Monday class in March 2027 (5 Mondays: 1, 8, 15, 22, 29). */
    private function mondayClass(User $teacher): OneToOneClass
    {
        $student = Student::create(['name' => 'Ali '.uniqid(), 'is_active' => 1]);

        return OneToOneClass::create(['student_id' => $student->id, 'teacher_id' => $teacher->id, 'subject' => 'Maths', 'day' => 1,
            'start_time' => '15:00', 'end_time' => '16:30', 'monthly_fee' => 220, 'commission_percent' => 50,
            'start_date' => '2027-01-01', 'is_active' => true]);
    }

    private function mark(OneToOneClass $class, string $date, string $status): void
    {
        ClassAttendance::create(['attendable_type' => OneToOneClass::class, 'attendable_id' => $class->id, 'date' => $date,
            'student_id' => $class->student_id, 'status' => $status]);
    }

    public function test_commission_per_completed_lesson_with_free_fifth_lesson_and_handling_teacher(): void
    {
        Carbon::setTestNow('2027-03-31 20:00');
        $handler = $this->user('teacher');
        $amy = $this->user('teacher', ['basic_salary' => 0, 'handling_teacher_id' => $handler->id]);
        $class = $this->mondayClass($amy);

        // 5 Mondays: 4 taught + 1 late (5th lesson counts too), none missed.
        foreach (['2027-03-01', '2027-03-08', '2027-03-15', '2027-03-22'] as $d) $this->mark($class, $d, 'present');
        $this->mark($class, '2027-03-29', 'late');

        $amyPay = Commission::forTeacher($amy, 2027, 3);
        $this->assertSame(5, $amyPay['lessons']->count());
        $this->assertSame(137.5, $amyPay['teaching']);        // 5 x RM27.50
        $this->assertSame(0, $amyPay['missed']->count());

        $handlerPay = Commission::forTeacher($handler, 2027, 3);
        $this->assertSame(13.75, $handlerPay['handling']);    // 5 x RM2.75
        $this->assertSame(13.75, $handler->oneToOneCommission(2027, 3));

        // No basic salary: the payslip has commission only.
        $this->assertSame(0.0, $amy->monthlyBasic());
        $this->actingAs(User::forceCreate(['name' => 'Owner', 'username' => 'owner_'.uniqid(), 'role' => 'superadmin', 'is_active' => 1, 'password' => 'x']))   // Payroll is superadmin only
            ->get(route('salary.prefill', ['user_id' => $amy->id, 'year_month' => '2027-03']))
            ->assertOk()->assertJson(['basic' => '0.00', 'commission' => '137.50']);
    }

    public function test_missed_lesson_earns_nothing_and_is_listed_cover_teacher_earns_it(): void
    {
        Carbon::setTestNow('2027-03-31 20:00');
        $amy = $this->user('teacher', ['basic_salary' => 2000]);
        $ben = $this->user('teacher');
        $class = $this->mondayClass($amy);

        $this->mark($class, '2027-03-01', 'present');
        $this->mark($class, '2027-03-08', 'present');
        // 15th: Amy absent, Ben covered the lesson.
        MakeupLesson::create(['one_to_one_class_id' => $class->id, 'student_id' => $class->student_id, 'missed_date' => '2027-03-15',
            'reason' => 'teacher_leave', 'plan' => 'cover', 'teacher_id' => $ben->id, 'status' => 'done']);
        $this->mark($class, '2027-03-15', 'present');
        // 22nd and 29th: not taught.

        $amyPay = Commission::forTeacher($amy, 2027, 3);
        $this->assertSame(55.0, $amyPay['teaching']);
        $this->assertSame(['2027-03-22', '2027-03-29'], $amyPay['missed']->pluck('date')->all());
        $this->assertSame(55.0, $amyPay['missed']->sum('commission'));
        $this->assertSame(27.5, Commission::forTeacher($ben, 2027, 3)['teaching']);
        // Basic salary is not cut for a missed lesson.
        $this->assertSame(2000.0, $amy->monthlyBasic());
    }

    public function test_leave_probation_company_al_and_carry_forward(): void
    {
        Carbon::setTestNow('2026-12-15');
        // Joined June 2026, 3 months probation (to end of August); 8 statutory AL + 1 company AL a month from September.
        $amy = $this->user('teacher', ['join_date' => '2026-06-01', 'probation_months' => 3, 'no_of_annual_leave' => 8,
            'company_al_per_month' => 1, 'no_of_sick_leave' => 14, 'al_carry_forward_limit' => 5, 'al_carry_forward_expiry_month' => 3]);
        $this->assertSame(12.0, $amy->leaveEntitlement('annual'));   // 8 + Sep..Dec
        $this->assertSame(14.0, $amy->leaveEntitlement('sick'));

        LeaveApplication::create(['user_id' => $amy->id, 'type' => 'annual', 'start_date' => '2026-10-05', 'end_date' => '2026-10-09', 'days' => 5, 'status' => 'approved']);
        $this->assertSame(7.0, $amy->leaveBalance('annual'));

        // New year: 8 + company days earned so far, plus at most 5 of the 7 unused days carried until end of March.
        Carbon::setTestNow('2027-02-01');
        $this->assertSame(15.0, $amy->fresh()->leaveEntitlement('annual'));   // 8 + Jan, Feb + 5
        Carbon::setTestNow('2027-04-01');
        $this->assertSame(12.0, $amy->fresh()->leaveEntitlement('annual'));   // 8 + Jan..Apr, carry expired
    }

    public function test_company_al_is_earned_month_by_month_after_probation(): void
    {
        // Joined June, 3 months probation: no company AL in Jun - Aug, then 1 a month from September.
        $amy = $this->user('teacher', ['join_date' => '2026-06-01', 'probation_months' => 3, 'no_of_annual_leave' => 8, 'company_al_per_month' => 1]);
        $company = [];
        foreach (['2026-06-15', '2026-07-15', '2026-08-31', '2026-09-01', '2026-10-15', '2026-11-15', '2026-12-31'] as $day) {
            Carbon::setTestNow($day);
            $company[] = $amy->fresh()->leaveEntitlement('annual') - 8;   // statutory 8 days always there
        }
        $this->assertSame([0.0, 0.0, 0.0, 1.0, 2.0, 3.0, 4.0], $company);
        $this->actingAs($amy)->get(route('my_leave.index'))->assertOk()->assertSee('Statutory 8 + company 4 + carried 0');
        $this->actingAs($this->admin)->get(route('user.index'))->assertOk()->assertSee('12 / 12');

        // A past year counts all the months it earned.
        Carbon::setTestNow('2027-01-10');
        $this->assertSame(12.0, $amy->fresh()->baseAnnualLeave(2026));
        $this->assertSame(9.0, $amy->fresh()->baseAnnualLeave(2027));
    }

    public function test_admin_saves_handling_teacher_and_leave_settings(): void
    {
        $handler = $this->user('teacher');
        $amy = $this->user('teacher');
        $this->post(route('user.update', $amy), ['name' => $amy->name, 'is_active' => 1, 'handling_teacher_id' => $handler->id,
            'join_date' => '2026-06-01', 'probation_months' => 3, 'company_al_per_month' => 1, 'al_carry_forward_limit' => 5, 'al_carry_forward_expiry_month' => 3])
            ->assertRedirect()->assertSessionHasNoErrors();
        $amy->refresh();
        $this->assertSame($handler->id, $amy->handling_teacher_id);
        $this->assertSame('2026-08-31', $amy->probationEnds()->toDateString());
        $this->get(route('user.edit', $amy))->assertOk()->assertSee('Handling teacher')->assertDontSee('Salary type');
    }
}
