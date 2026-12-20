<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Annual and sick leave days a year can be halves (14.5), like the leave applications. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('no_of_annual_leave', 5, 1)->nullable()->change();
            $table->decimal('no_of_sick_leave', 5, 1)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->integer('no_of_annual_leave')->nullable()->change();
            $table->integer('no_of_sick_leave')->nullable()->change();
        });
    }
};
