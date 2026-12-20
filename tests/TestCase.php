<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /** Do something as a superadmin (pages an admin cannot open), then go on as the same person as before. */
    protected function asSuperadmin(callable $do): void
    {
        $before = auth()->user();
        $this->actingAs(\App\Models\User::forceCreate(['name' => 'Owner', 'username' => 'owner_'.uniqid(), 'role' => 'superadmin', 'is_active' => 1, 'password' => 'x']));
        $do();
        if ($before) {
            $this->actingAs($before);
        }
    }
}
