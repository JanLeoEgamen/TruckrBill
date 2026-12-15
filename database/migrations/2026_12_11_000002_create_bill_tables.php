<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A bill lists the closed trips one trucker will be paid for. Its amounts and tax rates are copied
// onto it, so a later change of the VAT setting never alters an old bill.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bills', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('trucker_id')->constrained('truckers');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 20)->index();
            $table->boolean('is_vat')->default(false);
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->decimal('wtax_rate', 5, 2)->default(0);
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('vat_amount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('wtax_amount', 12, 2)->default(0);
            $table->decimal('adjustment_amount', 12, 2)->default(0);
            $table->string('adjustment_remarks', 500)->nullable();
            $table->string('si_number', 60)->nullable();
            $table->string('si_path')->nullable();
            $table->string('rfp_number', 60)->nullable();
            // Why it was returned / disapproved / the invoice refused: shown until the next step.
            $table->string('reason', 500)->nullable();
            $table->timestamps();
        });

        // The history shown beside a bill. Append only.
        Schema::create('bill_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained('bills')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100);
            $table->string('status', 20);
            $table->text('remarks')->nullable();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_events');
        Schema::dropIfExists('bills');
    }
};
