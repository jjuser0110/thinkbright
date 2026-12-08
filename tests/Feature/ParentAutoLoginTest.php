<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ParentAutoLoginTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('admin', 'admin_'.uniqid());
        $this->actingAs($this->admin);
    }

    private function user(string $role, string $username): User
    {
        $u = new User(['name' => ucfirst($role), 'username' => $username, 'role' => $role, 'is_active' => 1, 'password' => 'x']);
        $u->branch_id = Branch::orderBy('id')->value('id');
        $u->save();

        return $u;
    }

    private function form(array $data): array
    {
        return $data + ['is_active' => 1];
    }

    public function test_saving_a_student_makes_father_and_mother_logins_and_shows_them_once(): void
    {
        $response = $this->post(route('student.store'), $this->form(['name' => 'Ali',
            'parent_name' => 'Mr Tan', 'parent_contact' => '012-345 6789', 'parent_name_2' => 'Mdm Lee', 'parent_contact_2' => '0198765432']));

        $ali = Student::where('name', 'Ali')->firstOrFail();
        $response->assertRedirect(route('student.show', $ali))->assertSessionHas('parent_logins', fn ($ls) => count($ls) === 2
            && $ls[0]['username'] === '0123456789' && $ls[0]['password'] === '456789'
            && $ls[1]['username'] === '0198765432' && $ls[1]['password'] === '765432');
        $father = User::where('username', '0123456789')->firstOrFail();
        $this->assertTrue($father->isParent() && $father->must_change_password && Hash::check('456789', $father->password));
        $this->assertSame(['0123456789', '0198765432'], $ali->parents()->orderBy('username')->pluck('username')->all());
        $this->get(route('student.show', $ali))->assertSee('Mr Tan')->assertSee('765432');

        // A brother with the father's phone: linked to the same login, no new password shown.
        $this->post(route('student.store'), $this->form(['name' => 'Abu', 'parent_contact' => '+60123456789']))
            ->assertSessionHas('parent_logins', fn ($ls) => count($ls) === 1 && $ls[0]['password'] === null);
        $this->assertSame(2, User::where('role', 'parent')->count());
        $this->assertSame(['Abu', 'Ali'], $father->children()->pluck('name')->all());

        // Saving again with nothing new goes back to the list as before.
        $this->post(route('student.update', $ali), $this->form(['name' => 'Ali', 'parent_contact' => '012-345 6789', 'parent_contact_2' => '0198765432']))
            ->assertRedirect(route('student.index'))->assertSessionMissing('parent_logins');
    }

    public function test_phone_added_later_and_staff_phone_does_not_block_saving(): void
    {
        $this->post(route('student.store'), $this->form(['name' => 'Siti']))->assertRedirect(route('student.index'));
        $siti = Student::where('name', 'Siti')->firstOrFail();
        $this->assertSame(0, User::where('role', 'parent')->count());

        $this->user('teacher', '0171112222');
        $this->post(route('student.update', $siti), $this->form(['name' => 'Siti', 'parent_contact' => '0171112222', 'parent_contact_2' => '0163334444']))
            ->assertRedirect(route('student.show', $siti))->assertSessionHas('error')
            ->assertSessionHas('parent_logins', fn ($ls) => count($ls) === 1 && $ls[0]['username'] === '0163334444');
        $this->assertSame('0171112222', $siti->fresh()->parent_contact);   // the student was still saved
        $this->assertSame(1, User::where('role', 'parent')->count());
    }
}
