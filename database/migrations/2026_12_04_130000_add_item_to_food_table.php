<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Food purchases are now written as "what was bought" and the amount paid, because
     * prices change every time. Old rows get their item text from the food type and quantity.
     * food_type_id and quantity stay for old rows but are no longer used.
     */
    public function up(): void
    {
        Schema::table('food', function (Blueprint $table) {
            $table->string('item')->nullable()->after('date_of_food');
        });

        DB::table('food')->whereNotNull('food_type_id')->orderBy('id')->each(function ($row) {
            $type = DB::table('food_types')->where('id', $row->food_type_id)->value('name');
            $qty = $row->quantity ? ' x '.rtrim(rtrim(number_format((float) $row->quantity, 2, '.', ''), '0'), '.') : '';
            DB::table('food')->where('id', $row->id)->update(['item' => trim(($type ?? '').$qty) ?: null]);
        });
    }

    public function down(): void
    {
        Schema::table('food', function (Blueprint $table) {
            $table->dropColumn('item');
        });
    }
};
