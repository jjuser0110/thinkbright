<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A student's school results: one row per exam, the subjects with mark and grade inside it. */
    public function up(): void
    {
        Schema::create('student_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->date('month');                          // first day of the exam's month
            $table->string('exam', 100)->nullable();        // e.g. "Mid-year exam"
            $table->json('subjects');                       // [{subject, mark, grade}]
            $table->string('note')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['student_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_results');
    }
};
