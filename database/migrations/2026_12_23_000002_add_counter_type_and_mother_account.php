<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A store has a counter type (Forecounter / Autocounter) and may be a mother account, both from the customer list. The stop
// file types can then be narrowed to them: "Delivery receipt, for Outright stores that are a Forecounter and a mother account".
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('counter_type', 20)->nullable();
            // 'Yes' / 'No' like the other pick lists of Master Data; empty counts as No.
            $table->string('is_mother_account', 3)->nullable();
        });

        Schema::table('stop_file_types', function (Blueprint $table) {
            // Empty = the file is asked of every store of the sale type, whatever its counter type / mother account.
            $table->string('counter_type', 20)->nullable();
            $table->string('is_mother_account', 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stop_file_types', function (Blueprint $table) {
            $table->dropColumn(['counter_type', 'is_mother_account']);
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(['counter_type', 'is_mother_account']);
        });
    }
};
