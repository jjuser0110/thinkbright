<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A 1-to-1 lesson that was missed (teacher on leave, or student absent) and how it is
     * made up: another day, or the same slot with a cover teacher.
     */
    public function up(): void
    {
        Schema::create('makeup_lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('one_to_one_class_id')->constrained('one_to_one_classes')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->date('missed_date');
            $table->string('reason', 20); // teacher_leave | student_absent
            $table->foreignId('leave_application_id')->nullable()->constrained('leave_applications')->nullOnDelete();
            $table->string('plan', 10)->nullable(); // makeup | cover | none
            $table->date('makeup_date')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 10)->default('waiting'); // waiting | scheduled | done | skipped
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['one_to_one_class_id', 'missed_date']);
            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('makeup_lessons');
    }
};
