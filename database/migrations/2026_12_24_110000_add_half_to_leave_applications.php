<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which half of the day a half-day leave is: am or pm (empty = the whole day, as for every leave until now). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('leave_applications', 'half')) {
            Schema::table('leave_applications', function (Blueprint $table) {
                $table->string('half', 2)->nullable()->after('days');
            });
        }
    }

    public function down(): void
    {
        Schema::table('leave_applications', function (Blueprint $table) {
            $table->dropColumn('half');
        });
    }
};
