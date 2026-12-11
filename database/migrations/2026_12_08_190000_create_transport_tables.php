<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // School address and its usual pickup times (preset), used by transport assignments.
        Schema::table('schools', function (Blueprint $table) {
            $table->text('address')->nullable()->after('name');
            $table->time('am_pickup_time')->nullable()->after('transport_fee');
            $table->time('pm_pickup_time')->nullable()->after('am_pickup_time');
        });

        // Drivers have no login: only admins see them.
        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('name');
            $table->string('phone', 50)->nullable();
            $table->string('vehicle', 100)->nullable();
            $table->string('note')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Who picks a student up from school (a driver or a teacher), morning or afternoon,
        // on which days, every week or one week only.
        Schema::create('transport_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->unsignedBigInteger('school_id')->nullable();
            $table->string('period', 2);   // am / pm
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->time('pickup_time')->nullable();   // empty = the school's preset time
            $table->json('days');                      // ISO weekdays 1..7
            $table->date('week_start')->nullable();    // only this week (Monday); empty = every week
            $table->string('note')->nullable();
            $table->timestamps();
        });

        // One-day change: another time, another driver / teacher, or no pickup.
        Schema::create('transport_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transport_assignment_id')->constrained('transport_assignments')->cascadeOnDelete();
            $table->date('date');
            $table->time('pickup_time')->nullable();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('cancelled')->default(false);
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['transport_assignment_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_adjustments');
        Schema::dropIfExists('transport_assignments');
        Schema::dropIfExists('drivers');
        Schema::table('schools', function (Blueprint $table) {
            $table->dropColumn(['address', 'am_pickup_time', 'pm_pickup_time']);
        });
    }
};
