<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// An invite sent from a trucking company's Accounts page also carries the company, so the person
// who registers through it signs in for that company at once (no separate "Link" step).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->foreignId('trucker_id')->nullable()->after('role_id')->constrained('truckers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('trucker_id');
        });
    }
};
