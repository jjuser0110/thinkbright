<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Each month's usual allowance, EPF / SOCSO / EIS and tax (RM), copied into a new payslip. */
    public const FIELDS = ['allowances', 'epf', 'socso', 'eis', 'income_tax', 'employer_epf', 'employer_socso', 'employer_eis'];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $after = 'basic_salary';
            foreach (self::FIELDS as $field) {
                $table->decimal($field, 8, 2)->nullable()->after($after);
                $after = $field;
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(self::FIELDS);
        });
    }
};
