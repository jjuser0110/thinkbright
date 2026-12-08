<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public const FIELDS = ['salary_type', 'handling_teacher_id', 'join_date', 'probation_months', 'company_al_per_month', 'al_carry_forward_limit', 'al_carry_forward_expiry_month'];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // basic = basic + commission, commission_only, fixed = fixed salary + commission.
            $table->string('salary_type', 20)->default('basic')->after('basic_salary');
            // The handling teacher earns an extra % of this teacher's 1-to-1 commission.
            $table->unsignedBigInteger('handling_teacher_id')->nullable()->after('salary_type');
            $table->date('join_date')->nullable()->after('handling_teacher_id');
            $table->unsignedTinyInteger('probation_months')->nullable()->after('join_date');
            // Company annual leave (on top of no_of_annual_leave, the statutory days) earned each month after probation.
            $table->decimal('company_al_per_month', 4, 1)->nullable()->after('probation_months');
            $table->decimal('al_carry_forward_limit', 4, 1)->nullable()->after('company_al_per_month');
            // Carried-forward AL can be used until the end of this month of the new year (empty = all year).
            $table->unsignedTinyInteger('al_carry_forward_expiry_month')->nullable()->after('al_carry_forward_limit');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(self::FIELDS);
        });
    }
};
