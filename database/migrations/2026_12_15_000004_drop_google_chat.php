<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The Google Chat integration was removed: its Welcome marker on users and its switch in settings
// have nothing behind them any more. (The baseline users migration is not edited: it is applied.)
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'google_chat_welcomed_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('google_chat_welcomed_at');
            });
        }

        DB::table('settings')->where('key', 'notifications.google_chat_enabled')->delete();
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'google_chat_welcomed_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dateTime('google_chat_welcomed_at')->nullable()->after('google_id');
            });
        }
    }
};
