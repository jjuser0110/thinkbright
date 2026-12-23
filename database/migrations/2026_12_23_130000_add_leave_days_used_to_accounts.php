<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Days off (leave / absent) a bill took off when it was paid, per month of the days: {"2026-12": 3}.
 * So they are never taken off a second bill (see FeeBreakdown::leaveCredit).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('accounts', 'leave_days_used')) {
            Schema::table('accounts', function (Blueprint $table) {
                $table->json('leave_days_used')->nullable()->after('paid');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('accounts', 'leave_days_used')) {
            Schema::table('accounts', function (Blueprint $table) {
                $table->dropColumn('leave_days_used');
            });
        }
    }
};
