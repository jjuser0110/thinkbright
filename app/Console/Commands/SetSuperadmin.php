<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Make the superadmin with your own username, or give them a new password when it is forgotten. There is only one: when there is one
 * already, no second one is made.
 * The password is typed here (not shown) and is never in the code or in .env.
 */
class SetSuperadmin extends Command
{
    protected $signature = 'superadmin:set';

    protected $description = 'Create the superadmin login, or set a new password for it';

    public function handle(): int
    {
        $all = User::withoutGlobalScopes()->where('role', 'superadmin')->orderBy('id')->get()->keyBy('username');
        if ($all->isNotEmpty()) {
            $username = (string) ($all->count() === 1 ? $all->keys()->first() : $this->choice('Which superadmin?', $all->keys()->all()));
            $user = $all[$username];
            if (! $this->confirm("The superadmin is \"{$username}\". Set a new password?")) {
                return self::SUCCESS;
            }
        } else {
            $user = null;
            $username = trim((string) $this->ask('Username'));
            if (! preg_match('/^[\pL\pM\pN_-]{1,50}$/u', $username)) {
                $this->error('Use letters, numbers, - and _ only (at most 50).');

                return self::FAILURE;
            }
            if (User::withoutGlobalScopes()->where('username', $username)->exists()) {
                $this->error('Someone else has this username. Choose another one.');

                return self::FAILURE;
            }
        }

        $password = (string) $this->secret('Password (at least 8 characters, not shown while typing)');
        if (mb_strlen($password) < 8) {
            $this->error('The password needs at least 8 characters. Nothing was saved.');

            return self::FAILURE;
        }
        if ($password !== (string) $this->secret('Password again')) {
            $this->error('The two passwords are not the same. Nothing was saved.');

            return self::FAILURE;
        }

        $new = ! $user;
        $user ??= new User(['name' => 'Super Admin', 'username' => $username, 'role' => 'superadmin', 'is_active' => 1]);
        // "Remember me" logins made with an old password end too.
        $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)]);
        if ($new) {
            $user->email_verified_at = now();
        }
        $user->save();
        $this->info($new ? "Superadmin \"{$username}\" created. You can log in now." : "New password saved for \"{$username}\".");

        return self::SUCCESS;
    }
}
