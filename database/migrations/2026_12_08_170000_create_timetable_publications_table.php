<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A published week of the 1-to-1 timetable (per branch). Teachers and parents see the
        // latest published copy; until then the week is a draft only admins see.
        Schema::create('timetable_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->date('week_start');
            $table->unsignedInteger('version')->default(1);
            $table->json('sessions');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['branch_id', 'week_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_publications');
    }
};
