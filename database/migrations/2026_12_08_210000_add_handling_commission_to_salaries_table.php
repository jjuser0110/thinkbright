<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payslips show teaching and handling commission separately. Existing payslips keep their
 * whole commission as teaching commission (handling 0), so their totals do not change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salaries', function (Blueprint $table) {
            $table->double('handling_commission')->nullable()->default(0)->after('commission');
        });
    }

    public function down(): void
    {
        Schema::table('salaries', function (Blueprint $table) {
            $table->dropColumn('handling_commission');
        });
    }
};
