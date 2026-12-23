<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The files a stop must carry, set in System Configuration: per sale type of the store (Consignment, Outright), a list
// of named files (Delivery receipt, Photo of the goods ...) with an example picture and how many of each the depot
// attaches. A file on a stop is tagged with the type it was added as. A stop whose sale type has no types here keeps
// the old way: any file, up to ten.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stop_file_types', function (Blueprint $table) {
            $table->id();
            $table->string('sale_type', 30)->index();
            $table->string('name', 80);
            // How many files of this kind a stop takes, and needs before a Served stop can be closed.
            $table->unsignedTinyInteger('files')->default(1);
            // A picture or PDF showing what is wanted: private disk, `stop-file-examples/`.
            $table->string('example_path')->nullable();
            $table->string('example_name', 150)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('trip_stop_documents', function (Blueprint $table) {
            // No foreign key: a removed type must leave the files it tagged where they are.
            $table->unsignedBigInteger('file_type_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('trip_stop_documents', function (Blueprint $table) {
            $table->dropIndex(['file_type_id']);
            $table->dropColumn('file_type_id');
        });

        Schema::dropIfExists('stop_file_types');
    }
};
