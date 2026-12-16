<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Price history of the trucking rates (App\Models\RateHistory): who added each rate, and every change
// made to its price afterwards. What happened before this migration is not known.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rates', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('rate_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rate_id')->constrained('rates')->cascadeOnDelete();
            $table->decimal('old_amount', 10, 2);
            $table->decimal('new_amount', 10, 2);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('changed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_histories');

        Schema::table('rates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
