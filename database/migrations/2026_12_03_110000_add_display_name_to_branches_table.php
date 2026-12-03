<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each branch can trade under its own name. display_name and address (several lines)
     * are printed on receipts and payslips and shown in the app header.
     */
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('display_name')->nullable()->after('name');
            $table->text('address')->nullable()->change();
        });

        // The first branch keeps the header the receipts used before.
        DB::table('branches')->where('id', DB::table('branches')->min('id'))->whereNull('display_name')->update([
            'display_name' => 'Pusat Tuisyen Think Bright',
            'address' => "Level 2 & 3, No. 58,\nBlock C2, Saradise Kuching,\n93350 Kuching,\nSarawak, Malaysia",
            'phone' => '019-429 1906, 019-816 1906',
        ]);
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('display_name');
        });
    }
};
