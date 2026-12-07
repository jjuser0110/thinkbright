<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Food;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FoodTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_records_food_with_item_and_amount(): void
    {
        $admin = new User(['name' => 'Admin', 'username' => 'admin_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();

        $this->actingAs($admin)->post(route('food.store'), ['date_of_food' => '2026-11-20', 'item' => 'Chicken 3kg', 'total' => '36.40'])
            ->assertRedirect(route('food.index'));

        $food = Food::firstOrFail();
        $this->assertSame('Chicken 3kg', $food->item);
        $this->assertEquals(36.40, $food->total);
        $this->assertSame(['11', '2026'], [$food->month, $food->year]);
        $this->assertNull($food->food_type_id);

        $this->actingAs($admin)->post(route('food.update', $food), ['date_of_food' => '2026-12-01', 'item' => 'Chicken 4kg', 'total' => '48'])->assertRedirect();
        $this->assertSame('12', $food->fresh()->month);

        $this->actingAs($admin)->get(route('food.index'))->assertOk()->assertSee('Chicken 4kg')->assertSee('48.00');
        $this->actingAs($admin)->post(route('food.store'), ['date_of_food' => '2026-12-01', 'item' => ''])->assertSessionHasErrors(['item', 'total']);
    }
}
