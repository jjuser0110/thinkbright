<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * The first superadmin login, like AdminUserSeeder: superadmin / superadmin123456 by default.
 * SUPERADMIN_USERNAME, SUPERADMIN_PASSWORD and SUPERADMIN_NAME in .env win over the defaults.
 *   php artisan db:seed --class=SuperAdminSeeder
 * An existing user with that username is never changed, so this is safe on live data.
 * The new user must change the password at first login.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $username = trim((string) config('app.superadmin.username')) ?: 'superadmin';
        $password = (string) config('app.superadmin.password') ?: 'superadmin123456';
        if (strlen($password) < 8) {
            $this->command?->error('SuperAdminSeeder: SUPERADMIN_PASSWORD must be at least 8 characters.');

            return;
        }
        if (User::withoutGlobalScopes()->where('username', $username)->exists()) {
            $this->command?->info("SuperAdminSeeder: user \"{$username}\" already exists, left unchanged.");

            return;
        }

        $user = new User([
            'name' => config('app.superadmin.name') ?: 'Super Admin',
            'username' => $username,
            'password' => Hash::make($password),
            'role' => 'superadmin',
            'is_active' => 1,
        ]);
        $user->forceFill(['email_verified_at' => now(), 'must_change_password' => true])->save();
        $this->command?->info("SuperAdminSeeder: superadmin \"{$username}\" created. Log in and set a new password.");
    }
}
