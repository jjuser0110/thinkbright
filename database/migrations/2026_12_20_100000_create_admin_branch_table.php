<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The branches an admin looks after (one or more). Today's admins start with the branch they have now. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_branch', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->unique(['user_id', 'branch_id']);
        });

        DB::table('admin_branch')->insertUsing(['user_id', 'branch_id'],
            DB::table('users')->where('role', 'admin')->whereNotNull('branch_id')->select('id', 'branch_id'));
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_branch');
    }
};
