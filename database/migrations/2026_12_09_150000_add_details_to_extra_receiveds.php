<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Other income (e.g. room rent): who paid, when, what kind, and which months it covers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extra_receiveds', function (Blueprint $table) {
            $table->date('received_date')->nullable()->after('year');
            $table->string('payer')->nullable()->after('received_date');
            $table->string('category', 60)->nullable()->after('payer');
            $table->string('covers_from', 7)->nullable()->after('category');   // YYYY-MM
            $table->string('covers_to', 7)->nullable()->after('covers_from');
        });
    }

    public function down(): void
    {
        Schema::table('extra_receiveds', function (Blueprint $table) {
            $table->dropColumn(['received_date', 'payer', 'category', 'covers_from', 'covers_to']);
        });
    }
};
