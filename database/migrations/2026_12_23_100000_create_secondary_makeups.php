<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Missed secondary (group) lessons and how they are made up. New table only: the 1-to-1 make_up table is not touched.
 *   student_id empty = the whole class missed it (teacher on leave, lesson cancelled): cover teacher, a new date, or none.
 *   student_id set   = one student missed it (absent / on leave): join another class of the same subject and form, or none.
 *   No make-up: the lesson (monthly fee / 4) comes off the bill of apply_month, for that student or every student of the class.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secondary_makeups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('secondary_class_id')->constrained('secondary_classes')->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->cascadeOnDelete();
            $table->date('missed_date');
            $table->string('reason', 20); // teacher_leave | student_absent | lesson_cancelled
            $table->foreignId('leave_application_id')->nullable()->constrained('leave_applications')->nullOnDelete();
            $table->string('plan', 10)->nullable(); // cover | makeup | join | none
            $table->date('makeup_date')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('join_class_id')->nullable()->constrained('secondary_classes')->nullOnDelete();
            $table->string('status', 10)->default('waiting'); // waiting | scheduled | done | skipped
            $table->string('note')->nullable();
            $table->decimal('deduct_amount', 10, 2)->nullable(); // per student, when no make-up
            $table->string('apply_month', 7)->nullable(); // YYYY-MM bill it comes off
            $table->timestamps();

            $table->index(['secondary_class_id', 'missed_date']);
            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('secondary_makeups');
    }
};
