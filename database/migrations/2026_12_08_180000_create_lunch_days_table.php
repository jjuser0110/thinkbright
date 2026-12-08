<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One day's takeaway lunch: who eats (students pay via Bath & Lunch, teachers free)
        // and the cost, which is also saved as a "lunch" expense.
        Schema::create('lunch_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->date('date');
            $table->json('student_ids');
            $table->json('teacher_ids');
            $table->unsignedSmallInteger('extra_sets')->default(0);
            $table->decimal('price_per_set', 8, 2);
            $table->decimal('total', 10, 2);
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['branch_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lunch_days');
    }
};
