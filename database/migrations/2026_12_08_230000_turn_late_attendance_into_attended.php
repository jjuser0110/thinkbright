<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** "Late" is no longer a 1-to-1 attendance choice: old Late marks become Attended (both already counted the same). */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('class_attendances')->where('status', 'late')->update(['status' => 'present']);
    }

    public function down(): void
    {
        // Cannot tell which marks were Late before.
    }
};
