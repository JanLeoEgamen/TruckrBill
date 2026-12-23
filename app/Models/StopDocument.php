<?php

namespace App\Models;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// The files of a trip's stops. Static query builder methods.
class StopDocument
{
    public const TABLE = 'trip_stop_documents';

    // Per stop.
    public const MAX = 10;

    // Files are added and removed only once the trucker has said yes to the trip.
    public const TRIP_STATUSES = ['confirmed', 'dispatched', 'closed'];

    // stop id => its files, oldest first. ONE query for the whole trip.
    public static function forStops(array $stopIds): Collection
    {
        return DB::table(self::TABLE)->whereIn('trip_stop_id', $stopIds)->orderBy('id')->get()->groupBy('trip_stop_id');
    }

    // trip id => its files with their store's name, for the bill page. ONE query for all the trips.
    public static function forTrips(array $tripIds): Collection
    {
        return DB::table(self::TABLE)
            ->join('trip_stops', 'trip_stops.id', '=', self::TABLE . '.trip_stop_id')
            ->join('stores', 'stores.id', '=', 'trip_stops.store_id')
            // Not filtered on deleted_at: a file keeps the name of the type it was added as.
            ->leftJoin(StopFileType::TABLE, StopFileType::TABLE . '.id', '=', self::TABLE . '.file_type_id')
            ->whereIn('trip_stops.trip_id', $tripIds)
            ->orderBy('trip_stops.id')
            ->orderBy(self::TABLE . '.id')
            ->select([self::TABLE . '.*', 'trip_stops.trip_id', 'stores.name as store_name', StopFileType::TABLE . '.name as type_name'])
            ->get()
            ->groupBy('trip_id');
    }

    // The stores marked Served that lack their proof, by name: a delivery needs it, a backload does not. A store that has file
    // types (System Configuration → Stop files: by its sale type, counter type and mother account) needs every type in full, and the name says which are short:
    // "Store A (Delivery receipt (1 of 2), Photo (0 of 1))". Any other store needs one file of any kind.
    // Read inside the closing transaction, after the answers are saved.
    public static function servedWithout(int $tripId): Collection
    {
        $stops = DB::table('trip_stops')
            ->join('stores', 'stores.id', '=', 'trip_stops.store_id')
            ->where('trip_stops.trip_id', $tripId)
            ->where('trip_stops.result', 'served')
            ->orderBy('trip_stops.id')
            ->get(['trip_stops.id', 'stores.name', 'stores.sale_type', 'stores.counter_type', 'stores.is_mother_account']);

        if ($stops->isEmpty()) {
            return collect();
        }

        $documents = DB::table(self::TABLE)->whereIn('trip_stop_id', $stops->pluck('id')->all())->get(['trip_stop_id', 'file_type_id'])->groupBy('trip_stop_id');
        $types = StopFileType::all();

        return $stops->map(function (object $stop) use ($documents, $types) {
            $files = $documents->get($stop->id, collect());
            $needed = StopFileType::forStop($stop, $types);

            if ($needed->isEmpty()) {
                return $files->isEmpty() ? $stop->name : null;
            }

            $short = StopFileType::missing($needed, $files);

            return $short->isEmpty() ? null : $stop->name . ' (' . $short->implode(', ') . ')';
        })->filter()->values();
    }

    // A file of any stop on a trip of this bill.
    public static function findOnBill(int $billId, int $id): ?object
    {
        return DB::table(self::TABLE)
            ->join('trip_stops', 'trip_stops.id', '=', self::TABLE . '.trip_stop_id')
            ->join('trips', 'trips.id', '=', 'trip_stops.trip_id')
            ->where('trips.bill_id', $billId)
            ->where(self::TABLE . '.id', $id)
            ->first([self::TABLE . '.*']);
    }

    public static function find(int $stopId, int $id): ?object
    {
        return DB::table(self::TABLE)->where('trip_stop_id', $stopId)->where('id', $id)->first();
    }

    public static function count(int $stopId): int
    {
        return DB::table(self::TABLE)->where('trip_stop_id', $stopId)->count();
    }

    // How many files of no kind a stop has.
    public static function countUntyped(int $stopId): int
    {
        return DB::table(self::TABLE)->where('trip_stop_id', $stopId)->whereNull('file_type_id')->count();
    }

    // How many files of one type a stop has.
    public static function countOfType(int $stopId, int $typeId): int
    {
        return DB::table(self::TABLE)->where('trip_stop_id', $stopId)->where('file_type_id', $typeId)->count();
    }

    public static function create(int $stopId, string $path, string $name, int $userId, ?int $typeId = null): void
    {
        DB::table(self::TABLE)->insert([
            'trip_stop_id' => $stopId, 'path' => $path, 'name' => $name, 'uploaded_by' => $userId, 'file_type_id' => $typeId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function delete(int $id): void
    {
        DB::table(self::TABLE)->where('id', $id)->delete();
    }
}
