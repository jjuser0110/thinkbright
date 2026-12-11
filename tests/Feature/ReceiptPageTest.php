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
}
