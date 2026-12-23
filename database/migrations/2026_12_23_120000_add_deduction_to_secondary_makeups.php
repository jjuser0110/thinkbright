<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * No make-up on a secondary lesson: how much comes off which bill. Only adds the columns when they are
 * missing (the table may have been made before they were part of create_secondary_makeups).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('secondary_makeups', function (Blueprint $table) {
            if (! Schema::hasColumn('secondary_makeups', 'deduct_amount')) {
                $table->decimal('deduct_amount', 10, 2)->nullable()->after('note'); // per student, when no make-up
            }
            if (! Schema::hasColumn('secondary_makeups', 'apply_month')) {
                $table->string('apply_month', 7)->nullable()->after('deduct_amount'); // YYYY-MM bill it comes off
            }
        });
    }

    public function down(): void
    {
        // Left in place: create_secondary_makeups may own these columns.
    }
};
