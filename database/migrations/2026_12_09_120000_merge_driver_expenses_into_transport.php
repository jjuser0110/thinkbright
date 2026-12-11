<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** "Driver" and "Transport" expenses are one category: Transport. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('payments')->where('category', 'driver')->update(['category' => 'transport']);
    }

    public function down(): void
    {
        // Cannot tell which were driver rows; nothing to undo.
    }
};
