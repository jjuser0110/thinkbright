<?php

namespace Database\Seeders;

use App\Models\Bank;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Easy test logins, one per role:
 *   superadmin / superadmin123456
 *   teacher    / teacher123456
 * Existing users with these usernames are never changed. Not for production.
 */
class TestLoginSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('TestLoginSeeder will not run in production.');
            return;
        }

        $bankId = Bank::where('name', 'Maybank')->value('id');

        $logins = [
            'superadmin' => [
                'name' => 'Super Admin', 'role' => 'superadmin', 'password' => 'superadmin123456',
                'ic' => '800101-14-5011', 'contact' => '012-300 1001', 'shortname' => 'Boss',
                'basic_salary' => 6000, 'bank_account' => '514263100001',
            ],
            'teacher' => [
                'name' => 'Test Teacher', 'role' => 'teacher', 'password' => 'teacher123456',
                'ic' => '950505-10-5122', 'contact' => '016-300 2002', 'shortname' => 'Ms Test',
                'basic_salary' => 2600, 'bank_account' => '514263100002',
            ],
        ];

        foreach ($logins as $username => $data) {
            $user = User::firstOrCreate(['username' => $username], [
                'name' => $data['name'],
                'email' => "{$username}@thinkbright.test",
                'password' => Hash::make($data['password']),
                'role' => $data['role'],
                'ic' => $data['ic'],
                'contact' => $data['contact'],
                'is_active' => 1,
                'shortname' => $data['shortname'],
                'bank_id' => $bankId,
                'bank_account' => $data['bank_account'],
                'no_of_annual_leave' => 14,
                'no_of_sick_leave' => 14,
                'basic_salary' => $data['basic_salary'],
            ]);

            if ($user->wasRecentlyCreated) {
                $user->forceFill(['email_verified_at' => now(), 'remember_token' => Str::random(10)])->save();
            }
        }
    }
}
