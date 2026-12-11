<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The MC (medical certificate) photo or PDF uploaded with a sick leave application. */
    public function up(): void
    {
        Schema::table('leave_applications', function (Blueprint $table) {
            $table->string('mc_path')->nullable()->after('reason');
        });
    }

    public function down(): void
    {
        Schema::table('leave_applications', function (Blueprint $table) {
            $table->dropColumn('mc_path');
        });
    }
};
