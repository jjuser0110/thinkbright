<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Whether the student came to the make-up / cover lesson (marked by its teacher). */
    public function up(): void
    {
        Schema::table('makeup_lessons', function (Blueprint $table) {
            $table->string('attendance', 10)->nullable()->after('status'); // present | absent
        });
    }

    public function down(): void
    {
        Schema::table('makeup_lessons', function (Blueprint $table) {
            $table->dropColumn('attendance');
        });
    }
};
