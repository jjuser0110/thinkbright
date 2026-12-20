<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** php artisan superadmin:set makes the superadmin or gives a new password. */
class SetSuperadminTest extends TestCase
{
    use RefreshDatabase;

    private const ASK = 'Password (at least 8 characters, not shown while typing)';

    private function boss(): ?User
    {
        return User::withoutGlobalScopes()->where('username', 'big_boss')->first();
    }

    public function test_creates_a_superadmin_and_sets_a_new_password(): void
    {
        $this->artisan('superadmin:set')->expectsQuestion('Username', 'big_boss')->expectsQuestion(self::ASK, '1234567')->assertFailed();
        $this->artisan('superadmin:set')->expectsQuestion('Username', 'big_boss')->expectsQuestion(self::ASK, 'long-password-1')->expectsQuestion('Password again', 'other-password')->assertFailed();
        $this->assertNull($this->boss());

        $this->artisan('superadmin:set')->expectsQuestion('Username', 'big_boss')->expectsQuestion(self::ASK, 'long-password-1')->expectsQuestion('Password again', 'long-password-1')->assertSuccessful();
        $this->assertSame('superadmin', $this->boss()->role);
        $this->actingAs($this->boss())->get(route('dashboard'))->assertOk();

        $this->artisan('superadmin:set')->expectsConfirmation('The superadmin is "big_boss". Set a new password?', 'yes')   // no username asked: never a second one
            ->expectsQuestion(self::ASK, 'long-password-2')->expectsQuestion('Password again', 'long-password-2')->assertSuccessful();
        $this->assertTrue(Hash::check('long-password-2', $this->boss()->password));
        $this->seed(\Database\Seeders\SuperAdminSeeder::class);
        $this->assertSame(1, User::withoutGlobalScopes()->where('role', 'superadmin')->count());
    }

    public function test_someone_elses_username_is_refused(): void
    {
        User::forceCreate(['name' => 'T', 'username' => 'big_boss', 'role' => 'teacher', 'is_active' => 1, 'password' => 'x']);
        $this->artisan('superadmin:set')->expectsQuestion('Username', 'big_boss')->assertFailed();
        $this->assertSame('teacher', $this->boss()->role);
    }

    public function test_a_live_site_gets_the_superadmin_but_no_default_admin(): void
    {
        $before = User::withoutGlobalScopes()->pluck('id');
        $this->app['env'] = 'production';
        app(DatabaseSeeder::class)->setContainer($this->app)->run();
        $this->app['env'] = 'testing';
        $this->assertSame(['superadmin'], User::withoutGlobalScopes()->whereNotIn('id', $before)->pluck('username')->all());
    }
}
