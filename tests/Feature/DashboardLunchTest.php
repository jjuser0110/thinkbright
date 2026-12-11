<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dashboard shows who eats lunch today; cards share one pattern. */
class DashboardLunchTest extends TestCase
{
    use RefreshDatabase;

    public function test_lunch_today_card(): void
    {
        Carbon::setTestNow('2026-12-08 08:00');   // Tuesday, before anything is saved
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);
        $ali = Student::create(['name' => 'Ali Lunch', 'is_active' => 1, 'daycare' => 1, 'bath_lunch' => 1]);
        $abu = Student::create(['name' => 'Abu Meal', 'is_active' => 1, 'daycare' => 1]);

        // Not saved: the usual list (Bath & Lunch students).
        $this->get(route('dashboard'))->assertOk()->assertSeeInOrder(['Today', 'Lunch today', 'Leave &amp; make-up'], false)
            ->assertSee('Ali Lunch')->assertDontSee('Abu Meal');

        // Saved with Abu too: he is shown with "per meal".
        $this->post(route('lunch.store'), ['date' => '2026-12-08', 'student_ids' => [$ali->id, $abu->id], 'extra_sets' => 0, 'price_per_set' => 5]);
        $this->get(route('dashboard'))->assertOk()->assertSee('Abu Meal')->assertSee('per meal')->assertSee('2 set(s)');
    }
}
