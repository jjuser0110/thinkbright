<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** The first superadmin has a fixed login (also on a live site), and an existing user is never changed. */
class SuperAdminSeederTest extends TestCase
{
    use RefreshDatabase;

    private function bosses()
    {
        return User::withoutGlobalScopes()->where('role', 'superadmin')->get();
    }

    public function test_makes_the_superadmin_once_who_then_chooses_a_password(): void
    {
        $this->app['env'] = 'production';
        app(SuperAdminSeeder::class)->run();
        $this->app['env'] = 'testing';
        $boss = $this->bosses()->sole();
        $this->assertSame('superadmin', $boss->username);
        $this->assertTrue(Hash::check('superadmin123456', $boss->password));
        $this->assertFalse((bool) $boss->must_change_password);

        $this->actingAs($boss);
        $change = fn (string $new) => $this->post(route('user.changePassword'), ['current_password' => 'superadmin123456', 'password' => $new, 'password_confirmation' => $new]);
        $change('1234567')->assertSessionHasErrors('password');
        $change('12345678')->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->seed(SuperAdminSeeder::class);
        $this->assertTrue(Hash::check('12345678', $this->bosses()->sole()->password));
    }

    public function test_somebody_elses_username_is_left_alone(): void
    {
        User::forceCreate(['name' => 'T', 'username' => 'superadmin', 'role' => 'teacher', 'is_active' => 1, 'password' => 'x']);
        $this->seed(SuperAdminSeeder::class);
        $this->assertCount(0, $this->bosses());
    }
}
