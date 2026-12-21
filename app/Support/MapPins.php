<?php

namespace App\Support;

use App\Models\Trip;
use App\Models\TripPosition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

// Where stores and depots are on a map, what a trip's map is told, and the Map pin filter of their lists.
//
// The pins live in `latitude` / `longitude` of stores and depots. `geo_source` says how a pin got there:
// `address` and `city` are the geocoder's (`truckrbill:geocode`; `city` is only the middle of the town),
// `manual` is a person's and the geocoder never changes it.
class MapPins
{
    public const SOURCES = ['address' => 'Found from the address', 'city' => 'Only the city was found', 'manual' => 'Placed by hand'];

    // Master Data saves a pin typed or dropped on the map: the source follows what the person did.
    // A new pin or a moved one is `manual`; no pin is no source; the same pin saved again (they only
    // changed the name) keeps what it had, so editing a store never turns the geocoder's pin into a hand-made one.
    public static function sourceFor(array $definition, ?object $existing, array $data): array
    {
        [$latitude, $longitude] = $definition['pin'] ?? [null, null];

        if ($latitude === null) {
            return [];
        }

        $lat = $data[$latitude] ?? null;
        $lng = $data[$longitude] ?? null;

        if ($lat === null || $lat === '' || $lng === null || $lng === '') {
            return ['geo_source' => null];
        }

        $same = $existing
            && $existing->{$latitude} !== null && $existing->{$longitude} !== null
            && abs((float) $existing->{$latitude} - (float) $lat) < 0.0000005
            && abs((float) $existing->{$longitude} - (float) $lng) < 0.0000005;

        return $same ? [] : ['geo_source' => 'manual'];
    }

    // The choices of the Map pin filter of a list that has a pin: `none` and the ways a pin got there. The
    // geocoder only fills the lists marked `geocoded`, so the others offer no `address` or `city`.
    public static function filterOptions(array $definition): array
    {
        $sources = ($definition['geocoded'] ?? false) ? self::SOURCES : ['manual' => self::SOURCES['manual']];

        return ['none' => __('No pin')] + array_map(fn (string $label) => __($label), $sources);
    }

    // Only the rows of one choice of that filter, on the list's own table (a choice not offered matches nothing).
    public static function narrow(Builder $query, array $definition, string $choice): Builder
    {
        [$latitude, $longitude] = $definition['pin'];
        $table = $definition['table'] . '.';

        if (! array_key_exists($choice, self::filterOptions($definition))) {
            return $query->whereRaw('1 = 0');
        }

        // No pin = either half missing: such a row is not drawn.
        return $choice === 'none'
            ? $query->where(fn ($any) => $any->whereNull($table . $latitude)->orWhereNull($table . $longitude))
            : $query->whereNotNull($table . $latitude)->whereNotNull($table . $longitude)->where($table . 'geo_source', $choice);
    }

    // [records, records with no pin] of a list that has pins, in ONE query, for the line above the list.
    public static function missingCounts(array $definition): array
    {
        [$latitude, $longitude] = $definition['pin'];

        $row = \Illuminate\Support\Facades\DB::table($definition['table'])->whereNull('deleted_at')
            ->selectRaw("count(*) as total, sum(case when {$latitude} is null or {$longitude} is null then 1 else 0 end) as missing")
            ->first();

        return [(int) $row->total, (int) $row->missing];
    }

    // Is this a pin a map can draw? Both numbers, and not the empty 0, 0 of a form that was never filled.
    public static function valid(mixed $latitude, mixed $longitude): bool
    {
        return is_numeric($latitude) && is_numeric($longitude)
            && abs((float) $latitude) <= 90 && abs((float) $longitude) <= 180
            && ! ((float) $latitude === 0.0 && (float) $longitude === 0.0);
    }

    // What a trip's map is given: ['stops' => [numbered pins], 'depot' => ?pin, 'missing' => stores without a pin].
    // Only picked fields (a name, a number, a result, a place), because the tracking page shows this to
    // whoever has the link. `$withDepot` is false there: a depot is not for strangers.
    public static function forTrip(object $trip, Collection $stops, bool $withDepot): array
    {
        $pins = [];
        $missing = 0;

        foreach ($stops->values() as $index => $stop) {
            if (! self::valid($stop->latitude ?? null, $stop->longitude ?? null)) {
                $missing++;

                continue;
            }

            $pins[] = [
                'n' => $index + 1,
                'name' => (string) $stop->store_name,
                'lat' => round((float) $stop->latitude, 6),
                'lng' => round((float) $stop->longitude, 6),
                'result' => $stop->result ?: 'pending',
                // A pin only roughly placed is drawn so, so nobody reads the middle of a town as the door.
                'rough' => ($stop->geo_source ?? null) === 'city',
            ];
        }

        $depot = $withDepot && self::valid($trip->depot_latitude ?? null, $trip->depot_longitude ?? null)
            ? ['name' => (string) $trip->depot_name, 'lat' => round((float) $trip->depot_latitude, 6), 'lng' => round((float) $trip->depot_longitude, 6)]
            : null;

        // The depot is the trip's starting point: a viewer who may see it is told when it has no pin yet, so the map is
        // never silently without one. A boolean only; the tracking link never learns anything about the depot.
        $depotMissing = $withDepot && $depot === null;

        return ['stops' => $pins, 'depot' => $depot, 'depotMissing' => $depotMissing, 'missing' => $missing, 'truck' => null, 'trail' => []];
    }

    // Adds where the truck is (`truck`: only while the trip is on the road) and the points it drove (`trail`, only for
    // a viewer who may see the route). $rough is for strangers on the tracking link: the place is rounded to about 100
    // metres and there is no trail. Call it only when Setting::live() and the viewer's audience allow it.
    public static function withLive(array $pins, object $trip, bool $trail, bool $rough = false): array
    {
        $latest = $trip->status === 'dispatched' ? TripPosition::latest((int) $trip->id) : null;
        $places = $rough ? 3 : 6;

        $pins['truck'] = $latest ? [
            'lat' => round((float) $latest->latitude, $places),
            'lng' => round((float) $latest->longitude, $places),
            'at' => \Illuminate\Support\Carbon::parse($latest->recorded_at)->toIso8601String(),
        ] : null;
        $pins['trail'] = $trail && ! $rough ? TripPosition::trail((int) $trip->id) : [];

        return $pins;
    }

    // What the map of the waiting stops is given: ['stores' => [one pin per store and depot], 'missing' => stores without a pin].
    // A store waiting for several dates is ONE pin that carries all of its stop ids, so pressing it while
    // selecting takes them together. Only picked fields; `ids` and `depot` are what the list's tick boxes carry.
    public static function forWaiting(Collection $stops): array
    {
        $pins = [];
        $missing = [];

        foreach ($stops as $stop) {
            $key = $stop->store_id . '-' . $stop->depot_id;

            if (! self::valid($stop->latitude ?? null, $stop->longitude ?? null)) {
                $missing[$key] = true;

                continue;
            }

            $pins[$key] ??= [
                'name' => (string) $stop->store_name,
                'depot' => (int) $stop->depot_id,
                'lat' => round((float) $stop->latitude, 6),
                'lng' => round((float) $stop->longitude, 6),
                'ids' => [],
                'backload' => false,
                'rough' => ($stop->geo_source ?? null) === 'city',
            ];
            $pins[$key]['ids'][] = (int) $stop->id;
            $pins[$key]['backload'] = $pins[$key]['backload'] || str_starts_with((string) $stop->remarks, Trip::BACKLOAD_NOTE);
        }

        return ['stores' => array_values($pins), 'missing' => count($missing)];
    }
}
