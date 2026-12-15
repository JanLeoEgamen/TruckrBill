<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The GL accounts a charge can be booked to (Master Data). A charge copies the name and number, so a
// later change of the list never alters an old bill.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gl_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('bill_charges', function (Blueprint $table) {
            $table->string('gl_account', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bill_charges', function (Blueprint $table) {
            $table->dropColumn('gl_account');
        });

        Schema::dropIfExists('gl_accounts');
    }
};
