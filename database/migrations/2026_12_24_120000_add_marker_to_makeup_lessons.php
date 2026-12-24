<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who marked the attendance of a 1-to-1 make-up / cover lesson (as on every other lesson). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('makeup_lessons', 'marked_by')) {
            Schema::table('makeup_lessons', function (Blueprint $table) {
                $table->unsignedBigInteger('marked_by')->nullable()->after('attendance');
            });
        }
    }

    public function down(): void
    {
        Schema::table('makeup_lessons', function (Blueprint $table) {
            $table->dropColumn('marked_by');
        });
    }
};
