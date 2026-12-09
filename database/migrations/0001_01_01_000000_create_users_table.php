<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // A person is a first and a last name (there is no `name` column: read the `name` accessor
    // in PHP and User::fullNameSql() in a query). Users are soft deleted: the row stays, flagged
    // with deleted_at, so the audit trail and "created by" columns still have someone to name.
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->default('');
            $table->string('last_name')->default('');
            $table->string('email')->unique();
            // Google's stable account id (the OpenID `sub`), saved the first time someone signs in
            // with Google. Later sign-ins match on it, so a changed Google email cannot open another
            // person's account. NULL for everyone who has never used Google.
            $table->string('google_id')->nullable()->unique();
            // When the Google Chat app sent this person its Welcome message (once; null = not yet).
            $table->dateTime('google_chat_welcomed_at')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            // When the person gave the details the app needs. Someone who signs up with Google
            // arrives with only what Google tells us, so they stay NULL until the `profile.complete`
            // middleware has held them on "Complete your profile".
            $table->dateTime('profile_completed_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
