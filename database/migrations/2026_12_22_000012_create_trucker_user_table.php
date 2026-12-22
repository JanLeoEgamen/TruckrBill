<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// One account can sign in for several trucking companies (and a company has many accounts). `trucker_user` is the
// list of companies an account may use; `users.trucker_id` stays the ACTIVE one that every page is scoped to, so no
// page had to change. The account switches the active company in its account menu. Existing links are copied.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trucker_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trucker_id')->constrained('truckers')->cascadeOnDelete();
            $table->dateTime('created_at')->nullable();
            $table->unique(['user_id', 'trucker_id']);
        });

        $rows = DB::table('users')->whereNotNull('trucker_id')->get(['id', 'trucker_id'])
            ->map(fn (object $user) => ['user_id' => $user->id, 'trucker_id' => $user->trucker_id, 'created_at' => now()])
            ->all();

        foreach (array_chunk($rows, 500) as $slice) {
            DB::table('trucker_user')->insert($slice);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('trucker_user');
    }
};
