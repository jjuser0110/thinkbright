<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Tests\TestCase;

/** Deleting, paying and recalculating are never done by opening a link: only by a form of our own page (POST with the CSRF token). */
class NoDeleteByLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_link_changes_data(): void
    {
        $risky = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn (Route $r) => in_array('GET', $r->methods(), true) && preg_match('~(^|/)(destroy|delete|remove|sync|recalculate|unlink)(/|_|$)|/update/\{table~', $r->uri()))
            ->map(fn (Route $r) => $r->uri())->values()->all();
        $this->assertSame([], $risky);
    }

    public function test_a_form_from_another_site_is_refused(): void
    {
        $boss = User::forceCreate(['name' => 'Boss', 'username' => 'boss', 'role' => 'superadmin', 'is_active' => 1, 'password' => 'x']);
        $school = School::create(['name' => 'SK Satu']);
        $this->actingAs($boss);

        $this->get('/school/destroy/'.$school->id)->assertStatus(405);   // a link
        $this->app['env'] = 'production';   // the token is checked outside tests only
        $this->post(route('school.destroy', $school))->assertStatus(419);   // no token: a form on another site
        $this->app['env'] = 'testing';
        $this->assertFalse($school->fresh()->trashed());

        $this->post(route('school.destroy', $school))->assertRedirect();
        $this->assertTrue($school->fresh()->trashed());
    }
}
