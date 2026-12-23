<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deductions a bill can not take off their own service (service stopped, or more than that service this month):
 *   credit       - taken off this bill's total
 *   credit_left  - more than the whole bill: goes on to the next bill not paid yet
 *   credit_in    - of that, what came from earlier bills (kept as it was when the bill was paid)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            foreach (['credit', 'credit_left', 'credit_in'] as $column) {
                if (! Schema::hasColumn('accounts', $column)) {
                    $table->decimal($column, 10, 2)->nullable()->after('extra_2');
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            foreach (['credit', 'credit_left', 'credit_in'] as $column) {
                if (Schema::hasColumn('accounts', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
