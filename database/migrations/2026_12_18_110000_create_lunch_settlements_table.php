<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row each time the lunch caterer is paid: it pays every unpaid lunch up to a date.
 * The daily lunch expenses stay as the cost; this is only the payment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lunch_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->date('up_to'); // pays the lunches of this day and before
            $table->date('paid_on');
            $table->decimal('amount', 10, 2);
            $table->unsignedBigInteger('bank_account_id')->nullable(); // null = cash
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lunch_settlements');
    }
};
