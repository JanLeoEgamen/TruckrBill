<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A copy of the PIN the trucker can look at again (My Drivers: Show PIN). It is encrypted with the app key, never plain,
// and stays on `driver_pins` (never `drivers`) so no Master Data list, export or audit diff carries it. Sign in still checks
// `pin_hash`. A PIN given before this column has no copy: its owner sets it again to be able to see it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('driver_pins', function (Blueprint $table) {
            $table->text('pin_encrypted')->nullable()->after('pin_hash');
        });
    }

    public function down(): void
    {
        Schema::table('driver_pins', function (Blueprint $table) {
            $table->dropColumn('pin_encrypted');
        });
    }
};
