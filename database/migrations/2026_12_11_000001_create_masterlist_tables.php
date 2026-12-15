<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The master data every trip and bill is built from, and the link between a user account and the
// trucking company it belongs to.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('depots', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('profit_center', 40)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('truckers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('company_name', 150);
            $table->string('address')->nullable();
            $table->string('bos_code', 40)->nullable();
            $table->string('vat_code', 20)->nullable();
            $table->string('vat_code_name', 100)->nullable();
            $table->string('wtax_code', 20)->nullable();
            $table->string('wtax_name', 100)->nullable();
            $table->string('gl_account_number', 30)->nullable();
            $table->string('gl_account_description', 100)->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_email', 150)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('trucker_id')->constrained('truckers');
            $table->string('name', 150);
            $table->string('role', 20)->default('Driver');
            $table->string('mobile', 40)->nullable();
            $table->string('email', 150)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('trucks', function (Blueprint $table) {
            $table->id();
            $table->string('plate_number', 20)->unique();
            $table->foreignId('trucker_id')->constrained('truckers');
            $table->string('truck_type', 30);
            $table->unsignedInteger('capacity_pcs')->nullable();
            $table->unsignedInteger('capacity_box')->nullable();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 200);
            $table->string('address', 500)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('province', 100)->nullable();
            $table->string('location', 100)->nullable();
            $table->string('sale_type', 30)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('depot_id')->constrained('depots');
            $table->string('truck_type', 30);
            $table->string('location', 100)->nullable();
            $table->string('province', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->decimal('amount', 10, 2);
            $table->date('effective_date');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['depot_id', 'truck_type', 'effective_date']);
        });

        // Null for staff. A trucker account only ever sees this company's trips and bills.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('trucker_id')->nullable()->after('email')->constrained('truckers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('trucker_id');
        });

        foreach (['rates', 'stores', 'trucks', 'drivers', 'truckers', 'depots'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
