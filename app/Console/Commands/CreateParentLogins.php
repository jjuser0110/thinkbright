<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\Student;
use App\Support\ParentLogin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * One-off: parent logins for students saved before logins were made automatically.
 * Same rules as saving a student (see ParentLogin). Safe to run again: existing logins
 * are only linked, never given a new password.
 */
class CreateParentLogins extends Command
{
    protected $signature = 'parents:create-logins
        {--dry-run : Show what would happen, change nothing}
        {--branch= : Only this branch (id or name)}
        {--inactive : Also students who are not active}';

    protected $description = 'Create parent logins for existing students and save the new passwords to a CSV file';

    public function handle(): int
    {
        $students = Student::allBranches()->with('branch')->orderBy('branch_id')->orderBy('name');
        if (! $this->option('inactive')) {
            $students->where('is_active', 1);
        }
        if ($branch = $this->option('branch')) {
            $id = Branch::where('id', $branch)->orWhere('name', $branch)->value('id');
            if (! $id) {
                $this->error("No branch \"{$branch}\".");
                return self::FAILURE;
            }
            $students->where('branch_id', $id);
        }

        $dry = (bool) $this->option('dry-run');
        $new = $linked = $problems = [];
        DB::beginTransaction();
        try {
            foreach ($students->get() as $student) {
                [$logins, $warnings] = ParentLogin::forNewPhones($student);
                foreach ($logins as $login) {
                    $row = [$student->branch?->name, $student->name, $login['name'], $login['username']];
                    if ($login['password'] !== null) {
                        $new[] = [...$row, $login['password']];
                    } else {
                        $linked[] = $row;
                    }
                }
                foreach ($warnings as $warning) {
                    $problems[] = [$student->branch?->name, $student->name, $warning];
                }
            }
            $dry ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        if ($new) {
            $this->info(($dry ? 'Would create ' : 'Created ').count($new).' new parent login(s):');
            $this->table(['Branch', 'Student', 'Parent', 'Username', 'First password'], $new);
        }
        if ($linked) {
            $this->info(($dry ? 'Would link ' : 'Linked ').count($linked).' student(s) to an existing parent login:');
            $this->table(['Branch', 'Student', 'Parent', 'Username'], $linked);
        }
        if ($problems) {
            $this->warn('Skipped '.count($problems).' phone number(s):');
            $this->table(['Branch', 'Student', 'Problem'], $problems);
        }
        if (! $new && ! $linked && ! $problems) {
            $this->info('Nothing to do: every parent phone already has a login.');
        }

        if ($dry) {
            $this->comment('Dry run: nothing was saved.');
        } elseif ($new) {
            $path = 'private/parent-logins-'.now()->format('Y-m-d-His').'.csv';
            $csv = fopen('php://temp', 'r+');
            fputcsv($csv, ['Branch', 'Student', 'Parent', 'Username', 'First password']);
            foreach ($new as $row) {
                fputcsv($csv, $row);
            }
            rewind($csv);
            Storage::disk('local')->put($path, stream_get_contents($csv));
            $this->info('New usernames and passwords saved to '.Storage::disk('local')->path($path));
            $this->comment('Delete this file after sending the passwords to the parents.');
        }

        return self::SUCCESS;
    }
}
