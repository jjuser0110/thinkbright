<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\MakeupLesson;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OneToOneDeductionTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;
    private Student $ali;
    private OneToOneClass $class;
    private MakeupLesson $missed;

    protected function setUp(): void
    {
        parent::setUp();
        $branch = Branch::orderBy('id')->value('id');
        $admin = new User(['name' => 'Admin', 'username' => 'admin_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = $branch;
        $admin->save();
        $this->teacher = new User(['name' => 'Amy', 'username' => 'amy_'.uniqid(), 'role' => 'teacher', 'is_active' => 1, 'password' => 'x']);
        $this->teacher->branch_id = $branch;
        $this->teacher->save();
        $this->actingAs($admin);

        $this->ali = Student::create(['name' => 'Ali', 'is_active' => 1]);
        $this->class = OneToOneClass::create(['student_id' => $this->ali->id, 'teacher_id' => $this->teacher->id, 'subject' => 'Maths', 'day' => 1,
            'start_time' => '15:00', 'end_time' => '16:30', 'monthly_fee' => 220, 'commission_percent' => 50, 'start_date' => '2027-01-01', 'is_active' => true]);
        // Ali was absent on Monday 15 March 2027 (March is already paid).
        $this->missed = MakeupLesson::create(['one_to_one_class_id' => $this->class->id, 'student_id' => $this->ali->id,
            'missed_date' => '2027-03-15', 'reason' => 'student_absent', 'status' => 'waiting']);
    }

    public function test_cancelled_lesson_is_deducted_from_next_months_bill(): void
    {
        $this->assertSame(220.0, $this->ali->monthlyCharges(2027, 4)['one_to_one']);
        $this->get(route('makeup.edit', $this->missed))->assertOk()->assertDontSee('Absent in')->assertSee('Make-up on another day (no deduction)')->assertSee('Cancel, no make-up (deduct RM'.number_format(\App\Support\Commission::lessonPrice($this->missed->oneToOneClass), 2).')')->assertSee('id="deduct"  style="display:none"', false)->assertSee('Deduct RM'.number_format(\App\Support\Commission::lessonPrice($this->missed->oneToOneClass), 2).' from the bill of');

        $this->put(route('makeup.update', $this->missed), ['plan' => 'none'])->assertRedirect();
        $m = $this->missed->fresh();
        $this->assertSame('2027-03', $m->absentMonth());
        $this->assertSame('2027-04', $m->apply_month);
        $this->assertSame(55.0, (float) $m->deduct_amount);

        $this->assertSame(220.0, $this->ali->monthlyCharges(2027, 3)['one_to_one']);
        $this->assertSame(165.0, $this->ali->monthlyCharges(2027, 4)['one_to_one']);
        $this->get(route('makeup.index', ['status' => 'skipped']))->assertOk()->assertSee('Deduct RM55.00 from 2027-04 bill');
    }

    public function test_cancelled_lesson_is_not_deducted_twice_when_bills_go_by_attendance(): void
    {
        \App\Models\ClassAttendance::create(['attendable_type' => OneToOneClass::class, 'attendable_id' => $this->class->id,
            'date' => '2027-03-15', 'student_id' => $this->ali->id, 'status' => 'cancelled']);
        $this->put(route('makeup.update', $this->missed), ['plan' => 'none'])->assertRedirect();

        // Full monthly fees: March is charged in full, so April gets the deduction.
        $this->assertSame(220.0, $this->ali->monthlyCharges(2027, 3)['one_to_one']);
        $this->assertSame(165.0, $this->ali->monthlyCharges(2027, 4)['one_to_one']);

        // By attendance: March already leaves the lesson out, so April stays full.
        \App\Models\Setting::updateOrCreate(['key' => 'bill_by_attendance'], ['value' => '1']);
        \Illuminate\Support\Facades\Cache::forget('settings');
        $this->assertSame(165.0, $this->ali->monthlyCharges(2027, 3)['one_to_one']);
        $this->assertSame(220.0, $this->ali->monthlyCharges(2027, 4)['one_to_one']);
        $this->get(route('makeup.edit', $this->missed))->assertOk()->assertSee('already not charged');
        $this->get(route('makeup.index', ['status' => 'skipped']))->assertOk()->assertDontSee('Deduct RM55.00');
    }

    public function test_admin_can_choose_the_month_and_replacement_counts_in_its_own_month(): void
    {
        $this->put(route('makeup.update', $this->missed), ['plan' => 'none', 'apply_month' => '2027-05']);
        $this->assertSame(220.0, $this->ali->monthlyCharges(2027, 4)['one_to_one']);
        $this->assertSame(165.0, $this->ali->monthlyCharges(2027, 5)['one_to_one']);

        // Changed to a replacement lesson in April: no deduction, recorded for April.
        $this->put(route('makeup.update', $this->missed), ['plan' => 'makeup', 'makeup_date' => '2027-04-10', 'start_time' => '10:00', 'end_time' => '11:30', 'teacher_id' => $this->teacher->id]);
        $m = $this->missed->fresh();
        $this->assertSame('2027-04', $m->apply_month);
        $this->assertNull($m->deduct_amount);
        $this->assertSame('scheduled', $m->status);
        $this->assertSame(220.0, $this->ali->monthlyCharges(2027, 5)['one_to_one']);
    }
}
