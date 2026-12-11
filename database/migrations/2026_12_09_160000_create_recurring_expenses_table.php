<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Regular expenses (rent, driver pay, internet, bills): set up once, then each month they show on
 * the Expenses page to confirm as paid (or skip). Confirming makes a normal expense linked back here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->string('title');
            $table->string('category')->default('other');
            $table->decimal('amount', 10, 2)->nullable();          // usual amount; can be changed each time
            $table->boolean('amount_varies')->default(false);      // e.g. electricity: type the bill each month
            $table->unsignedBigInteger('bank_account_id')->nullable(); // null = cash
            $table->unsignedTinyInteger('day')->default(1);        // usual day of the month it is paid
            $table->unsignedTinyInteger('every_months')->default(1); // 1 monthly, 3 quarterly, 12 yearly...
            $table->string('start_ym', 7);
            $table->string('end_ym', 7)->nullable();
            $table->json('skipped')->nullable();                   // months skipped on purpose, e.g. ["2027-01"]
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('recurring_expense_id')->nullable()->index()->after('category');
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('recurring_expense_id'));
        Schema::dropIfExists('recurring_expenses');
    }
};
