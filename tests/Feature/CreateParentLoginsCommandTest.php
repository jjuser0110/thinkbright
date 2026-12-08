<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CreateParentLoginsCommandTest extends TestCase
{
    use RefreshDatabase;

    private Branch $main;
    private Branch $second;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->main = Branch::orderBy('id')->first();
        $this->second = Branch::create(['name' => 'Second', 'is_active' => true]);
        $this->student('Ali', $this->main, ['parent_name' => 'Mr Tan', 'parent_contact' => '012-345 6789', 'parent_name_2' => 'Mdm Lee', 'parent_contact_2' => '0198765432']);
        $this->student('Abu', $this->main, ['parent_contact' => '+60123456789']);           // Ali's brother
        $this->student('Siti', $this->main, ['parent_contact' => '0171112222']);            // staff phone
        $this->student('Mei', $this->main, ['parent_contact' => '123']);                   // not a phone
        $this->student('Old', $this->main, ['parent_contact' => '0165556666'], false);     // not active
        $this->student('Kim', $this->second, ['parent_contact' => '0137778888']);
        $teacher = new User(['name' => 'Teacher', 'username' => '0171112222', 'role' => 'teacher', 'is_active' => 1, 'password' => 'x']);
        $teacher->branch_id = $this->main->id;
        $teacher->save();
    }

    private function student(string $name, Branch $branch, array $attrs, bool $active = true): void
    {
        $s = new Student(['name' => $name, 'is_active' => $active] + $attrs);
        $s->branch_id = $branch->id;
        $s->saveQuietly();
    }

    public function test_dry_run_changes_nothing(): void
    {
        $this->artisan('parents:create-logins', ['--dry-run' => true])
            ->expectsOutputToContain('Would create 3 new parent login(s)')
            ->expectsOutputToContain('Dry run: nothing was saved.')
            ->assertSuccessful();
        $this->assertSame(0, User::allBranches()->where('role', 'parent')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_creates_links_skips_and_is_safe_to_run_again(): void
    {
        $this->artisan('parents:create-logins')
            ->expectsOutputToContain('Created 3 new parent login(s)')
            ->expectsOutputToContain('Skipped 2 phone number(s)')
            ->assertSuccessful();

        $father = User::allBranches()->where('username', '0123456789')->firstOrFail();
        $this->assertTrue($father->must_change_password && Hash::check('456789', $father->password));
        $this->assertSame(['Abu', 'Ali'], $father->children()->pluck('name')->all());
        $this->assertSame('Mr Tan', $father->name);   // named from the brother's record
        $this->assertTrue(User::allBranches()->where('username', '0198765432')->exists());
        $this->assertTrue(User::allBranches()->where('username', '0137778888')->exists());
        $this->assertFalse(User::allBranches()->where('username', '0165556666')->exists());   // inactive student skipped

        $files = Storage::disk('local')->files('private');
        $this->assertCount(1, $files);
        $csv = Storage::disk('local')->get($files[0]);
        $this->assertStringContainsString('0123456789,456789', $csv);
        $this->assertStringNotContainsString('0171112222', $csv);

        // Second run: nothing new, passwords untouched.
        $father->forceFill(['password' => Hash::make('changed'), 'must_change_password' => false])->save();
        $this->artisan('parents:create-logins')->doesntExpectOutputToContain('Created')->assertSuccessful();
        $this->assertSame(3, User::allBranches()->where('role', 'parent')->count());
        $this->assertTrue(Hash::check('changed', $father->fresh()->password));
        $this->assertCount(1, Storage::disk('local')->files('private'));
    }

    public function test_one_branch_only(): void
    {
        $this->artisan('parents:create-logins', ['--branch' => 'Second'])->expectsOutputToContain('Created 1 new parent login(s)')->assertSuccessful();
        $this->assertSame(['0137778888'], User::allBranches()->where('role', 'parent')->pluck('username')->all());
        $this->artisan('parents:create-logins', ['--branch' => 'Nowhere'])->assertFailed();
    }
}
