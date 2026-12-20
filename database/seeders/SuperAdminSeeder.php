<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * The first superadmin login: superadmin / superadmin123456. They change the password themselves after logging in
 * (top right menu, Change password).
 *   php artisan db:seed --class=SuperAdminSeeder
 * There is only one superadmin: nothing happens when there is one already, and an existing user is never changed, so this is safe on live data.
 */
class SuperAdminSeeder extends Seeder
{
    private const USERNAME = 'superadmin';
    private const PASSWORD = 'superadmin123456';

    public function run(): void
    {
        if (User::withoutGlobalScopes()->where('role', 'superadmin')->orWhere('username', self::USERNAME)->exists()) {
            $this->command?->info('SuperAdminSeeder: there is a superadmin already, nothing changed.');

            return;
        }

        $user = new User(['name' => 'Super Admin', 'username' => self::USERNAME, 'password' => Hash::make(self::PASSWORD), 'role' => 'superadmin', 'is_active' => 1]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $this->command?->info('SuperAdminSeeder: superadmin "'.self::USERNAME.'" created. Log in and change the password.');
    }
}
