<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A class (1-to-1 or secondary) given another teacher, fee or commission %: the old value, and the date the
 * new one starts. Lessons before that date keep the old one (commission, leave, attendance lists).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('class_term_changes')) {
            Schema::create('class_term_changes', function (Blueprint $table) {
                $table->id();
                $table->string('classable_type');
                $table->unsignedBigInteger('classable_id');
                $table->string('field', 30); // teacher_id, monthly_fee or commission_percent
                $table->string('old_value')->nullable();
                $table->date('effective_date'); // first day of the new value
                $table->timestamps();
                $table->index(['classable_type', 'classable_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('class_term_changes');
    }
};
