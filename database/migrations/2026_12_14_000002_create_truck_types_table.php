<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Truck types as a table. Trucks and rates point at it instead of each typing the name, and a trip keeps
// the type it was made with, so a later change of the truck never changes what the trip was priced as.
return new class extends Migration
{
    // The fixed list the app had until now.
    private const DEFAULTS = ['L300', 'ELF', 'CLOSE VAN', 'SEMI-CLOSED'];

    public function up(): void
    {
        Schema::create('truck_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 30)->unique();
            $table->timestamps();
            $table->softDeletes();
        });

        // The defaults, and whatever else an import brought in.
        $names = collect(self::DEFAULTS)
            ->merge(DB::table('trucks')->distinct()->pluck('truck_type'))
            ->merge(DB::table('rates')->distinct()->pluck('truck_type'))
            ->map(fn (string $name) => $this->clean($name))
            ->filter()->unique()->values();

        DB::table('truck_types')->insert($names->map(fn (string $name) => ['name' => $name, 'created_at' => now(), 'updated_at' => now()])->all());

        foreach (['trucks', 'rates', 'trips'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('truck_type_id')->nullable();
            });
        }

        $ids = DB::table('truck_types')->pluck('id', 'name');

        foreach (['trucks', 'rates'] as $table) {
            foreach (DB::table($table)->distinct()->pluck('truck_type') as $typed) {
                DB::table($table)->where('truck_type', $typed)->update(['truck_type_id' => $ids[$this->clean($typed)]]);
            }
        }

        // No older value was kept: a trip takes the type its truck has now.
        DB::table('trips')->update(['truck_type_id' => DB::raw('(select truck_type_id from trucks where trucks.id = trips.truck_id)')]);

        // The new index first: MariaDB will not drop the only index the depot's foreign key can use.
        Schema::table('rates', function (Blueprint $table) {
            $table->index(['depot_id', 'truck_type_id', 'effective_date']);
        });
        Schema::table('rates', function (Blueprint $table) {
            $table->dropIndex(['depot_id', 'truck_type', 'effective_date']);
        });

        foreach (['trucks', 'rates', 'trips'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('truck_type_id')->nullable(false)->change();
                $blueprint->foreign('truck_type_id')->references('id')->on('truck_types');
            });
        }

        foreach (['trucks', 'rates'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('truck_type');
            });
        }
    }

    public function down(): void
    {
        foreach (['trucks', 'rates'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->string('truck_type', 30)->default('');
            });

            foreach (DB::table('truck_types')->pluck('name', 'id') as $id => $name) {
                DB::table($table)->where('truck_type_id', $id)->update(['truck_type' => $name]);
            }
        }

        Schema::table('rates', function (Blueprint $table) {
            $table->index(['depot_id', 'truck_type', 'effective_date']);
        });

        foreach (['trucks', 'rates', 'trips'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropForeign(['truck_type_id']);
            });
        }

        Schema::table('rates', function (Blueprint $table) {
            $table->dropIndex(['depot_id', 'truck_type_id', 'effective_date']);
        });

        foreach (['trucks', 'rates', 'trips'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('truck_type_id');
            });
        }

        Schema::dropIfExists('truck_types');
    }

    // The same spelling rule as the import: one space, upper case.
    private function clean(string $name): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $name)));
    }
};
