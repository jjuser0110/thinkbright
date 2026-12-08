<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('makeup_lessons', function (Blueprint $table) {
            // Cancelled lesson: this amount comes off the bill of apply_month (YYYY-MM).
            $table->decimal('deduct_amount', 8, 2)->nullable()->after('attendance');
            // Month the fee deduction or the replacement lesson belongs to (YYYY-MM).
            $table->string('apply_month', 7)->nullable()->after('deduct_amount')->index();
        });
    }

    public function down(): void
    {
        Schema::table('makeup_lessons', function (Blueprint $table) {
            $table->dropColumn(['deduct_amount', 'apply_month']);
        });
    }
};
