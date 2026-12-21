<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Fees, banks, reports and branches are for the superadmin; an admin still does the daily work, keeps the schools and the own bank accounts. */
class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    private const CLOSED = ['school.destroy', 'bank.', 'bank_account.destroy', 'bank_account.transaction.destroy', 'report.', 'branch.', 'admin_account.', 'activity_log.'];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = new User(['name' => 'Admin', 'username' => 'adm', 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $this->admin->branch_id = Branch::orderBy('id')->value('id');
        $this->admin->save();
    }

    public function test_admin_is_refused_on_every_closed_route(): void
    {
        $this->actingAs($this->admin);
        $tried = 0;
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! \Illuminate\Support\Str::startsWith($name, self::CLOSED) || $name === 'branch.switch') {   // switch: own branches, see AdminAccountTest
                continue;
            }
            $this->assertContains('superadmin', $route->gatherMiddleware(), $name);
            $url = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $status = $this->call($method, $url)->status();
                // A page of a record that does not exist is "not found" before the role is checked; the middleware is asserted above.
                $this->assertContains($status, str_contains($route->uri(), '{') ? [403, 404] : [403], "$method $name");
                $tried++;
            }
        }
        $this->assertGreaterThan(25, $tried);
        $this->post(route('user.handling_percent'), ['handling_commission_percent' => 99])->assertForbidden();   // a Fee Setting value

        // With real records too.
        $school = School::create(['name' => 'SK Satu']);
        $account = BankAccount::create(['bank_id' => 1, 'account_name' => 'Centre', 'capital' => 0, 'amount' => 0]);
        $this->post(route('school.destroy', $school))->assertForbidden();
        $this->post(route('bank_account.destroy', $account))->assertForbidden();
        $this->get(route('branch.show', $this->admin->branch_id))->assertForbidden();
        $this->assertNotNull($school->fresh());
    }

    public function test_menu_and_dashboard_link_to_none_of_them(): void
    {
        $closed = ['bank.index', 'report.index', 'branch.index', 'branch.performance', 'branch.transfer', 'admin_account.index'];
        $html = $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()->getContent();
        foreach ($closed as $r) {
            $this->assertStringNotContainsString('"'.route($r).'"', $html, $r);
        }
        foreach (['school.index', 'user.index', 'salary.index', 'payment.index', 'account_month.index', 'extra_received.index', 'bank_account.index'] as $r) {
            $this->assertStringContainsString('"'.route($r).'"', $html, $r);
        }

        $this->asSuperadmin(function () use ($closed) {
            $html = $this->get(route('dashboard'))->assertOk()->getContent();
            foreach ($closed as $r) {
                $this->assertStringContainsString('"'.route($r).'"', $html, $r);
                $this->get(route($r))->assertOk();
            }
        });
    }

    public function test_admin_keeps_the_schools_which_have_no_transport_price(): void
    {
        $school = School::create(['name' => 'SK Satu', 'transport_fee' => 80]);
        $this->actingAs($this->admin);
        $this->get(route('school.index'))->assertOk()->assertSee('SK Satu')->assertDontSee('80.00')->assertDontSee(route('school.destroy', $school));
        $this->get(route('school.edit', $school))->assertOk()->assertDontSee('transport_fee');
        $this->post(route('school.update', $school), ['name' => 'SK Satu Jaya', 'address' => 'Jalan 1', 'transport_fee' => 1])->assertSessionHasNoErrors()->assertRedirect(route('school.index'));
        $this->assertSame(['SK Satu Jaya', 'Jalan 1', '80.00'], array_values($school->fresh()->only(['name', 'address', 'transport_fee'])));   // the old price is kept, not used
        $this->post(route('school.store'), ['name' => 'SK Dua'])->assertSessionHasNoErrors();
        $this->asSuperadmin(fn () => $this->get(route('school.index'))->assertSee(route('school.destroy', $school))->assertDontSee('80.00'));
    }

    public function test_transport_price_is_typed_on_each_student(): void
    {
        $school = School::create(['name' => 'SK Satu', 'transport_fee' => 80]);
        $this->actingAs($this->admin);
        $kid = ['name' => 'Kid', 'is_active' => 1, 'school_id' => $school->id];
        foreach ([[], ['transport_fee' => ''], ['transport_fee' => 0]] as $none) {
            $this->post(route('student.store'), $kid + ['transport' => 1] + $none)->assertSessionHasErrors('transport_fee');
        }
        $this->post(route('student.store'), $kid + ['transport' => 1, 'transport_fee' => 120])->assertSessionHasNoErrors();
        $s = Student::where('name', 'Kid')->sole();
        $this->assertSame(120.0, $s->monthlyCharges()['transport']);

        // Never the school's price; the quick switch on the list asks for a price first.
        $s->update(['transport' => false, 'transport_fee' => 0]);
        $this->get(route('student.edit', $s))->assertOk()->assertDontSee('value="0.00" placeholder="" data-service-fee="transport"', false);
        $this->post(route('student.service', $s), ['service' => 'transport'])->assertRedirect(route('student.edit', $s))->assertSessionHas('error');
        $this->assertFalse((bool) $s->fresh()->transport);
        $s->update(['transport' => true, 'transport_fee' => null]);
        $this->assertSame(0.0, $s->fresh()->monthlyCharges()['transport']);
        $s->update(['transport' => false, 'transport_fee' => 90]);
        $this->post(route('student.service', $s), ['service' => 'transport'])->assertSessionHas('success');
        $this->assertSame(90.0, $s->fresh()->monthlyCharges()['transport']);
    }

    public function test_admin_keeps_the_bank_accounts_of_the_own_branch(): void
    {
        $bank = \App\Models\Bank::create(['name' => 'Maybank'])->id;
        $other = new BankAccount(['bank_id' => $bank, 'account_name' => 'Other Public', 'account_no' => '9', 'capital' => 0, 'amount' => 50]);
        $other->branch_id = Branch::create(['name' => 'Other', 'is_active' => true])->id;
        $other->save();

        $this->actingAs($this->admin);
        $this->get(route('bank_account.create'))->assertOk()->assertSee('Maybank');
        $this->post(route('bank_account.store'), ['account_name' => 'X', 'capital' => 'abc'])->assertSessionHasErrors(['bank_id', 'account_no']);
        $this->post(route('bank_account.store'), ['bank_id' => $bank, 'account_name' => "Tan's', alert(1)", 'account_no' => '0123', 'capital' => '88.80', 'branch_id' => $other->branch_id])->assertSessionHasNoErrors();
        $mine = BankAccount::allBranches()->where('account_no', '0123')->sole();
        $this->assertSame([$this->admin->branch_id, 88.8], [$mine->branch_id, (float) $mine->amount]);

        $this->get(route('bank_account.index'))->assertOk()->assertDontSee('Other Public')->assertSee('Add Bank Account')->assertSee('step="0.01"', false)
            ->assertSee(route('bank_account.edit', $mine))->assertDontSee(route('bank_account.destroy', $mine))->assertDontSee("', alert(1)'", false);
        $move = fn (string $to, $account, $amount) => $this->post(route("bank_account.transaction.$to"), ['bank_account_id' => $account->id, 'amount' => $amount, 'date' => '2026-12-02', 'remarks' => 'Cash']);
        $move('deposit', $mine, 1.25)->assertSessionHasNoErrors();
        $move('withdraw', $mine, 10.05)->assertSessionHasNoErrors();
        $this->assertSame(80.0, (float) $mine->fresh()->amount);
        $row = $mine->transactions()->where('type', 'deposit')->sole();
        $this->post(route('bank_account.transaction.update'), ['transaction_id' => $row->id, 'bank_account_id' => $mine->id, 'amount' => 2.25, 'date' => '2026-12-02'])->assertSessionHasNoErrors();
        $this->assertSame(81.0, (float) $mine->fresh()->amount);
        $this->post(route('bank_account.recalculate', $mine))->assertRedirect();

        // Editing never touches the balance, even when it is posted.
        $this->post(route('bank_account.update', $mine), ['bank_id' => $bank, 'account_name' => 'Centre', 'account_no' => '0124', 'capital' => 9, 'amount' => 9])->assertSessionHasNoErrors();
        $this->assertSame(['Centre', 81.0, 88.8], [$mine->fresh()->account_name, (float) $mine->fresh()->amount, (float) $mine->fresh()->capital]);

        // Deleting is for the superadmin; another branch's account is closed.
        $this->get(route('bank_account.transaction', $mine))->assertOk()->assertSee('81.00')->assertDontSee(route('bank_account.transaction.destroy', $row));
        $this->post(route('bank_account.destroy', $mine))->assertForbidden();
        $this->post(route('bank_account.transaction.destroy', $row))->assertForbidden();
        foreach (['edit', 'transaction'] as $page) {
            $this->get(route("bank_account.$page", $other))->assertNotFound();
        }
        $this->post(route('bank_account.recalculate', $other))->assertNotFound();
        $move('deposit', $other, 5);
        $this->assertSame(50.0, (float) BankAccount::allBranches()->find($other->id)->amount);

        // A row that belongs to an expense is changed from the expense only.
        $this->post(route('payment.store'), ['month_year' => '2026-12', 'title' => 'Diesel', 'amount' => 50, 'category' => 'transport', 'bank_account_id' => $mine->id, 'paid_date' => '2026-12-10'])->assertSessionHasNoErrors();
        $linked = $mine->transactions()->whereNotNull('source_type')->sole();
        $this->post(route('bank_account.transaction.update'), ['transaction_id' => $linked->id, 'bank_account_id' => $mine->id, 'amount' => 1, 'date' => '2026-12-02'])->assertForbidden();
        $this->assertSame(31.0, (float) $mine->fresh()->amount);
    }

    public function test_percentages_and_leave_days_take_decimals(): void
    {
        $amy = new User(['name' => 'Amy', 'username' => 'amy', 'role' => 'teacher', 'is_active' => 1, 'password' => 'x', 'no_of_annual_leave' => 14]);
        $amy->branch_id = $this->admin->branch_id;
        $amy->save();
        $this->actingAs($this->admin);
        $save = fn (array $d) => $this->post(route('user.update', $amy), $d + ['name' => 'Amy', 'username' => 'amy', 'role' => 'teacher', 'is_active' => 1]);
        $save(['no_of_annual_leave' => '14.5', 'no_of_sick_leave' => '7.5', 'handling_commission_percent' => '2.75'])->assertSessionHasNoErrors();
        $amy->refresh();
        $this->assertSame([14.5, 7.5, 2.75], [$amy->no_of_annual_leave, $amy->no_of_sick_leave, (float) $amy->handling_commission_percent]);
        $this->get(route('user.edit', $amy))->assertOk()->assertSee('value="14.5"', false)->assertSee('value="2.75"', false);
        $save(['no_of_annual_leave' => '14.3'])->assertSessionHasErrors('no_of_annual_leave');   // whole or half days only
    }

    public function test_admin_still_picks_schools_and_bank_accounts_in_forms(): void
    {
        $school = School::create(['name' => 'SK Pilihan']);
        $account = BankAccount::create(['bank_id' => 1, 'account_name' => 'Centre Maybank', 'capital' => 0, 'amount' => 0]);
        $this->actingAs($this->admin);

        $this->get(route('student.create'))->assertOk()->assertSee('SK Pilihan');
        $this->post(route('student.store'), ['name' => 'New Kid', 'is_active' => 1, 'school_id' => $school->id])->assertSessionHasNoErrors();
        $kid = Student::where('name', 'New Kid')->sole();
        $this->assertSame($school->id, (int) $kid->school_id);
        $this->get(route('student.edit', $kid))->assertOk()->assertSee('SK Pilihan');

        // A school that is not in the list: typed on the form, by name only; the same name again is not added twice.
        $this->post(route('student.store'), ['name' => 'Kid Two', 'is_active' => 1, 'school_id' => '', 'new_school' => '  SK  Baru '])->assertSessionHasNoErrors();
        $new = School::where('name', 'SK Baru')->sole();
        $this->assertNull($new->transport_fee);
        $this->assertSame($new->id, (int) Student::where('name', 'Kid Two')->value('school_id'));
        $this->post(route('student.update', $kid), ['name' => 'New Kid', 'is_active' => 1, 'school_id' => $school->id, 'new_school' => 'sk baru'])->assertSessionHasNoErrors();
        $this->assertSame($new->id, (int) $kid->fresh()->school_id);
        $this->assertSame(2, School::count());
        $this->post(route('student.update', $kid), ['name' => 'New Kid', 'is_active' => 1, 'school_id' => $school->id])->assertSessionHasNoErrors();   // picked from the list as before
        $this->assertSame($school->id, (int) $kid->fresh()->school_id);
        $this->post(route('student.store'), ['name' => '', 'is_active' => 1, 'new_school' => 'SK Tak Jadi']);   // not saved: no school left behind
        $this->assertSame(2, School::count());

        $this->get(route('payment.create'))->assertOk()->assertSee('Centre Maybank');
        $this->post(route('payment.store'), ['month_year' => '2026-12', 'title' => 'Diesel', 'amount' => 50, 'category' => 'transport', 'bank_account_id' => $account->id, 'paid_date' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->assertSame(-50.0, (float) $account->fresh()->amount);
        $this->get(route('salary.index'))->assertOk();
    }
}
