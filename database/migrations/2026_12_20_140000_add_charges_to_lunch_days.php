<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Price typed for a student who eats (or has tea break) that day without paying for it monthly, and the bill it goes on. */
    public function up(): void
    {
        Schema::table('lunch_days', function (Blueprint $table) {
            $table->json('charges')->nullable()->after('tea_break_extra');   // {lunch: {student id: {price, month: "2026-12"}}, tea_break: {...}}
        });
    }

    public function down(): void
    {
        Schema::table('lunch_days', function (Blueprint $table) {
            $table->dropColumn('charges');
        });
    }
};
