<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A lunch day filled in by itself (usual people and foods) until someone saves it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lunch_days', function (Blueprint $table) {
            $table->boolean('is_auto')->default(false)->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('lunch_days', function (Blueprint $table) {
            $table->dropColumn('is_auto');
        });
    }
};
