<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where a bill's payment went: a bank account (or none = cash), how it was paid and a reference. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('accounts', 'paid_bank_account_id')) {
                $table->unsignedBigInteger('paid_bank_account_id')->nullable()->after('paid');
                $table->string('paid_method', 20)->nullable()->after('paid_bank_account_id');
                $table->string('paid_ref', 100)->nullable()->after('paid_method');
            }
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['paid_bank_account_id', 'paid_method', 'paid_ref']);
        });
    }
};
