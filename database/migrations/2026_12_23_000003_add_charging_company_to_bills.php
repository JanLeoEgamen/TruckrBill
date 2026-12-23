<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The billing run makes one bill per trucker per charging company (the company of the trips' depots), and
// the bill keeps that name as it was, like it keeps its tax codes: renaming a depot's company later does not
// change a bill that exists. Empty = the depots of its trips had none. Bills made before this stay empty.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->string('charging_company', 120)->nullable()->after('trucker_id');
        });
    }

    public function down(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->dropColumn('charging_company');
        });
    }
};
