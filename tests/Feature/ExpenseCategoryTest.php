<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseCategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_expense_is_saved_with_a_category_and_defaults_to_other(): void
    {
        $admin = new User(['name' => 'Admin', 'username' => 'admin_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);

        $this->post(route('payment.store'), ['month_year' => '2026-12', 'title' => 'Driver Dec', 'amount' => 400, 'category' => 'transport'])->assertRedirect();
        $this->post(route('payment.store'), ['month_year' => '2026-12', 'title' => 'Pens', 'amount' => 10, 'category' => 'nonsense'])->assertRedirect();

        $driver = Payment::where('title', 'Driver Dec')->firstOrFail();
        $this->assertSame('transport', $driver->category);
        $this->assertSame('Transport', $driver->categoryLabel());
        $this->assertSame('other', Payment::where('title', 'Pens')->value('category'));

        // Editing without a category keeps the current one.
        $this->post(route('payment.update', $driver), ['month_year' => '2026-12', 'title' => 'Driver December', 'amount' => 450])->assertRedirect();
        $this->assertSame('transport', $driver->fresh()->category);
        $this->assertSame('450', (string) $driver->fresh()->amount);
    }
}
