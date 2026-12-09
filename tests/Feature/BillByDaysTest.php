<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\ClassAttendance;
use App\Models\DaycareAttendance;
use App\Models\OneToOneClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Support\FeeBreakdown;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Daycare and bath & lunch are billed by days present; 1-to-1 by lessons, cancelled ones free. */
class BillByDaysTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::orderBy('id')->first();
    }

    private function user(string $role): User
    {
        $user = new User(['name' => ucfirst($role), 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $user->branch_id = $this->branch->id;
        $user->save();

        return $user;
    }

    private function student(string $name, string $phone = '012-345 6789'): Student
    {
        $student = new Student(['name' => $name, 'is_active' => 1, 'parent_contact' => $phone]);
        $student->forceFill(['daycare' => 1, 'daycare_fee' => 350, 'bath_lunch' => 1, 'bath_lunch_fee' => 160]);
        $student->branch_id = $this->branch->id;
        $student->save();

        return $student;
    }

    private function mark(Student $student, string $date, string $status = 'present'): void
    {
        DaycareAttendance::create(['student_id' => $student->id, 'date' => $date, 'status' => $status]);
    }

    public function test_teacher_marks_daycare_attendance(): void
    {
        $ali = $this->student('Ali');
        $bala = $this->student('Bala');
        $teacher = $this->user('teacher');

        $this->actingAs($teacher)->get(route('daycare_attendance.index', ['date' => '2026-12-01']))->assertOk()->assertSee('Ali')->assertSee('Bala')
            ->assertSee('Attended')->assertSee('Everyone else attended')->assertDontSee('>Present<', false);
        $this->actingAs($teacher)->post(route('daycare_attendance.save', '2026-12-01'), [
            'status' => [$ali->id => 'present', $bala->id => 'absent'],
            'note' => [$bala->id => 'Sick'],
        ])->assertRedirect();

        $this->assertSame('present', DaycareAttendance::where('student_id', $ali->id)->value('status'));
        $this->assertSame('Sick', DaycareAttendance::where('student_id', $bala->id)->value('note'));

        // Clearing a mark removes it.
        $this->actingAs($teacher)->post(route('daycare_attendance.save', '2026-12-01'), ['status' => [$ali->id => '', $bala->id => 'absent']]);
        $this->assertFalse(DaycareAttendance::where('student_id', $ali->id)->exists());
        $this->actingAs($teacher)->get(route('daycare_attendance.month', ['month' => '2026-12']))->assertForbidden();
    }

    public function test_daycare_and_bath_lunch_are_billed_by_days_present(): void
    {
        $ali = $this->student('Ali');
        $days = 0;
        for ($d = 1; $days < 16; $d++) {
            $date = sprintf('2026-11-%02d', $d);
            if (\Carbon\Carbon::parse($date)->isWeekend()) continue;
            $this->mark($ali, $date, $days < 14 ? 'present' : 'absent');
            $days++;
        }

        // Off by default: the full monthly fee, whatever the attendance.
        $this->assertEquals(['amount' => 350.0, 'daily' => 17.5, 'days' => null], FeeBreakdown::for($ali, 2026, 11)['daycare']);
        Setting::set('bill_by_attendance', 1);

        $bill = FeeBreakdown::for($ali, 2026, 11);
        $this->assertEquals(['amount' => 245.0, 'daily' => 17.5, 'days' => 14], $bill['daycare']);
        $this->assertEquals(112.0, $bill['bath_lunch']['amount']);
        $this->assertEquals(357.0, $ali->monthlyCharges(2026, 11)['total']);

        // A month with no attendance taken in the branch: the full monthly fee.
        $this->assertEquals(['amount' => 350.0, 'daily' => 17.5, 'days' => null], FeeBreakdown::for($ali, 2026, 10)['daycare']);
    }

    public function test_billing_by_days_is_capped_at_the_monthly_fee(): void
    {
        $ali = $this->student('Ali');
        // December 2026 has 23 weekdays; Ali comes every one of them.
        foreach (\Carbon\CarbonPeriod::create('2026-12-01', '2026-12-31') as $day) {
            if (! $day->isWeekend()) $this->mark($ali, $day->toDateString(), 'present');
        }
        Setting::set('bill_by_attendance', 1);

        $this->assertEquals(['amount' => 350.0, 'daily' => 17.5, 'days' => 23], FeeBreakdown::for($ali, 2026, 12)['daycare']);
        $this->assertEquals(160.0, FeeBreakdown::for($ali, 2026, 12)['bath_lunch']['amount']);
    }

    public function test_one_to_one_is_billed_by_lessons_and_cancelled_ones_are_free(): void
    {
        $ali = $this->student('Ali');
        $teacher = $this->user('teacher');
        // Tuesdays: December 2026 has five (1, 8, 15, 22, 29), but at most four are charged.
        $class = OneToOneClass::create([
            'student_id' => $ali->id, 'teacher_id' => $teacher->id, 'subject' => 'Maths', 'day' => 2,
            'start_time' => '16:00', 'end_time' => '17:00', 'monthly_fee' => 220, 'commission_percent' => 30,
            'start_date' => '2026-11-01', 'is_active' => true,
        ]);

        $this->assertSame(220.0, FeeBreakdown::for($ali, 2026, 12)['one_to_one'][0]['amount']);
        Setting::set('bill_by_attendance', 1);

        $line = FeeBreakdown::for($ali, 2026, 12)['one_to_one'][0];
        $this->assertSame(['subject' => 'Maths', 'price' => 55.0, 'lessons' => 4, 'amount' => 220.0, 'cancelled' => []], $line);

        ClassAttendance::create(['attendable_type' => OneToOneClass::class, 'attendable_id' => $class->id, 'date' => '2026-12-15', 'student_id' => $ali->id, 'status' => 'cancelled']);
        $line = FeeBreakdown::for($ali, 2026, 12)['one_to_one'][0];
        $this->assertSame(165.0, $line['amount']);
        $this->assertSame(['15/12'], $line['cancelled']);

        // A cancelled lesson does not lower the attendance rate.
        $this->assertNull(ClassAttendance::rateOf(collect(['cancelled' => 1])));
    }

    public function test_bill_page_groups_brothers_and_sisters(): void
    {
        $month = new AccountMonth(['month' => '12', 'year' => '2026', 'is_active' => 1]);
        $month->branch_id = $this->branch->id;
        $month->save();
        foreach ([$this->student('Lawrence', '012-111 2222'), $this->student('Laura', '0121112222'), $this->student('Other', '013-999 0000')] as $s) {
            Account::create(['student_id' => $s->id, 'account_month_id' => $month->id, 'tuition' => 350, 'total' => 350]);
        }

        $page = $this->actingAs($this->user('admin'))->get(route('account_month.edit', $month))->assertOk();
        $this->assertSame(2, substr_count($page->getContent(), 'data-family="60121112222"'));
        $this->assertSame(2, substr_count($page->getContent(), 'fa-children'));
        $page->assertSee('December 2026');
    }
}
