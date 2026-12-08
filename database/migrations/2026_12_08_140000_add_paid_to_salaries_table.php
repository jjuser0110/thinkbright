<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salaries', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('payment_date');
            $table->unsignedBigInteger('bank_account_id')->nullable()->after('paid_at');
        });

        // Salaries recorded before this were already paid: keep them visible as paid payslips.
        DB::table('salaries')->whereNull('paid_at')->update(['paid_at' => DB::raw('COALESCE(payment_date, created_at)')]);
    }

    public function down(): void
    {
        Schema::table('salaries', function (Blueprint $table) {
            $table->dropColumn(['paid_at', 'bank_account_id']);
        });
    }
};
