<?php

namespace Tests\Feature;

use App\Console\Commands\ShiftToMalaysiaTime;
use App\Models\Branch;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** time:shift-to-malaysia: +8 hours on times saved before the switch, once; date-only columns untouched. */
class ShiftToMalaysiaTimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_then_force_shifts_old_times_once_and_leaves_dates_alone(): void
    {
        $this->assertSame('Asia/Kuala_Lumpur', config('app.timezone'));
        $branch = Branch::orderBy('id')->value('id');
        Setting::set(ShiftToMalaysiaTime::SWITCHED_KEY, '2026-12-23 10:00:00');
        // Saved before the switch (UTC) and after it (already Malaysia time).
        $old = DB::table('students')->insertGetId(['name' => 'Old', 'branch_id' => $branch, 'is_active' => 1, 'created_at' => '2026-12-22 02:00:00', 'updated_at' => '2026-12-22 02:00:00']);
        $new = DB::table('students')->insertGetId(['name' => 'New', 'branch_id' => $branch, 'is_active' => 1, 'created_at' => '2026-12-23 10:30:00', 'updated_at' => '2026-12-23 10:30:00']);
        DB::table('daycare_attendances')->insert(['student_id' => $old, 'branch_id' => $branch, 'date' => '2026-12-22', 'status' => 'present', 'created_at' => '2026-12-22 01:00:00', 'updated_at' => '2026-12-22 01:00:00']);

        // Dry run: lists, changes nothing.
        $this->artisan('time:shift-to-malaysia')->expectsOutputToContain('dry run')->assertSuccessful();
        $this->assertSame('2026-12-22 02:00:00', DB::table('students')->where('id', $old)->value('created_at'));

        $this->artisan('time:shift-to-malaysia', ['--force' => true])->assertSuccessful();
        $this->assertSame('2026-12-22 10:00:00', DB::table('students')->where('id', $old)->value('created_at'));
        $this->assertSame('2026-12-23 10:30:00', DB::table('students')->where('id', $new)->value('created_at'));
        $att = DB::table('daycare_attendances')->first();
        $this->assertSame(['2026-12-22', '2026-12-22 09:00:00'], [substr((string) $att->date, 0, 10), $att->created_at]);

        // A second run is refused.
        $this->artisan('time:shift-to-malaysia', ['--force' => true])->assertFailed();
        $this->assertSame('2026-12-22 10:00:00', DB::table('students')->where('id', $old)->value('created_at'));
    }

    public function test_it_waits_until_the_app_has_run_in_malaysia_time(): void
    {
        $this->artisan('time:shift-to-malaysia', ['--force' => true])->assertFailed();
    }
}
