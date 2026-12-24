<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\OneToOneClass;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillRefreshTest extends TestCase
{
    use RefreshDatabase;

    private User $amy;
    private Student $ali;
    private AccountMonth $march;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-03 09:00');
        $admin = $this->user('Admin', 'admin');
        $this->amy = $this->user('Amy', 'teacher');
        $this->actingAs($admin);
        $this->ali = Student::create(['name' => 'Ali', 'is_active' => 1]);
        $this->march = AccountMonth::create(['month' => '03', 'year' => '2027', 'is_active' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $name, string $role): User
    {
        $u = new User(['name' => $name, 'username' => strtolower($name).'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $u->branch_id = Branch::orderBy('id')->value('id');
        $u->save();

        return $u;
    }

    private function bill(AccountMonth $month, array $extra = []): Account
    {
        return Account::create(['student_id' => $this->ali->id, 'account_month_id' => $month->id, 'deposit' => 50, 'total' => 50] + $extra);
    }

    public function test_one_to_one_changes_update_unpaid_bills_of_this_month_only(): void
    {
        $unpaid = $this->bill($this->march);
        $paid = $this->bill(AccountMonth::create(['month' => '04', 'year' => '2027', 'is_active' => 1]), ['paid' => now()]);
        $past = $this->bill(AccountMonth::create(['month' => '02', 'year' => '2027', 'is_active' => 1]));

        $class = OneToOneClass::create(['student_id' => $this->ali->id, 'teacher_id' => $this->amy->id, 'subject' => 'Maths', 'day' => 1,
            'start_time' => '15:00', 'end_time' => '16:30', 'monthly_fee' => 220, 'commission_percent' => 50, 'start_date' => '2027-01-01', 'is_active' => true]);
        $this->assertEquals(220, $unpaid->fresh()->one_to_one);
        $this->assertEquals(270, $unpaid->fresh()->total);       // deposit typed on the bill stays
        $this->assertNull($paid->fresh()->one_to_one);            // paid: not touched
        $this->assertNull($past->fresh()->one_to_one);            // past month: not touched

        // Edited from the student form: the fee changes on the bill and we go back to the student form.
        $back = route('student.edit', $this->ali).'#one-to-one';
        $this->get(route('student.edit', $this->ali))->assertOk()->assertSee('fa-pencil-alt', false)
            ->assertSee(e(route('one_to_one.edit', [$class, 'back' => $back])), false);
        $this->put(route('one_to_one.update', $class), ['student_id' => $this->ali->id, 'teacher_id' => $this->amy->id, 'subject' => 'Maths', 'day' => 1,
            'start_time' => '15:00', 'end_time' => '16:30', 'monthly_fee' => 240, 'commission_percent' => 50, 'start_date' => '2027-01-01', 'is_active' => 1, 'back' => $back])
            ->assertRedirect($back);
        $this->assertEquals(236, $unpaid->fresh()->one_to_one);  // from today (3 March): the lesson of 1 March keeps RM220, the other 4 are RM240

        $class->delete();
        $this->assertNull($unpaid->fresh()->one_to_one);
        $this->assertEquals(50, $unpaid->fresh()->total);
    }

    public function test_student_services_and_opening_the_account_page_update_the_bill(): void
    {
        $unpaid = $this->bill($this->march);
        $this->post(route('student.update', $this->ali), ['name' => 'Ali', 'is_active' => 1, 'bath_lunch' => 1, 'bath_lunch_fee' => 150]);
        $this->assertEquals(150, $unpaid->fresh()->food);

        // A change made straight in the database still shows when the page is opened.
        $this->ali->forceFill(['bath_lunch_fee' => 160])->save();
        $this->get(route('account_month.edit', $this->march))->assertOk()->assertDontSee('Copy table')->assertDontSee('Apply enrolment fees');
        $this->assertEquals(160, $unpaid->fresh()->food);
    }
}
