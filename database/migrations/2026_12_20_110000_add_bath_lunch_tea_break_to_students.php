<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bath, Lunch and Tea break on their own, next to Bath & Lunch. Everyone starts with them off, so nobody's bill changes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            foreach (['bath', 'lunch', 'tea_break'] as $service) {
                $table->boolean($service)->default(false);
                $table->decimal($service.'_fee', 10, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn(['bath', 'bath_fee', 'lunch', 'lunch_fee', 'tea_break', 'tea_break_fee']));
    }
};
