<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('category', 20)->default('other')->after('year')->index();
            // The record that created this expense automatically (a salary, a day's lunch, ...).
            $table->nullableMorphs('source');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropMorphs('source');
            $table->dropColumn('category');
        });
    }
};
