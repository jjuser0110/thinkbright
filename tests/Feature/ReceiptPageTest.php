<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountMonth;
use App\Models\Branch;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The receipt page shows what was collected per item, the total, and what is still unpaid. */
class ReceiptPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_collected_and_unpaid_totals(): void
    {
        $branch = Branch::orderBy('id')->value('id');
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = $branch;
        $admin->save();
        $month = new AccountMonth(['month' => 11, 'year' => 2026, 'is_active' => 1]);
        $month->branch_id = $branch;
        $month->save();

        foreach ([['Ali', 350, 160, now()], ['Bala', 320, 0, now()], ['Chong', 300, 0, null]] as [$name, $tuition, $food, $paid]) {
            $s = new Student(['name' => $name, 'is_active' => 1]);
            $s->branch_id = $branch;
            $s->save();
            Account::create(['student_id' => $s->id, 'account_month_id' => $month->id, 'tuition' => $tuition, 'food' => $food, 'total' => $tuition + $food, 'paid' => $paid]);
        }

        // The leftover school links under /receipt are gone.
        $this->actingAs($admin)->get('/receipt/create')->assertNotFound();
        $this->actingAs($admin)->post('/receipt/destroy/1')->assertNotFound();

        // The old Receipt page opens that month's account, where paid rows have a receipt to download.
        $this->actingAs($admin)->get(route('receipt.index', ['month_filter' => '2026-11']))->assertRedirect(route('account_month.edit', $month));
        $chong = Account::whereHas('student', fn ($q) => $q->where('name', 'Chong'))->firstOrFail();
        $this->actingAs($admin)->get(route('account_month.edit', $month))->assertOk()->assertSee('data-receipt', false)->assertSee('function pdf_generate', false);

        // Ticking Paid gives the receipt a number; the receipt has every item on the bill.
        $this->actingAs($admin)->postJson(route('account_month.cell', $month), ['account_id' => $chong->id, 'field' => 'paid', 'value' => 'yes'])
            ->assertOk()->assertJsonPath('receipt_no', now()->format('Ym').'0001');
        $this->actingAs($admin)->postJson(route('receipt.pdfDetails'), ['account_id' => $chong->id, 'selected_field' => array_keys(\App\Http\Controllers\ReceiptController::ITEMS)])
            ->assertOk()->assertJsonPath('receipt_no', now()->format('Ym').'0001')->assertJsonPath('total', 300);
        // Un-ticking hides it; ticking again keeps the same number.
        $this->actingAs($admin)->postJson(route('account_month.cell', $month), ['account_id' => $chong->id, 'field' => 'paid', 'value' => 'no'])->assertJsonPath('receipt_no', null);
        $this->actingAs($admin)->postJson(route('account_month.cell', $month), ['account_id' => $chong->id, 'field' => 'paid', 'value' => 'yes'])->assertJsonPath('receipt_no', now()->format('Ym').'0001');

        // The student's page sends 1-to-1 enrolment to the student form; the 1-to-1 form still preselects the student.
        $ali = Student::where('name', 'Ali')->first();
        $this->actingAs($admin)->get(route('student.show', $ali))->assertOk()
            ->assertSee(route('student.edit', $ali).'#one-to-one', false);
        $this->actingAs($admin)->get(route('one_to_one.create', ['student_id' => $ali->id]))->assertOk()
            ->assertSee('value="'.$ali->id.'" selected', false);
    }

    public function test_new_class_form_starts_with_the_fee_setting_and_an_edited_class_keeps_its_own(): void
    {
        $branch = \App\Models\Branch::orderBy('id')->value('id');
        $user = fn (string $name, string $role, array $more = []) => tap(new User(['name' => $name, 'username' => strtolower($name).'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => 'x'] + $more), fn ($u) => $u->forceFill(['branch_id' => $branch])->save());
        $amy = $user('Amy', 'teacher');
        $this->actingAs($user('Boss', 'admin'));
        \App\Models\Setting::set('one_to_one_fee', 260);
        \App\Models\Setting::set('one_to_one_commission', 45);

        $this->get(route('one_to_one.create'))->assertOk()
            ->assertSee('name="monthly_fee" value="260.00"', false)->assertSee('name="commission_percent" value="45.00"', false)
            ->assertSee('Day &amp; time', false)->assertSee('Total fee per month')
            ->assertDontSee('Use default')->assertDontSee('form-text', false);

        $class = \App\Models\OneToOneClass::create(['student_id' => Student::create(['name' => 'Kid', 'is_active' => 1])->id, 'teacher_id' => $amy->id, 'subject' => 'Maths', 'day' => 1,
            'start_time' => '15:00', 'end_time' => '16:30', 'monthly_fee' => 200, 'commission_percent' => 40, 'start_date' => '2026-12-01', 'is_active' => true]);
        $this->get(route('one_to_one.edit', $class))->assertOk()->assertSee('name="monthly_fee" value="200.00"', false)->assertSee('name="commission_percent" value="40.00"', false);
    }
}
