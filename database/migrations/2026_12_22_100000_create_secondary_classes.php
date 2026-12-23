<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Secondary classes: group classes for secondary school students (Form 1 - 3 at most 8 a class,
     * Form 4 - 5 at most 6), one weekly lesson of 2 hours. Students join a class (enrolments);
     * the monthly fee goes on the bill in its own "secondary" amount.
     */
    public function up(): void
    {
        Schema::create('secondary_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('level', 10);                     // form1 ... form6
            $table->string('subject', 100);
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('day');              // ISO weekday
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('capacity');
            $table->decimal('monthly_fee', 10, 2)->default(0);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('remarks')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'day']);
        });

        Schema::create('secondary_enrolments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('secondary_class_id')->constrained('secondary_classes')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'secondary_class_id']);
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->double('secondary')->nullable()->after('one_to_one');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn('secondary');
        });
        Schema::dropIfExists('secondary_enrolments');
        Schema::dropIfExists('secondary_classes');
    }
};
