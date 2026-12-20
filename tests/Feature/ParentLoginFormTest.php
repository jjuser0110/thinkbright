<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Parent username and password on the student form: phone number / last 6 digits, or typed by the admin. */
class ParentLoginFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->person('admin', 'adm'));
    }

    private function person(string $role, string $username): User
    {
        $user = new User(['name' => $username, 'username' => $username, 'role' => $role, 'is_active' => 1, 'password' => Hash::make('secret-pw')]);
        $user->branch_id = Branch::orderBy('id')->value('id');
        $user->save();

        return $user;
    }

    private function add(array $data)
    {
        return $this->post(route('student.store'), $data + ['name' => 'Ali', 'is_active' => 1, 'parent_contact' => '012-345 6789']);
    }

    private function login(string $username, string $password): bool
    {
        auth()->logout();
        $this->post(route('login'), compact('username', 'password'));
        $ok = auth()->check() && auth()->user()->username === $username;
        auth()->logout();
        $this->actingAs(User::where('username', 'adm')->first());

        return $ok;
    }

    public function test_left_as_filled_in_it_is_the_phone_and_last_six_digits(): void
    {
        $this->add(['parent_username' => '0123456789', 'parent_password' => '456789'])->assertSessionHasNoErrors();
        $this->assertTrue($this->login('0123456789', '456789'));

        // Nothing sent at all: the same.
        $this->add(['name' => 'Siti', 'parent_contact' => '0171112222'])->assertSessionHasNoErrors();
        $this->assertTrue($this->login('0171112222', '112222'));
    }

    public function test_own_username_and_password_then_changed_and_siblings_still_share_it(): void
    {
        $this->add(['parent_username' => 'mdmtan', 'parent_password' => 'hello88'])
            ->assertSessionHas('parent_logins', fn ($l) => $l[0]['username'] === 'mdmtan' && $l[0]['password'] === 'hello88');
        $this->assertTrue($this->login('mdmtan', 'hello88'));
        $ali = Student::where('name', 'Ali')->firstOrFail();

        // A brother with the same phone gets the same login; what the form filled in does not change it.
        $this->add(['name' => 'Abu', 'parent_contact' => '+60123456789', 'parent_username' => '0123456789', 'parent_password' => '456789'])
            ->assertSessionHasNoErrors()->assertSessionHas('parent_logins', fn ($l) => $l[0]['username'] === 'mdmtan' && $l[0]['password'] === null);
        $this->assertSame(1, User::where('role', 'parent')->count());
        $this->assertTrue($this->login('mdmtan', 'hello88'));
        $this->get(route('student.show', $ali))->assertOk()->assertSee('mdmtan')->assertDontSee('Create login for');

        // Edit: shows the username, never the password. Saved without touching it, nothing changes.
        $this->get(route('student.edit', $ali))->assertOk()->assertSee('data-saved="mdmtan"', false)->assertSee('Change Password')->assertDontSee('hello88');
        $edit = ['name' => 'Ali', 'is_active' => 1, 'parent_contact' => '012-345 6789'];
        $this->post(route('student.update', $ali), $edit + ['parent_username' => 'mdmtan'])->assertSessionHasNoErrors()->assertSessionMissing('parent_logins');
        $this->assertTrue($this->login('mdmtan', 'hello88'));
        $this->post(route('student.update', $ali), $edit + ['parent_username' => 'tan.home', 'parent_password' => 'x'])->assertSessionHasErrors(['parent_username', 'parent_password']);
        $this->post(route('student.update', $ali), $edit + ['parent_username' => 'tan_home', 'parent_password' => 'newpass1'])->assertSessionHasNoErrors();
        $this->assertTrue($this->login('tan_home', 'newpass1'));
        $this->assertFalse($this->login('mdmtan', 'hello88'));

        // The key button goes back to the last 6 digits of the phone, not of the username.
        $this->post(route('parent_account.password', [$ali, User::where('role', 'parent')->value('id')]));
        $this->assertTrue($this->login('tan_home', '456789'));
    }

    public function test_a_username_somebody_has_is_refused_and_nothing_is_saved(): void
    {
        $this->person('teacher', 'amy');
        $this->add(['parent_username' => 'amy'])->assertSessionHasErrors('parent_username');
        $this->add(['parent_username' => 'tan', 'parent_contact_2' => '0198765432', 'parent_username_2' => 'tan'])->assertSessionHasErrors('parent_username_2');
        $this->assertSame(0, Student::count());

        // A parent whose username is somebody else's phone number is not mixed up with them.
        $this->add(['parent_username' => '0171112222'])->assertSessionHasNoErrors();
        $this->add(['name' => 'Siti', 'parent_contact' => '0171112222'])->assertSessionHas('error');
        $this->assertSame(['Ali'], User::where('role', 'parent')->firstOrFail()->children()->pluck('name')->all());
    }

    public function test_empty_attendance_has_an_icon_like_the_other_cards(): void
    {
        $this->add([]);
        $html = $this->get(route('student.show', Student::firstOrFail()))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~tb-empty[^>]*>\s*<i class="fa-solid [^"]+"[^>]*></i>\s*<div>No attendance marked yet\.~', $html);
    }
}
