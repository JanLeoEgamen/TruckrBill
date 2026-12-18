<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Where a store and a depot are, for the maps. Nullable: most places have no pin until `truckrbill:geocode`
// finds one or a person drops it. `geo_source` says how good the pin is: `address` (found from the full
// address), `city` (only the city was found, so it is approximate) or `manual` (a person placed it: the
// geocoder never touches it again). `geo_tried_at` stops the geocoder asking again about a place it could not find.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('geo_source', 10)->nullable();
            $table->dateTime('geo_tried_at')->nullable();
        });

        Schema::table('depots', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('geo_source', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'geo_source', 'geo_tried_at']);
        });

        Schema::table('depots', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'geo_source']);
        });
    }
};
