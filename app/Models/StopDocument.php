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
            ->whereIn('trip_stops.trip_id', $tripIds)
            ->orderBy('trip_stops.id')
            ->orderBy(self::TABLE . '.id')
            ->select([self::TABLE . '.*', 'trip_stops.trip_id', 'stores.name as store_name'])
            ->get()
            ->groupBy('trip_id');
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

    public static function create(int $stopId, string $path, string $name, int $userId): void
    {
        DB::table(self::TABLE)->insert([
            'trip_stop_id' => $stopId, 'path' => $path, 'name' => $name, 'uploaded_by' => $userId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function delete(int $id): void
    {
        DB::table(self::TABLE)->where('id', $id)->delete();
    }
}
