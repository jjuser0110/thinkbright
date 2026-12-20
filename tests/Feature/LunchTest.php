<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\DaycareAttendance;
use App\Models\LeaveApplication;
use App\Models\LunchDay;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LunchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin', 'Admin');
        $this->actingAs($this->admin);
    }

    private function user(string $role, string $name): User
    {
        $user = new User(['name' => $name, 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $user->branch_id = Branch::orderBy('id')->value('id');
        $user->save();

        return $user;
    }

    public function test_suggested_list_saved_with_expense_and_shown_on_dashboard(): void
    {
        // Lunch is Monday to Friday only: use a fixed Monday so this passes on any day (Laravel clears it after the test).
        \Carbon\Carbon::setTestNow('2026-12-14 10:00:00');

        $ali = Student::create(['name' => 'Ali', 'is_active' => 1, 'bath_lunch' => 1]);
        $abu = Student::create(['name' => 'Abu', 'is_active' => 1, 'bath_lunch' => 1]);
        Student::create(['name' => 'NoLunch', 'is_active' => 1]);
        DaycareAttendance::create(['student_id' => $abu->id, 'date' => today()->toDateString(), 'status' => 'absent']);
        $amy = $this->user('teacher', 'Amy');
        $ben = $this->user('teacher', 'Ben');
        LeaveApplication::create(['user_id' => $ben->id, 'type' => 'annual', 'start_date' => today(), 'end_date' => today(), 'days' => 1, 'status' => 'approved']);

        // Suggested: Ali and Abu (absent on the day still counts: lunch is ordered first) and Amy (Ben on leave) = 3 sets.
        $this->get(route('lunch.index'))->assertOk()->assertSee('Not saved yet');
        $this->assertSame(3, \App\Support\LunchList::count(today()));
        $this->get(route('dashboard'))->assertSeeInOrder(['tb-counts', '>Lunch</span>', 'tb-stat-value">3<'], false);

        $this->post(route('lunch.store'), ['date' => today()->toDateString(), 'student_ids' => [$ali->id], 'teacher_ids' => [$amy->id],
            'extra_sets' => 1, 'price_per_set' => 5])->assertRedirect();
        $day = LunchDay::firstOrFail();
        $this->assertSame(3, $day->sets());
        $this->assertSame(15.0, (float) $day->total);

        $expense = Payment::where('category', 'lunch')->firstOrFail();
        $this->assertSame(15.0, (float) $expense->amount);
        $this->assertTrue($expense->source->is($day));

        // Saving again updates the same day and expense.
        $this->post(route('lunch.store'), ['date' => today()->toDateString(), 'student_ids' => [$ali->id, $abu->id], 'teacher_ids' => [$amy->id], 'price_per_set' => 5]);
        $this->assertSame(1, LunchDay::count());
        $this->assertSame(1, Payment::where('category', 'lunch')->count());
        $this->assertSame(15.0, (float) Payment::where('category', 'lunch')->value('amount'));
        $this->get(route('lunch.index'))->assertSee('3 sets');
    }

    public function test_teachers_cannot_open_lunch(): void
    {
        $this->actingAs($this->user('teacher', 'Amy'))->get(route('lunch.index'))->assertForbidden();
    }
}
