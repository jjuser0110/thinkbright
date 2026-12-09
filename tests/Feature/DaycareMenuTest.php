<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Lunch and Transport are tabs of Daycare > Enrolments; Transport has two tabs; enrolment tiles open the lists. */
class DaycareMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_lunch_and_transport_under_daycare(): void
    {
        $admin = new User(['name' => 'Boss', 'username' => 'boss_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = Branch::orderBy('id')->value('id');
        $admin->save();
        $this->actingAs($admin);

        $this->get(route('dashboard'))->assertSee(route('enrolment.index'))->assertDontSee('Daily List');
        // Enrolments has three tabs: Students, Lunch today, Transport today (also shown on those pages).
        foreach (['enrolment.index', 'lunch.index', 'transport.daily'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('Lunch list')->assertSee('Transport list')->assertSee('bg-white shadow-sm', false);
        }
        $this->get(route('transport.daily'))->assertOk()->assertSee(route('transport.index'));
        $this->get(route('transport.index'))->assertOk()->assertSee(route('transport.daily'));

    }
}
