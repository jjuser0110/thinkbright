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

    public function test_first_password_is_last_6_digits_and_change_is_up_to_the_parent(): void
    {
        $parent = $this->createParentLogin();
        $this->assertTrue(Hash::check('456789', $parent->password));
        $parent->forceFill(['must_change_password' => true])->save();   // left over from before: no effect any more

        $this->post(route('login'), ['username' => '0123456789', 'password' => '456789']);
        $this->assertAuthenticatedAs($parent->fresh());
        $this->assertNotNull($parent->fresh()->last_login_at);
        $this->get(route('parent.home'))->assertOk()->assertSee(route('user.change_password'));

        // Whenever they like: the current password is asked, and the same one again is refused.
        $this->get(route('user.change_password'))->assertOk();
        $this->post(route('user.changePassword'), ['current_password' => 'wrong', 'password' => 'tan-new-pw', 'password_confirmation' => 'tan-new-pw'])->assertSessionHas('error');
        $this->post(route('user.changePassword'), ['current_password' => '456789', 'password' => '456789', 'password_confirmation' => '456789'])->assertSessionHas('error');
        $this->assertTrue(Hash::check('456789', $parent->fresh()->password));
        $this->post(route('user.changePassword'), ['current_password' => '456789', 'password' => 'tan-new-pw', 'password_confirmation' => 'tan-new-pw'])->assertSessionHas('success');
        $this->assertTrue(Hash::check('tan-new-pw', $parent->fresh()->password));
    }

    public function test_admin_reset_goes_back_to_last_6_digits(): void
    {
        $parent = $this->createParentLogin();
        $parent->forceFill(['password' => Hash::make('changed-pw')])->save();

        $this->actingAs($this->admin)->post(route('parent_account.password', [$this->ali, $parent->id]))
            ->assertSessionHas('parent_logins', fn ($ls) => ($l = $ls[0]) && $l['password'] === '456789');

        $fresh = $parent->fresh();
        $this->assertTrue(Hash::check('456789', $fresh->password));
    }

    public function test_linking_an_existing_parent_does_not_reset_the_password(): void
    {
        $parent = $this->createParentLogin();
        $parent->forceFill(['password' => Hash::make('changed-pw')])->save();

        $abu = new Student(['name' => 'Abu', 'is_active' => 1, 'parent_contact' => '0123456789']);
        $abu->branch_id = $this->branch->id;
        $abu->save();
        $this->actingAs($this->admin)->post(route('parent_account.store', $abu), ['which' => '1'])
            ->assertSessionHas('parent_logins', fn ($ls) => ($l = $ls[0]) && $l['password'] === null);

        $fresh = $parent->fresh();
        $this->assertTrue(Hash::check('changed-pw', $fresh->password));
    }

    public function test_every_role_is_never_forced_and_has_a_change_password_link(): void
    {
        foreach (['superadmin', 'admin', 'teacher'] as $role) {
            $u = new User(['name' => 'Someone', 'username' => $role.'_x', 'role' => $role, 'is_active' => 1, 'password' => 'x']);
            $u->branch_id = $role === 'superadmin' ? null : $this->branch->id;
            $u->forceFill(['must_change_password' => true])->save();
            $this->actingAs($u)->get(route('profile.edit'))->assertOk()->assertSee(route('user.change_password'));
            $this->get(route('user.change_password'))->assertOk();
        }
    }
}
