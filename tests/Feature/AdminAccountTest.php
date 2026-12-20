<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Salary;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Admins and teachers are separate: only the superadmin makes admins, who are logins only and may look after several branches. */
class AdminAccountTest extends TestCase
{
    use RefreshDatabase;

    private Branch $a;
    private Branch $b;
    private Branch $c;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Branch::orderBy('id')->first();
        $this->b = Branch::create(['name' => 'Branch Bee', 'is_active' => true]);
        $this->c = Branch::create(['name' => 'Branch Cee', 'is_active' => true]);
    }

    private function user(string $role, ?Branch $branch, string $name = 'Somebody'): User
    {
        $u = new User(['name' => $name, 'username' => $role.'_'.uniqid(), 'role' => $role, 'is_active' => 1, 'password' => Hash::make('x')]);
        $u->branch_id = $branch?->id;
        $u->save();

        return $u;
    }

    private function student(string $name, Branch $branch): Student
    {
        $s = new Student(['name' => $name, 'is_active' => 1, 'daycare' => 1]);
        $s->branch_id = $branch->id;
        $s->save();

        return $s;
    }

    private function form(array $with = []): array
    {
        return $with + ['name' => 'Two Branches', 'username' => 'two_b', 'password' => 'start-pass-1', 'is_active' => 1, 'branches' => [$this->a->id, $this->b->id]];
    }

    public function test_only_the_superadmin_manages_admins(): void
    {
        $target = $this->user('admin', $this->a, 'Target Admin');
        foreach (['admin', 'teacher', 'parent'] as $role) {
            $this->actingAs($this->user($role, $this->a));
            foreach ([$this->get(route('admin_account.index')), $this->get(route('admin_account.create')), $this->get(route('admin_account.edit', $target->id)),
                $this->post(route('admin_account.store'), $this->form()), $this->post(route('admin_account.update', $target->id), $this->form())] as $r) {
                $this->assertContains($r->status(), [302, 403]);
                $r->assertDontSee('Target Admin');
            }
        }
        $this->assertNull(User::allBranches()->where('username', 'two_b')->first());
        $this->assertSame('Target Admin', $target->fresh()->name);
    }

    public function test_superadmin_adds_and_changes_an_admin_with_several_branches(): void
    {
        $this->actingAs($this->user('superadmin', null));
        $this->get(route('admin_account.create'))->assertOk()->assertSee('Branch Bee')->assertDontSee('Basic salary')->assertDontSee('name="role"', false);
        $this->post(route('admin_account.store'), $this->form(['password' => 'short']))->assertSessionHasErrors('password');
        $this->post(route('admin_account.store'), $this->form(['branches' => []]))->assertSessionHasErrors('branches');
        $this->post(route('admin_account.store'), $this->form(['role' => 'superadmin', 'basic_salary' => 5000]))->assertSessionHasNoErrors()->assertRedirect(route('admin_account.index'));

        $admin = User::allBranches()->where('username', 'two_b')->sole();
        $this->assertSame('admin', $admin->role);
        $this->assertNull($admin->basic_salary);
        $this->assertTrue(Hash::check('start-pass-1', $admin->password));
        $this->assertFalse((bool) $admin->must_change_password);
        $this->assertSame([$this->a->id, $this->b->id], $admin->branchIds());
        $this->get(route('admin_account.index'))->assertOk()->assertSee('Two Branches')->assertSee('Branch Bee');

        // Username, password and branches can be changed; an empty password keeps the old one.
        $this->post(route('admin_account.update', $admin->id), $this->form(['username' => 'new_name', 'password' => '', 'branches' => [$this->c->id]]))->assertSessionHasNoErrors();
        $admin = User::allBranches()->find($admin->id);
        $this->assertSame(['new_name', [$this->c->id], $this->c->id], [$admin->username, $admin->branchIds(), (int) $admin->branch_id]);
        $this->assertTrue(Hash::check('start-pass-1', $admin->password));
        $this->assertStringNotContainsString('start-pass', json_encode(DB::table('activity_logs')->get()));

        // Teachers and superadmins cannot be opened on this page.
        foreach ([$this->user('teacher', $this->a), $this->user('superadmin', null)] as $other) {
            $this->get(route('admin_account.edit', $other->id))->assertNotFound();
            $this->post(route('admin_account.update', $other->id), $this->form())->assertNotFound();
        }
    }

    public function test_admin_switches_between_own_branches_only(): void
    {
        $this->actingAs($this->user('superadmin', null))->post(route('admin_account.store'), $this->form());
        [$ali, $bala, $cat] = [$this->student('Ali Aaa', $this->a), $this->student('Bala Bbb', $this->b), $this->student('Cat Ccc', $this->c)];
        $this->flushSession();
        $this->actingAs(User::allBranches()->where('username', 'two_b')->sole());

        $this->get(route('student.index'))->assertOk()->assertSee('Ali Aaa')->assertDontSee('Bala Bbb')->assertDontSee('Cat Ccc')
            ->assertSee('Branch Bee')->assertDontSee('Branch Cee')->assertDontSee('All branches');
        $this->get(route('student.edit', $bala))->assertNotFound();

        $this->post(route('branch.switch'), ['branch_id' => $this->b->id])->assertRedirect();
        $this->get(route('student.index'))->assertSee('Bala Bbb')->assertDontSee('Ali Aaa')->assertDontSee('Cat Ccc');
        $this->get(route('student.edit', $ali))->assertNotFound();
        foreach (['dashboard', 'profile.edit', 'user.index', 'salary.index', 'lunch.index', 'payment.index'] as $page) {
            $this->get(route($page))->assertOk()->assertDontSee('Branch Cee');
        }
        $this->post(route('student.store'), ['name' => 'New Kid', 'is_active' => 1, 'branch_id' => $this->c->id]);
        $this->assertSame($this->b->id, (int) Student::allBranches()->where('name', 'New Kid')->value('branch_id'));

        // Not theirs, or "all": refused; and a branch id planted in the session is ignored.
        $this->post(route('branch.switch'), ['branch_id' => $this->c->id])->assertForbidden();
        $this->post(route('branch.switch'), [])->assertForbidden();
        $this->withSession(['branch_id' => $this->c->id])->get(route('student.index'))->assertOk()->assertSee('Ali Aaa')->assertDontSee('Cat Ccc');
        $this->get(route('student.edit', $cat))->assertNotFound();
    }

    public function test_a_branch_taken_away_is_closed_at_once(): void
    {
        $boss = $this->user('superadmin', null);
        $this->actingAs($boss)->post(route('admin_account.store'), $this->form());
        $admin = fn () => User::allBranches()->where('username', 'two_b')->sole();
        $this->student('Bala Bbb', $this->b);
        $this->actingAs($admin())->post(route('branch.switch'), ['branch_id' => $this->b->id]);
        $admin()->setBranches([$this->a->id]);
        $this->actingAs($admin())->get(route('student.index'))->assertOk()->assertDontSee('Bala Bbb');
        $this->actingAs($this->user('teacher', $this->a))->post(route('branch.switch'), ['branch_id' => $this->a->id])->assertForbidden();
    }

    public function test_staff_page_has_teachers_only_and_never_changes_a_role(): void
    {
        $teacher = $this->user('teacher', $this->a, 'Tina Teacher');
        $other = $this->user('admin', $this->a, 'Other Admin');
        foreach ([$this->user('admin', $this->a, 'Me Admin'), $this->user('superadmin', null, 'Big Boss')] as $by) {
            $this->actingAs($by);
            $this->get(route('user.index'))->assertOk()->assertSee('Tina Teacher')->assertDontSee('Other Admin');
            $this->get(route('user.edit', $teacher))->assertOk()->assertDontSee('name="role"', false);
            $this->post(route('user.update', $teacher), ['name' => 'Tina Teacher', 'is_active' => 1, 'role' => 'admin'])->assertSessionHasNoErrors();
            $this->assertSame('teacher', $teacher->fresh()->role);
            $this->assertTrue(Hash::check('x', $teacher->fresh()->password) || $by->isSuperadmin());   // left empty: kept
            $this->post(route('user.update', $teacher), ['name' => 'Tina Teacher', 'is_active' => 1, 'password' => 'short'])->assertSessionHasErrors('password');
            $this->post(route('user.update', $teacher), ['name' => 'Tina Teacher', 'is_active' => 1, 'password' => 'set-by-'.$by->id.'-ok'])->assertSessionHasNoErrors();
            $this->assertTrue(Hash::check('set-by-'.$by->id.'-ok', $teacher->fresh()->password));
            foreach (['user.show', 'user.edit', 'user.handling'] as $page) {
                $this->get(route($page, $other))->assertNotFound();
            }
            $this->post(route('user.update', $other), ['name' => 'Hacked', 'is_active' => 0])->assertNotFound();
            $this->post(route('user.store'), ['name' => 'Sneaky', 'username' => 'sneaky_'.$by->id, 'password' => 'start-pass-1', 'is_active' => 1, 'role' => 'superadmin'])->assertSessionHasNoErrors();
            $this->assertSame('teacher', User::allBranches()->where('username', 'sneaky_'.$by->id)->sole()->role);
        }
        $this->assertSame('Other Admin', $other->fresh()->name);
        $this->post(route('user.store'), ['name' => 'No Password', 'username' => 'nopass', 'is_active' => 1])->assertSessionHasErrors('password');

        // Own profile: a posted role does nothing either.
        $this->actingAs($teacher)->post(route('profile.update'), ['name' => 'Tina', 'role' => 'admin']);
        $this->assertSame('teacher', $teacher->fresh()->role);
    }

    public function test_old_admin_salaries_stay_for_the_superadmin_only(): void
    {
        $admin = $this->user('admin', $this->a, 'Old Paid Admin');
        $this->user('teacher', $this->a, 'Tina Teacher');
        $pay = Salary::make(['user_id' => $admin->id, 'year_month' => '2026-10', 'month' => '10', 'year' => '2026', 'payment_date' => '2026-10-31', 'basic' => 3000])->fillTotals();
        $pay->branch_id = $this->a->id;
        $pay->save();
        $this->travelTo('2026-12-20');

        $this->actingAs($this->user('superadmin', null))->get(route('salary.run', ['month' => '2026-10']))->assertOk()->assertSee('Old Paid Admin');
        $this->get(route('salary.run', ['month' => '2026-11']))->assertOk()->assertSee('Tina Teacher')->assertDontSee('Old Paid Admin');
        $this->post(route('salary.store'), ['user_id' => $admin->id, 'year_month' => '2026-11'])->assertForbidden();
        $this->actingAs($this->user('admin', $this->a))->get(route('salary.edit', $pay))->assertNotFound();
        $this->get(route('salary.run', ['month' => '2026-10']))->assertOk()->assertDontSee('Old Paid Admin');
    }

    public function test_password_field_opens_with_a_button_when_editing(): void
    {
        $teacher = $this->user('teacher', $this->a);
        $admin = $this->user('admin', $this->a);
        $this->actingAs($this->user('superadmin', null));
        foreach ([route('user.create'), route('admin_account.create')] as $url) {
            $this->get($url)->assertOk()->assertSee('name="password"', false)->assertDontSee('id="password-open"', false);
        }
        foreach ([route('user.edit', $teacher), route('admin_account.edit', $admin->id)] as $url) {
            $html = $this->get($url)->assertOk()->assertSee('id="password-open"', false)->assertDontSee('Leave empty to keep')->getContent();
            $this->assertMatchesRegularExpression('~<input type="password"[^>]* hidden disabled~', $html);   // closed: not sent
        }
        // Saved without it: kept. Refused: the field is open again with the message.
        $this->post(route('user.update', $teacher), ['name' => 'Same', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('x', $teacher->fresh()->password));
        $html = $this->from(route('user.edit', $teacher))->followingRedirects()->post(route('user.update', $teacher), ['name' => 'Same', 'is_active' => 1, 'password' => 'short'])->getContent();
        $this->assertDoesNotMatchRegularExpression('~<input type="password"[^>]* hidden disabled~', $html);
    }

    /** The database update itself: today's admins keep their branch; before it has run, an admin has just that one. */
    public function test_migration_fills_in_todays_admins_and_the_app_works_before_it(): void
    {
        $admin = $this->user('admin', $this->b);
        $migration = require database_path('migrations/2026_12_20_100000_create_admin_branch_table.php');
        $migration->down();
        try {
            $this->student('Bala Bbb', $this->b);
            $this->actingAs($admin)->get(route('student.index'))->assertOk()->assertSee('Bala Bbb');
            $this->actingAs($this->user('superadmin', null))->get(route('admin_account.index'))->assertOk()->assertSee('Branch Bee');
            $this->post(route('admin_account.store'), $this->form())->assertSessionHasErrors('branches');
        } finally {
            $migration->up();
        }
        $this->assertSame([$this->b->id], DB::table('admin_branch')->where('user_id', $admin->id)->pluck('branch_id')->all());
        DB::table('admin_branch')->delete();   // creating a table ends the test's transaction, so tidy up by hand
        \Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated = false;
    }
}
