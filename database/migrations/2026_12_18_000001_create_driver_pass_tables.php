<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The driver pass: a company's one login link, and a driver's PIN. Kept apart from `truckers` and
// `drivers` so a Master Data list, an export or the audit diff can never carry a secret.
return new class extends Migration
{
    public function up(): void
    {
        // The secret part of a company's link. No row = the link is off. A new link replaces the token.
        Schema::create('driver_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trucker_id')->unique()->constrained('truckers')->cascadeOnDelete();
            $table->string('token', 40)->unique();
            $table->timestamps();
        });

        // One row per driver who has ever had a PIN. `pin_hash` null = access is off.
        // `session_version` goes up whenever the PIN changes or access ends, which signs every phone out.
        Schema::create('driver_pins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('driver_id')->unique()->constrained('drivers')->cascadeOnDelete();
            $table->string('pin_hash')->nullable();
            $table->unsignedInteger('session_version')->default(1);
            $table->unsignedTinyInteger('failed_tries')->default(0);
            $table->dateTime('locked_until')->nullable();
            $table->dateTime('last_sign_in_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_pins');
        Schema::dropIfExists('driver_links');
    }
};
