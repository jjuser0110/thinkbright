<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What was bought for lunch that day: [{name, sets, price}], e.g. economy rice 20 x RM5. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lunch_days', function (Blueprint $table) {
            $table->json('items')->nullable()->after('price_per_set');
        });
    }

    public function down(): void
    {
        Schema::table('lunch_days', function (Blueprint $table) {
            $table->dropColumn('items');
        });
    }
};
