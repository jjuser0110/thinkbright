<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The weekdays a Bath & Lunch student usually eats (1 = Monday ... 5 = Friday). Empty (null) = every weekday, as before. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->json('lunch_days')->nullable()->after('bath_lunch_fee');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('lunch_days');
        });
    }
};
