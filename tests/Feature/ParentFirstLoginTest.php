<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ParentFirstLoginTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $admin;
    private Student $ali;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::orderBy('id')->first();
        $this->admin = new User(['name' => 'Admin', 'username' => 'admin_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $this->admin->branch_id = $this->branch->id;
        $this->admin->save();
        $this->ali = new Student(['name' => 'Ali', 'is_active' => 1, 'parent_name' => 'Mdm Tan', 'parent_contact' => '+60 12-345 6789']);
        $this->ali->branch_id = $this->branch->id;
        $this->ali->save();
    }

    private function createParentLogin(): User
    {
        $this->actingAs($this->admin)->post(route('parent_account.store', $this->ali), ['which' => '1'])
            ->assertSessionHas('parent_logins', fn ($ls) => ($l = $ls[0]) && $l['username'] === '0123456789' && $l['password'] === '456789');
        auth()->logout();

        return User::where('role', 'parent')->firstOrFail();
    }

    public function test_first_password_is_last_6_digits_and_must_be_changed(): void
    {
        $parent = $this->createParentLogin();
        $this->assertTrue($parent->must_change_password);
        $this->assertTrue(Hash::check('456789', $parent->password));

        $this->post(route('login'), ['username' => '0123456789', 'password' => '456789']);
        $this->assertAuthenticatedAs($parent->fresh());
        $this->assertNotNull($parent->fresh()->last_login_at);

        // Every page sends the parent to change the password first.
        $this->get(route('parent.home'))->assertRedirect(route('user.change_password'));
        $this->get(route('dashboard'))->assertRedirect();
        $this->get(route('user.change_password'))->assertOk();

        // The same password again is refused.
        $this->post(route('user.changePassword'), ['current_password' => '456789', 'password' => '456789', 'password_confirmation' => '456789'])
            ->assertSessionHas('error');
        $this->assertTrue($parent->fresh()->must_change_password);

        $this->post(route('user.changePassword'), ['current_password' => '456789', 'password' => 'tan-new-pw', 'password_confirmation' => 'tan-new-pw'])
            ->assertRedirect(route('parent.home'));
        $fresh = $parent->fresh();
        $this->assertFalse($fresh->must_change_password);
        $this->assertTrue(Hash::check('tan-new-pw', $fresh->password));
        $this->get(route('parent.home'))->assertOk();
    }

    public function test_admin_reset_goes_back_to_last_6_digits_and_forces_a_change(): void
    {
        $parent = $this->createParentLogin();
        $parent->forceFill(['password' => Hash::make('changed-pw'), 'must_change_password' => false])->save();

        $this->actingAs($this->admin)->post(route('parent_account.password', [$this->ali, $parent->id]))
            ->assertSessionHas('parent_logins', fn ($ls) => ($l = $ls[0]) && $l['password'] === '456789');

        $fresh = $parent->fresh();
        $this->assertTrue($fresh->must_change_password);
        $this->assertTrue(Hash::check('456789', $fresh->password));
    }

    public function test_linking_an_existing_parent_does_not_reset_the_password(): void
    {
        $parent = $this->createParentLogin();
        $parent->forceFill(['password' => Hash::make('changed-pw'), 'must_change_password' => false])->save();

        $abu = new Student(['name' => 'Abu', 'is_active' => 1, 'parent_contact' => '0123456789']);
        $abu->branch_id = $this->branch->id;
        $abu->save();
        $this->actingAs($this->admin)->post(route('parent_account.store', $abu), ['which' => '1'])
            ->assertSessionHas('parent_logins', fn ($ls) => ($l = $ls[0]) && $l['password'] === null);

        $fresh = $parent->fresh();
        $this->assertTrue(Hash::check('changed-pw', $fresh->password));
        $this->assertFalse($fresh->must_change_password);
    }

    public function test_staff_are_not_forced_to_change_password(): void
    {
        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk();
    }
}
