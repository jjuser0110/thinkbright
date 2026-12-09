<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** No weekly limit of 1-to-1 classes per teacher: a time clash warning is shown instead. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'max_one_to_one')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('max_one_to_one');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('max_one_to_one')->nullable()->after('basic_salary');
        });
    }
};
