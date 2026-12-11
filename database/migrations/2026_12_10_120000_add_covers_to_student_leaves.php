<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a parent's leave is for: 1-to-1 classes, daycare (with lunch and transport), or both (null = both, as before). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_leaves', function (Blueprint $table) {
            $table->string('covers', 20)->nullable()->after('reason');
        });
    }

    public function down(): void
    {
        Schema::table('student_leaves', function (Blueprint $table) {
            $table->dropColumn('covers');
        });
    }
};
