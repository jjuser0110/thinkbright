<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Driver;
use App\Models\Payment;
use App\Models\School;
use App\Models\Student;
use App\Models\TransportAdjustment;
use App\Models\TransportAssignment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sample transport data on top of the demo data: drivers, school addresses and pickup times,
 * weekly assignments for students with transport, and a few one-day changes this week.
 *     php artisan db:seed --class=TransportDemoSeeder
 * Safe to run again: it only adds what is missing. Refuses to run in production.
 */
class TransportDemoSeeder extends Seeder
{
    private const DRIVERS = [
        ['Ahmad bin Ismail', '012-345 6781', 'Van VAB 2231'],
        ['Lim Ah Kow', '016-278 4410', 'Van WXY 8812'],
        ['Rajesh a/l Muthu', '019-552 3907', 'MPV BMN 4520'],
        ['Tan Mei Ling', '017-830 1265', 'Van QAA 6178'],
    ];

    private const AREAS = ['Jalan Kepong', 'Jalan Puchong', 'Jalan Cheras', 'Taman Desa', 'Bandar Utama', 'Taman Connaught', 'Jalan Ipoh', 'Seksyen 9'];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('TransportDemoSeeder will not run in production.');
            return;
        }

        mt_srand(2027);
        DB::transaction(function () {
            $this->schools();
            $made = 0;
            foreach (Branch::orderBy('id')->get() as $branch) {
                $made += $this->branch($branch);
            }
            $this->command?->info("Transport demo data ready ({$made} new assignments).");
        });
    }

    /** Address and preset pickup times for schools that have none yet. */
    private function schools(): void
    {
        foreach (School::orderBy('id')->get() as $i => $school) {
            $school->fill([
                'address' => $school->address ?: (10 + $i * 7).', '.self::AREAS[$i % count(self::AREAS)].', Kuala Lumpur',
                'am_pickup_time' => $school->am_pickup_time ?: ['07:00', '07:10', '07:15'][$i % 3],
                'pm_pickup_time' => $school->pm_pickup_time ?: ['12:30', '12:45', '13:00', '13:15'][$i % 4],
            ])->save();
        }
    }

    private function branch(Branch $branch): int
    {
        $drivers = collect(self::DRIVERS)->map(function ($d) use ($branch) {
            $driver = Driver::ofBranch($branch->id)->where('name', $d[0])->first() ?? new Driver(['name' => $d[0]]);
            if (! $driver->exists) {
                $driver->fill(['phone' => $d[1], 'vehicle' => $d[2], 'is_active' => true]);
                $driver->branch_id = $branch->id;
                $driver->save();
            }

            return $driver;
        });
        $teachers = User::ofBranch($branch->id)->teachers()->where('is_active', 1)->orderBy('id')->take(2)->get();

        $students = Student::ofBranch($branch->id)->where('is_active', 1)->where('transport', 1)->whereNotNull('school_id')
            ->orderBy('id')->get();
        $made = 0;
        foreach ($students as $i => $student) {
            if (TransportAssignment::ofBranch($branch->id)->where('student_id', $student->id)->exists()) {
                continue;
            }
            $pmDriver = $drivers[$i % 2];
            // Every third student is dropped at school by a different driver (or a teacher) in the morning.
            $amPerson = $i % 3 === 0
                ? ($teachers->isNotEmpty() && $i % 6 === 0 ? ['teacher_id' => $teachers[$i % $teachers->count()]->id] : ['driver_id' => $drivers[2 + $i % 2]->id])
                : ['driver_id' => $pmDriver->id];
            $days = match ($i % 4) {
                0, 1 => [1, 2, 3, 4, 5],
                2 => [1, 3, 5],
                default => [2, 4],
            };

            $this->assign($student, 'pm', ['driver_id' => $pmDriver->id], $days, $i % 5 === 4 ? '14:00' : null);
            $this->assign($student, 'am', $amPerson, $days, $i % 7 === 3 ? '06:45' : null);
            $made += 2;

            // One week only: an extra Friday pickup this week for a few students.
            if ($i % 8 === 3 && ! in_array(5, $days, true)) {
                $this->assign($student, 'pm', ['driver_id' => $drivers[3]->id], [5], null, today()->startOfWeek()->toDateString(), 'Extra class this week');
            }
        }

        $this->adjustments($branch, $drivers, $teachers);
        $this->expenses($branch, $drivers);

        return $made;
    }

    private function assign(Student $student, string $period, array $person, array $days, ?string $time, ?string $weekStart = null, ?string $note = null): void
    {
        TransportAssignment::create([
            'student_id' => $student->id, 'school_id' => $student->school_id, 'period' => $period,
            'driver_id' => $person['driver_id'] ?? null, 'teacher_id' => $person['teacher_id'] ?? null,
            'pickup_time' => $time, 'days' => $days, 'week_start' => $weekStart, 'note' => $note,
        ]);
    }

    /** One-day changes this week: a later pickup, a driver swap and a cancelled pickup. */
    private function adjustments(Branch $branch, $drivers, $teachers): void
    {
        $week = today()->startOfWeek();
        $changes = [
            [$week->copy(), ['pickup_time' => '15:00', 'note' => 'School sports day']],
            [today(), ['driver_id' => $drivers[1]->id, 'note' => 'Driver on leave']],
            [today(), ['cancelled' => true, 'note' => 'Parent picks up']],
            [$week->copy()->addDays(3), $teachers->isNotEmpty() ? ['teacher_id' => $teachers[0]->id, 'note' => 'Van at workshop'] : ['pickup_time' => '13:30']],
        ];
        $assignments = TransportAssignment::ofBranch($branch->id)->where('period', 'pm')->whereNull('week_start')->orderBy('id')->get();

        foreach ($changes as $n => [$date, $change]) {
            $assignment = $assignments->filter(fn ($a) => $a->appliesOn($date))->values()->get($n);
            if (! $assignment || TransportAdjustment::where('transport_assignment_id', $assignment->id)->whereDate('date', $date)->exists()) {
                continue;
            }
            TransportAdjustment::create(['transport_assignment_id' => $assignment->id, 'date' => $date->toDateString()] + $change);
        }
    }

    /** This month's driver pay, so the transport report has numbers. */
    private function expenses(Branch $branch, $drivers): void
    {
        $month = today();
        foreach ($drivers as $driver) {
            $title = 'Driver '.$driver->name;
            if (Payment::ofBranch($branch->id)->where('title', $title)->where('month', $month->format('m'))->where('year', $month->format('Y'))->exists()) {
                continue;
            }
            $payment = new Payment(['month' => $month->format('m'), 'year' => $month->format('Y'), 'title' => $title,
                'description' => 'Monthly transport', 'amount' => [1500, 1400, 1200, 1300][$drivers->search($driver)], 'category' => 'driver']);
            $payment->branch_id = $branch->id;
            $payment->save();
        }
    }
}
