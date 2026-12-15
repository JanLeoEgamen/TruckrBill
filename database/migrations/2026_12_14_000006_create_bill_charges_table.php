<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Charges typed onto a bill (toll, parking, a penalty): added to or taken off its total, with no tax.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bill_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained('bills')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('description', 150);
            $table->decimal('amount', 12, 2); // below zero = a deduction
            $table->dateTime('created_at');
        });

        Schema::table('bills', function (Blueprint $table) {
            $table->decimal('charges_amount', 12, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->dropColumn('charges_amount');
        });

        Schema::dropIfExists('bill_charges');
    }
};
