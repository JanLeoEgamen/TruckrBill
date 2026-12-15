<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// A sales invoice can be several pictures or PDFs (its pages, its attachments), so the one path
// becomes a list of paths.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->text('si_files')->nullable();
        });

        foreach (DB::table('bills')->whereNotNull('si_path')->get(['id', 'si_path']) as $bill) {
            DB::table('bills')->where('id', $bill->id)->update(['si_files' => json_encode([$bill->si_path])]);
        }

        Schema::table('bills', function (Blueprint $table) {
            $table->dropColumn('si_path');
        });
    }

    // Only the first file fits back into the old column.
    public function down(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->string('si_path')->nullable();
        });

        foreach (DB::table('bills')->whereNotNull('si_files')->get(['id', 'si_files']) as $bill) {
            DB::table('bills')->where('id', $bill->id)->update(['si_path' => json_decode($bill->si_files, true)[0] ?? null]);
        }

        Schema::table('bills', function (Blueprint $table) {
            $table->dropColumn('si_files');
        });
    }
};
