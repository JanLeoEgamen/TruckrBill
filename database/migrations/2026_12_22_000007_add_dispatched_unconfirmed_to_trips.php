<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The depot may send a truck out before the trucker has confirmed the trip (the truck is loaded and waiting). The trip is then
// tagged: this flag keeps the fact for good, even after the trip is closed, because the trucker never answered it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->boolean('dispatched_unconfirmed')->default(false)->after('dispatched_at');
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn('dispatched_unconfirmed');
        });
    }
};
