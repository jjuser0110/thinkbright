<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** The first superadmin has a default login like admin, .env values win, and an existing user is never changed. */
class SuperAdminSeederTest extends TestCase
{
    use RefreshDatabase;

    private function boss(): ?User
    {
        return User::withoutGlobalScopes()->where('username', 'boss')->first();
    }

    public function test_default_login_like_admin(): void
    {
        config(['app.superadmin.username' => null, 'app.superadmin.password' => null]);
        $this->seed(SuperAdminSeeder::class);

        $user = User::withoutGlobalScopes()->where('username', 'superadmin')->first();
        $this->assertNotNull($user);
        $this->assertSame('superadmin', $user->role);
        $this->assertTrue(Hash::check('superadmin123456', $user->password));
        $this->assertTrue($user->must_change_password);
    }

    public function test_creates_the_superadmin_once_and_never_changes_it(): void
    {
        config(['app.superadmin.username' => 'boss', 'app.superadmin.password' => 'Secret-12345', 'app.superadmin.name' => 'Boss']);
        $this->seed(SuperAdminSeeder::class);

        $boss = $this->boss();
        $this->assertSame('superadmin', $boss->role);
        $this->assertTrue(Hash::check('Secret-12345', $boss->password));
        $this->assertTrue($boss->must_change_password);

        // Run again with another password: the existing user is left alone.
        config(['app.superadmin.password' => 'Other-12345']);
        $this->seed(SuperAdminSeeder::class);
        $this->assertTrue(Hash::check('Secret-12345', $this->boss()->password));
        $this->assertSame(1, User::withoutGlobalScopes()->where('username', 'boss')->count());
    }

    public function test_short_password_is_refused(): void
    {
        config(['app.superadmin.username' => 'boss', 'app.superadmin.password' => 'short']);
        $this->seed(SuperAdminSeeder::class);
        $this->assertNull($this->boss());
    }
}
