<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Food" was the lunch spending. Each Food row becomes an expense in the Lunch category (same
 * branch, month, amount; the item as title), then the Food row is soft-deleted so it is not
 * counted twice. Nothing is lost: the rows stay in the food table (deleted_at set).
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach (DB::table('food')->whereNull('deleted_at')->orderBy('id')->get() as $food) {
            $item = $food->item ?: DB::table('food_types')->where('id', $food->food_type_id)->value('name');
            DB::table('payments')->insert([
                'branch_id' => $food->branch_id,
                'month' => $food->month,
                'year' => $food->year,
                'title' => trim(__('Lunch').': '.($item ?: '').($food->date_of_food ? ' ('.date('d/m/Y', strtotime($food->date_of_food)).')' : '')),
                'description' => 'Moved from Food #'.$food->id.($food->quantity ? ', qty '.$food->quantity : ''),
                'amount' => $food->total,
                'category' => 'lunch',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('food')->where('id', $food->id)->update(['deleted_at' => $now]);
        }
    }

    public function down(): void
    {
        $moved = DB::table('payments')->where('category', 'lunch')->where('description', 'like', 'Moved from Food #%');
        $ids = (clone $moved)->pluck('description')->map(fn ($d) => (int) preg_replace('/^Moved from Food #(\d+).*$/', '$1', $d));
        DB::table('food')->whereIn('id', $ids)->update(['deleted_at' => null]);
        $moved->delete();
    }
};
