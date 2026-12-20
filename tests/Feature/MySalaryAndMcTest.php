<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\LeaveApplication;
use App\Models\Salary;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MySalaryAndMcTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $name): User
    {
        $user = new User(['name' => $name, 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $user->branch_id = Branch::orderBy('id')->value('id');
        $user->save();

        return $user;
    }

    public function test_teacher_sees_only_own_payslips(): void
    {
        $amy = $this->user('teacher', 'Amy Teacher');
        $ben = $this->user('teacher', 'Ben Teacher');
        $mine = Salary::create(['user_id' => $amy->id, 'year_month' => '2026-11', 'month' => '11', 'year' => '2026', 'payment_date' => '2026-11-30', 'gross_pay' => 2500, 'net_pay' => 2219.5]);
        $other = Salary::create(['user_id' => $ben->id, 'year_month' => '2026-11', 'month' => '11', 'year' => '2026', 'payment_date' => '2026-11-30', 'gross_pay' => 3100, 'net_pay' => 2777.7]);
        // A payslip shows once the salary is marked paid.
        Salary::whereKey([$mine->id, $other->id])->update(['paid_at' => '2026-11-30 12:00:00']);

        $this->actingAs($amy)->get(route('my_salary.index'))->assertOk()
            ->assertSee('November 2026')->assertSee('2,219.50')->assertDontSee('2,777.70');
        $this->actingAs($amy)->post(route('my_salary.pdf'), ['salary_id' => $mine->id])->assertOk()->assertJsonFragment(['net_pay' => 2219.5]);
        $this->actingAs($amy)->post(route('my_salary.pdf'), ['salary_id' => $other->id])->assertNotFound();
        // The admin salary pages stay admin-only.
        $this->actingAs($amy)->get(route('salary.index'))->assertForbidden();
    }

    public function test_mc_upload_with_sick_leave_and_later(): void
    {
        Storage::fake('local');
        $amy = $this->user('teacher', 'Amy Teacher');
        $admin = $this->user('admin', 'Boss');
        $amy->forceFill(['no_of_sick_leave' => 14])->save();
        $monday = now()->addWeek()->startOfWeek()->toDateString();

        $this->actingAs($amy)->post(route('my_leave.store'), [
            'type' => 'sick', 'start_date' => $monday, 'end_date' => $monday,
            'mc' => UploadedFile::fake()->image('mc.jpg'),
        ])->assertSessionHasNoErrors();
        $leave = LeaveApplication::first();
        $this->assertNotNull($leave->mc_path);
        Storage::disk('local')->assertExists($leave->mc_path);

        // The teacher and an admin can open it; another teacher cannot.
        $this->actingAs($amy)->get(route('my_leave.mc', $leave))->assertOk();
        $this->actingAs($admin)->get(route('my_leave.mc', $leave))->assertOk();
        $this->actingAs($this->user('teacher', 'Ben'))->get(route('my_leave.mc', $leave))->assertForbidden();
        $this->actingAs($admin)->get(route('leave.index'))->assertSee('View MC');

        // Replacing it later removes the old file. Only PDF or images are accepted.
        $old = $leave->mc_path;
        $this->actingAs($amy)->post(route('my_leave.upload_mc', $leave), ['mc' => UploadedFile::fake()->create('mc.pdf', 200, 'application/pdf')])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($old);
        $this->actingAs($amy)->post(route('my_leave.upload_mc', $leave), ['mc' => UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('mc');
    }

    public function test_teacher_profile_contributions_fill_the_payslip(): void
    {
        $admin = $this->user('superadmin', 'Boss');   // pay fields and Payroll are superadmin only
        $amy = $this->user('teacher', 'Amy Teacher');
        $this->actingAs($admin)->post(route('user.update', $amy), [
            'name' => $amy->name, 'username' => $amy->username, 'role' => 'teacher', 'is_active' => 1,
            'basic_salary' => 2800, 'allowances' => 150, 'contributions' => ['form' => 1, 'epf' => 1, 'epf_employee' => 12, 'sip' => 1],
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->getJson(route('salary.prefill', ['user_id' => $amy->id, 'year_month' => '2026-12']))->assertOk()
            ->assertJsonPath('basic', '2800.00')
            ->assertJsonPath('fixed.allowances', '150.00')
            ->assertJsonPath('rates.epf_employee', 12)
            ->assertJsonPath('rates.on', ['epf' => true, 'socso' => false, 'sip' => true])
            ->assertJsonMissingPath('fixed.epf')   // EPF, SOCSO and EIS come from the official tables
            ->assertJsonMissingPath('fixed.income_tax');
    }
}
