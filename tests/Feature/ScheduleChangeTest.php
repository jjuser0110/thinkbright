<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ClassScheduleChange;
use App\Models\OneToOneClass;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Support\ClassSessions;
use App\Support\FeeBreakdown;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A class moved to another weekday mid-month: the old day before the change, the new day from it. */
class ScheduleChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_lessons_before_the_change_keep_the_old_day(): void
    {
        Carbon::setTestNow('2027-03-17 10:00'); // a Wednesday
        Setting::set('bill_by_attendance', 1);
        $branch = Branch::orderBy('id')->value('id');
        $amy = new User(['name' => 'Amy', 'username' => 'amy'.uniqid(), 'role' => 'teacher', 'is_active' => 1, 'password' => 'x']);
        $amy->branch_id = $branch;
        $amy->save();
        $ali = new Student(['name' => 'Ali', 'is_active' => 1]);
        $ali->branch_id = $branch;
        $ali->save();
        $class = OneToOneClass::create(['student_id' => $ali->id, 'teacher_id' => $amy->id, 'subject' => 'BI', 'day' => 3, 'start_time' => '14:00', 'end_time' => '15:00',
            'monthly_fee' => 220, 'commission_percent' => 50, 'start_date' => '2027-01-01', 'is_active' => true]);

        // Wednesday -> Tuesday from today (17 March).
        $class->update(['day' => 2]);
        $this->assertSame(1, ClassScheduleChange::count());
        $dates = ClassSessions::between([$class->fresh()], Carbon::parse('2027-03-01'), Carbon::parse('2027-03-31'))->map(fn ($s) => $s['date']->format('j'))->all();
        $this->assertSame(['3', '10', '23', '30'], $dates); // not all five Tuesdays of March
        $this->assertSame(['lessons' => 4, 'amount' => 220.0], array_intersect_key(FeeBreakdown::for($ali->fresh(), 2027, 3)['one_to_one'][0], ['lessons' => 1, 'amount' => 1]));
        $this->assertSame(4, FeeBreakdown::for($ali->fresh(), 2027, 4)['one_to_one'][0]['lessons']); // April: Tuesdays only

        // A class that has not started yet keeps no history.
        $new = OneToOneClass::create(['student_id' => $ali->id, 'teacher_id' => $amy->id, 'subject' => 'BM', 'day' => 1, 'start_time' => '16:00', 'end_time' => '17:00',
            'monthly_fee' => 220, 'commission_percent' => 50, 'start_date' => '2027-04-01', 'is_active' => true]);
        $new->update(['day' => 4]);
        $this->assertSame(1, ClassScheduleChange::count());
    }
}
