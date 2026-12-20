<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Who has tea break on a day, and extra portions. Empty = not recorded that day (older days). */
    public function up(): void
    {
        Schema::table('lunch_days', function (Blueprint $table) {
            $table->json('tea_break')->nullable()->after('is_auto');                 // {students: [ids], teachers: [ids]}
            $table->unsignedSmallInteger('tea_break_extra')->default(0)->after('tea_break');
        });
    }

    public function down(): void
    {
        Schema::table('lunch_days', function (Blueprint $table) {
            $table->dropColumn(['tea_break', 'tea_break_extra']);
        });
    }
};
