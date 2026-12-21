<?php

namespace App\Models;

use App\Support\MapPins;
use Illuminate\Support\Facades\DB;

// Where a truck was while its trip was on the road, as the driver's phone reported it (`trip_positions`), and
// the place a driver pressed "I arrived" (columns on `trip_stops`). Query builder like the other models. Both
// exist only while the switches in System Configuration -> Maps are on (Setting::live()); the controllers ask.
class TripPosition
{
    public const TABLE = 'trip_positions';

    // The most points a trail is drawn from: the latest ones, so a long day stays light on a phone.
    public const TRAIL_MAX = 300;

    // The trip this driver may report for: it is theirs (`trips.driver_id`) and it is on the road.
    public static function tripOfDriver(int $tripId, int $driverId): ?object
    {
        return DB::table('trips')
            ->where('id', $tripId)->where('driver_id', $driverId)->where('status', 'dispatched')
            ->first(['id', 'trucker_id', 'status']);
    }

    // Saves one point and, when the trail is not kept (0 days), drops the older ones of that trip. A point that
    // comes sooner than half the interval after the last one is ignored (a phone that fires twice, or a second
    // page open): returns false then.
    public static function record(int $tripId, int $driverId, float $latitude, float $longitude, ?int $accuracy, int $every, int $keepDays): bool
    {
        $last = DB::table(self::TABLE)->where('trip_id', $tripId)->max('recorded_at');

        if ($last !== null && now()->diffInSeconds($last, false) > -($every / 2)) {
            return false;
        }

        DB::transaction(function () use ($tripId, $driverId, $latitude, $longitude, $accuracy, $keepDays) {
            $id = DB::table(self::TABLE)->insertGetId([
                'trip_id' => $tripId, 'driver_id' => $driverId, 'latitude' => $latitude, 'longitude' => $longitude,
                'accuracy' => $accuracy, 'recorded_at' => now(),
            ]);

            if ($keepDays === 0) {
                DB::table(self::TABLE)->where('trip_id', $tripId)->where('id', '<', $id)->delete();
            }
        });

        return true;
    }

    public static function latest(int $tripId): ?object
    {
        return DB::table(self::TABLE)->where('trip_id', $tripId)->orderByDesc('recorded_at')->orderByDesc('id')
            ->first(['latitude', 'longitude', 'accuracy', 'recorded_at']);
    }

    // The points of a trip, oldest first, as [longitude, latitude] pairs (what a map line takes).
    public static function trail(int $tripId): array
    {
        return DB::table(self::TABLE)->where('trip_id', $tripId)->orderByDesc('recorded_at')->orderByDesc('id')->limit(self::TRAIL_MAX)
            ->get(['latitude', 'longitude'])->reverse()->values()
            ->map(fn (object $point) => [round((float) $point->longitude, 6), round((float) $point->latitude, 6)])->all();
    }

    // Deletes the points older than $days days; returns how many. 0 days is handled when a point is saved.
    public static function prune(int $days): int
    {
        return DB::table(self::TABLE)->where('recorded_at', '<', now()->subDays($days))->delete();
    }

    // "Start trip": the time (and the place, when the phone gave one) saved with the trip. Only the driver's own trip while
    // it is on the road and not started yet; pressed twice, the first press stands. Returns false when nothing was marked.
    public static function start(int $tripId, int $driverId, ?float $latitude, ?float $longitude): bool
    {
        $place = MapPins::valid($latitude, $longitude);

        return DB::table('trips')
            ->where('id', $tripId)->where('driver_id', $driverId)->where('status', 'dispatched')->whereNull('started_at')
            ->update([
                'started_at' => now(),
                'started_latitude' => $place ? $latitude : null,
                'started_longitude' => $place ? $longitude : null,
            ]) === 1;
    }

    // "I arrived": the time (and the place, when the phone gave one) saved with the stop. Only a stop of the
    // driver's own trip that is on the road, still without a result and not marked yet; pressed twice, the first
    // press stands. Returns false when nothing was marked.
    public static function arrive(int $stopId, int $driverId, ?float $latitude, ?float $longitude): bool
    {
        $place = MapPins::valid($latitude, $longitude);

        return DB::table('trip_stops')
            ->where('trip_stops.id', $stopId)
            ->whereNull('trip_stops.result')->whereNull('trip_stops.arrived_at')
            ->whereIn('trip_stops.trip_id', fn ($trips) => $trips->select('id')->from('trips')->where('driver_id', $driverId)->where('status', 'dispatched'))
            ->update([
                'arrived_at' => now(),
                'arrived_latitude' => $place ? $latitude : null,
                'arrived_longitude' => $place ? $longitude : null,
            ]) === 1;
    }
}
