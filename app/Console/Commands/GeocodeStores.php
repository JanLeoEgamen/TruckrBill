<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Support\MapPins;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

// Gives the stores that have no pin one, from their address, so the trip maps have something to draw.
// Nominatim (OpenStreetMap) allows about one request a second, so this is slow on purpose: run it once,
// by hand, and again after a sync brings new stores. It never touches a pin a person placed, and a store
// it could not find is not asked about again unless --retry.
//
// The full address is tried first (`address`); a store whose address OpenStreetMap does not know falls
// back to its city (`city`, drawn as approximate). A province alone is not used: the middle of a province is
// worse than no pin. Anything it finds can be moved by hand on Master Data, Stores.
class GeocodeStores extends Command
{
    protected $signature = 'truckrbill:geocode
        {--limit=0 : Stop after this many stores (0 = all of them)}
        {--retry : Ask again about stores the geocoder could not find before}
        {--dry-run : Show what would be found, save nothing}';

    protected $description = 'Find a map pin for the stores that have none (Nominatim, about one request a second)';

    // How many failed requests in a row (the server is down, or it is refusing us) before giving up.
    private const MAX_FAILURES = 3;

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $limit = max(0, (int) $this->option('limit'));

        $stores = DB::table('stores')
            ->whereNull('deleted_at')
            ->whereNull('latitude')
            ->when(! $this->option('retry'), fn ($query) => $query->whereNull('geo_tried_at'))
            ->orderBy('id')
            ->when($limit > 0, fn ($query) => $query->limit($limit))
            ->get(['id', 'code', 'name', 'address', 'city', 'province']);

        if ($stores->isEmpty()) {
            $this->info('Every store already has a pin, or was tried before (use --retry to try those again).');

            return self::SUCCESS;
        }

        $this->info($stores->count() . ' store(s) to look up' . ($dry ? ' (dry run: nothing is saved)' : '') . '. About one a second.');

        $found = ['address' => 0, 'city' => 0];
        $missed = 0;
        $failures = 0;

        foreach ($stores as $store) {
            try {
                [$place, $source] = $this->lookup($store);
                $failures = 0;
            } catch (Throwable $error) {
                $this->warn($store->code . ': ' . $error->getMessage());

                if (++$failures >= self::MAX_FAILURES) {
                    $this->error('The geocoder failed ' . self::MAX_FAILURES . ' times in a row. Stopped. Try again later.');

                    return self::FAILURE;
                }

                continue;
            }

            if ($place === null) {
                $missed++;
                $this->line($store->code . '  not found');

                // One write per store is the point here: each needs its own request to the geocoder anyway.
                if (! $dry) {
                    DB::table('stores')->where('id', $store->id)->update(['geo_tried_at' => now()]);
                }

                continue;
            }

            $found[$source]++;
            $this->line($store->code . '  ' . $source . '  ' . $place[0] . ', ' . $place[1]);

            // `latitude` still null: a person may have placed a pin while this ran, and theirs wins.
            if (! $dry) {
                DB::table('stores')->where('id', $store->id)->whereNull('latitude')
                    ->update(['latitude' => $place[0], 'longitude' => $place[1], 'geo_source' => $source, 'geo_tried_at' => now(), 'updated_at' => now()]);
            }
        }

        $this->info('Found from the address: ' . $found['address'] . '. Only the city: ' . $found['city'] . '. Not found: ' . $missed . '.');

        if ($found['city'] > 0 || $missed > 0) {
            $this->line('Move the pins that are off, and place the missing ones, on Master Data, Stores.');
        }

        return self::SUCCESS;
    }

    // [[lat, lng], source] for a store, or [null, null].
    private function lookup(object $store): array
    {
        $city = trim(implode(', ', array_filter([$store->city, $store->province])));
        $address = trim((string) $store->address);

        if ($address !== '') {
            $place = $this->search($address . ($city !== '' ? ', ' . $city : ''));

            if ($place !== null) {
                return [$place, 'address'];
            }
        }

        if (trim((string) $store->city) !== '') {
            $place = $this->search($city);

            if ($place !== null) {
                return [$place, 'city'];
            }
        }

        return [null, null];
    }

    // One question to the geocoder: [lat, lng] or null. Waits first, so the pace holds whatever the caller does.
    private function search(string $text): ?array
    {
        $config = config('maps.geocoder');

        usleep(max(0, (int) $config['pause_ms']) * 1000);

        $reply = Http::timeout(20)
            // Nominatim asks every client to say who it is. The name of the app is enough; nothing about a person.
            ->withHeaders(['User-Agent' => Setting::appName() . ' store geocoder'])
            ->get($config['url'], ['q' => $text, 'format' => 'jsonv2', 'limit' => 1, 'countrycodes' => $config['countries']]);

        // A refusal or an outage is a failure to report, not "this place does not exist".
        $reply->throw();

        $first = $reply->json(0);

        if (! is_array($first) || ! MapPins::valid($first['lat'] ?? null, $first['lon'] ?? null)) {
            return null;
        }

        return [round((float) $first['lat'], 7), round((float) $first['lon'], 7)];
    }
}
