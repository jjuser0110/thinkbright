<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Driver;
use App\Models\Payment;
use App\Models\School;
use App\Models\Student;
use App\Models\TransportAdjustment;
use App\Models\TransportAssignment;
use App\Models\User;
use App\Support\TransportList;
use Carbon\Carbon;
use Database\Seeders\TransportDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransportDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_seeder_fills_transport_and_is_safe_to_run_again(): void
    {
        Carbon::setTestNow('2027-03-10 07:00');   // Wednesday
        $branch = Branch::orderBy('id')->value('id');
        $teacher = new User(['name' => 'Amy', 'username' => 'amy_'.uniqid(), 'role' => 'teacher', 'is_active' => 1, 'password' => 'x']);
        $teacher->branch_id = $branch;
        $teacher->save();
        $school = School::create(['name' => 'SK Taman', 'transport_fee' => 80]);
        foreach (range(1, 12) as $n) {
            $s = new Student(['name' => 'Kid '.$n, 'is_active' => 1, 'transport' => 1, 'school_id' => $school->id]);
            $s->branch_id = $branch;
            $s->save();
        }

        $this->seed(TransportDemoSeeder::class);
        $counts = [Driver::allBranches()->count(), TransportAssignment::allBranches()->count(), TransportAdjustment::count(), Payment::allBranches()->count()];
        $this->assertSame(4, $counts[0]);
        $this->assertGreaterThanOrEqual(12, $counts[1]);
        $this->assertGreaterThan(0, $counts[2]);
        $this->assertNotNull($school->fresh()->address);
        $this->assertSame('12:30', substr($school->fresh()->pm_pickup_time, 0, 5));
        // One pickup a day per student.
        $this->assertSame(TransportList::forDate(today())->count(), TransportList::forDate(today())->pluck('student')->unique()->count());
        $this->assertTrue(TransportAssignment::allBranches()->whereNotNull('teacher_id')->exists());
        $this->assertTrue(TransportAssignment::allBranches()->whereNotNull('week_start')->exists());

        $this->seed(TransportDemoSeeder::class);
        $this->assertSame($counts, [Driver::allBranches()->count(), TransportAssignment::allBranches()->count(), TransportAdjustment::count(), Payment::allBranches()->count()]);

        $admin = new User(['name' => 'Admin', 'username' => 'admin_'.uniqid(), 'role' => 'admin', 'is_active' => 1, 'password' => 'x']);
        $admin->branch_id = $branch;
        $admin->save();
        $this->actingAs($admin);
        $this->assertGreaterThan(0, TransportList::forDate(today())->count());
        $this->get(route('transport.daily'))->assertOk()->assertSee('Lim Ah Kow');
        $this->get(route('transport.index'))->assertOk()->assertSee('Ahmad bin Ismail');
    }
}
