<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A class (1-to-1 or secondary) moved to another weekday: the old day and time, and the date the new one
 * starts. Lessons before that date keep the old day (bills, attendance, make-ups).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('class_schedule_changes')) {
            Schema::create('class_schedule_changes', function (Blueprint $table) {
                $table->id();
                $table->string('schedulable_type');
                $table->unsignedBigInteger('schedulable_id');
                $table->unsignedTinyInteger('old_day');
                $table->time('old_start_time')->nullable();
                $table->time('old_end_time')->nullable();
                $table->date('effective_date'); // first day of the new weekday
                $table->timestamps();
                $table->index(['schedulable_type', 'schedulable_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('class_schedule_changes');
    }
};
