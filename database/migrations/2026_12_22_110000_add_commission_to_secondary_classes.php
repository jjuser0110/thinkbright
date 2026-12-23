<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Teacher commission on secondary classes: % of the lesson price, for every student who attended. */
    public function up(): void
    {
        Schema::table('secondary_classes', function (Blueprint $table) {
            $table->decimal('commission_percent', 5, 2)->default(0)->after('monthly_fee');
        });
    }

    public function down(): void
    {
        Schema::table('secondary_classes', function (Blueprint $table) {
            $table->dropColumn('commission_percent');
        });
    }
};
