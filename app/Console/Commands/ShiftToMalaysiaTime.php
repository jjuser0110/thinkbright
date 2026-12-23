<?php

namespace App\Console\Commands;

use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Once, after the app moved from UTC to Malaysia time (config/app.php): add 8 hours to the date-and-time
 * values saved before the switch, so old records show the right time. Only DATETIME / TIMESTAMP columns,
 * never date-only ones (attendance dates, leave dates, bill months). Values saved after the switch are left alone.
 *
 *   php artisan time:shift-to-malaysia           what it would change (nothing is written)
 *   php artisan time:shift-to-malaysia --force   change it (once; a second run is refused)
 */
class ShiftToMalaysiaTime extends Command
{
    protected $signature = 'time:shift-to-malaysia {--force : Really change the data (back up the database first)}';

    protected $description = 'Add 8 hours to times saved before the switch to Malaysia time (run once)';

    /** When the app first ran in Malaysia time (Malaysia time). */
    public const SWITCHED_KEY = 'timezone_switched_at';

    public const DONE_KEY = 'timezone_shift_done_at';

    /** Laravel's own tables: not records people see. */
    private const SKIP = ['migrations', 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens', 'password_resets', 'settings'];

    /** Write down, once, when the app first ran in Malaysia time: the shift only touches values saved before it. */
    public static function rememberSwitch(): void
    {
        if (config('app.timezone') !== 'Asia/Kuala_Lumpur' || app()->runningUnitTests()) {
            return;
        }
        try {
            if (Setting::get(self::SWITCHED_KEY) === null) {
                DB::table('settings')->insertOrIgnore(['key' => self::SWITCHED_KEY, 'value' => now()->format('Y-m-d H:i:s')]);
                Cache::forget('settings');
            }
        } catch (\Throwable $e) {
            // No database yet (fresh install): nothing to remember.
        }
    }

    public function handle(): int
    {
        if ($done = Setting::get(self::DONE_KEY)) {
            $this->error("Already done on {$done}. It runs only once.");

            return self::FAILURE;
        }
        $cutoff = Setting::get(self::SWITCHED_KEY);
        if (! $cutoff) {
            $this->error('The app has not run in Malaysia time yet: open any page first, then run this again.');

            return self::FAILURE;
        }

        $columns = $this->columns();
        $this->info("Times saved before {$cutoff} (when the app switched to Malaysia time) get +8 hours.");
        $rows = [];
        $total = 0;
        foreach ($columns as [$table, $column]) {
            $n = DB::table($table)->whereNotNull($column)->where($column, '<', $cutoff)->count();
            if ($n) {
                $rows[] = [$table, $column, $n];
                $total += $n;
            }
        }
        $this->table(['Table', 'Column', 'Rows'], $rows);
        $this->line("Total: {$total} value(s) in ".count($rows).' column(s). Date-only columns are not touched.');

        if (! $this->option('force')) {
            $this->warn('Nothing changed (dry run). Back up the database first, then run again with --force.');
            $this->line('  Backup:  mysqldump -u <user> -p '.DB::connection()->getDatabaseName().' > backup_before_time_shift.sql');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($rows, $cutoff) {
            foreach ($rows as [$table, $column]) {
                DB::table($table)->whereNotNull($column)->where($column, '<', $cutoff)
                    ->update([$column => DB::raw('DATE_ADD(`'.$column.'`, INTERVAL 8 HOUR)')]);
            }
            DB::table('settings')->insert(['key' => self::DONE_KEY, 'value' => now()->format('Y-m-d H:i:s')]);
        });
        Cache::forget('settings');
        $this->info('Done. Old times now show in Malaysia time.');

        return self::SUCCESS;
    }

    /** @return array<int, array{0: string, 1: string}> every DATETIME / TIMESTAMP column of the app's tables */
    private function columns(): array
    {
        return collect(DB::select("SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('datetime', 'timestamp') ORDER BY TABLE_NAME, ORDINAL_POSITION"))
            ->reject(fn ($r) => in_array($r->t, self::SKIP, true))
            ->map(fn ($r) => [$r->t, $r->c])->values()->all();
    }
}
