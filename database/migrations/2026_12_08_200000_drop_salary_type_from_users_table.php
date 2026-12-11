<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * No salary types: every teacher gets their basic salary (0 = commission only) plus
 * commission for the 1-to-1 lessons they completed that month.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'salary_type')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('salary_type');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('salary_type', 20)->default('basic')->after('basic_salary');
        });
    }
};
