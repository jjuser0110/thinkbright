<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The last working day of a teacher who leaves: that month's basic salary is paid by days. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'last_day')) {
            Schema::table('users', function (Blueprint $table) {
                $table->date('last_day')->nullable()->after('join_date');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('last_day');
        });
    }
};
