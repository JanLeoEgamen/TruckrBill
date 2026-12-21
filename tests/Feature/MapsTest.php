<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Support\MapPins;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// Maps: the settings that switch them, the pins on stores and depots, the map on a trip and on its public
// tracking link, and the command that finds pins from addresses.
class MapsTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTruckingData();
        config(['maps.geocoder.pause_ms' => 0]);
    }

    private function storeId(string $code): int
    {
        return (int) DB::table('stores')->where('code', $code)->value('id');
    }

    private function pinStore(string $code, float $lat, float $lng, string $source = 'manual'): void
    {
        DB::table('stores')->where('code', $code)->update(['latitude' => $lat, 'longitude' => $lng, 'geo_source' => $source]);
    }

    private function stop(int $tripId, string $code, array $attributes = []): void
    {
        DB::table('trip_stops')->insert($attributes + [
            'trip_id' => $tripId, 'store_id' => $this->storeId($code), 'depot_id' => $this->depotId,
            'delivery_date' => '2026-12-04', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /* -------- Settings -------- */

    public function test_maps_are_on_by_default_with_the_built_in_style_and_centre(): void
    {
        $maps = Setting::maps();

        $this->assertTrue($maps['enabled']);
        $this->assertTrue($maps['public']);
        $this->assertSame(config('maps.style'), $maps['style']);
        $this->assertSame(config('maps.center.lat'), $maps['lat']);
        $this->assertSame(5, $maps['zoom']);
    }

    public function test_the_settings_save_the_switches_the_style_and_the_centre(): void
    {
        $this->actingAs($this->userWith('view settings', 'edit settings'))->putJson(route('settings.update'), [
            'maps_enabled' => 0, 'maps_public_tracking' => 0,
            'maps_style' => 'https://maps.example.com/style.json', 'maps_center_lat' => '14.5', 'maps_center_lng' => '121.0',
        ])->assertOk();

        $maps = Setting::maps();
        $this->assertFalse($maps['enabled']);
        $this->assertFalse($maps['public']);
        $this->assertSame('https://maps.example.com/style.json', $maps['style']);
        $this->assertSame(14.5, $maps['lat']);
        $this->assertSame(8, $maps['zoom']);

        // Empty again = the built-in map.
        $this->putJson(route('settings.update'), ['maps_style' => '', 'maps_center_lat' => '', 'maps_center_lng' => ''])->assertOk();
        $this->assertSame(config('maps.style'), Setting::maps()['style']);
        $this->assertSame(5, Setting::maps()['zoom']);
    }

    public function test_a_style_must_be_https_and_the_centre_a_whole_pair(): void
    {
        $this->actingAs($this->userWith('view settings', 'edit settings'));

        $this->putJson(route('settings.update'), ['maps_style' => 'http://maps.example.com/style.json'])->assertUnprocessable()->assertJsonValidationErrors('maps_style');
        $this->putJson(route('settings.update'), ['maps_style' => 'javascript:alert(1)'])->assertUnprocessable()->assertJsonValidationErrors('maps_style');
        $this->putJson(route('settings.update'), ['maps_center_lat' => '14.5'])->assertUnprocessable()->assertJsonValidationErrors('maps_center_lng');
        $this->putJson(route('settings.update'), ['maps_center_lat' => '95', 'maps_center_lng' => '121'])->assertUnprocessable()->assertJsonValidationErrors('maps_center_lat');
    }

    public function test_only_those_who_may_edit_settings_change_the_maps(): void
    {
        $this->actingAs($this->userWith('view settings'))->putJson(route('settings.update'), ['maps_enabled' => 0])->assertForbidden();

        $this->assertTrue(Setting::maps()['enabled']);
    }

    public function test_a_bad_saved_style_never_breaks_a_page(): void
    {
        Setting::set(Setting::MAPS_STYLE, 'ftp://nowhere');
        Setting::set(Setting::MAPS_CENTER_LAT, 'north');

        $this->assertSame(config('maps.style'), Setting::maps()['style']);
        $this->assertSame(config('maps.center.lat'), Setting::maps()['lat']);
    }

    public function test_the_settings_page_has_the_maps_tab(): void
    {
        $this->actingAs($this->userWith('view settings', 'edit settings'))->get(route('settings.index'))
            ->assertOk()
            ->assertSee('name="maps_enabled"', false)
            ->assertSee('name="maps_public_tracking"', false)
            ->assertSee('name="maps_style"', false)
            ->assertSee(config('maps.style'));
    }

    /* -------- Pins on stores and depots -------- */

    public function test_a_pin_placed_in_master_data_is_marked_manual_and_is_checked(): void
    {
        $this->actingAs($this->userWith('view masterlists', 'edit masterlists'));
        $id = $this->storeId('100');
        $payload = ['code' => '100', 'name' => 'Taguig Store', 'city' => 'Taguig', 'province' => 'Metro Manila', 'location' => 'MANILA'];

        $this->putJson(route('stores.update', $id), $payload + ['latitude' => '14.5176', 'longitude' => '121.0509'])->assertOk();
        $store = DB::table('stores')->where('id', $id)->first();
        $this->assertEqualsWithDelta(14.5176, (float) $store->latitude, 0.00001);
        $this->assertSame('manual', $store->geo_source);

        $this->putJson(route('stores.update', $id), $payload + ['latitude' => '95', 'longitude' => '121'])->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->putJson(route('stores.update', $id), $payload + ['latitude' => '14', 'longitude' => '200'])->assertUnprocessable()->assertJsonValidationErrors('longitude');

        // Clearing the pin clears how it got there.
        $this->putJson(route('stores.update', $id), $payload)->assertOk();
        $store = DB::table('stores')->where('id', $id)->first();
        $this->assertNull($store->latitude);
        $this->assertNull($store->geo_source);
    }

    public function test_saving_a_store_again_does_not_turn_a_found_pin_into_a_manual_one(): void
    {
        $this->actingAs($this->userWith('view masterlists', 'edit masterlists'));
        $this->pinStore('100', 14.5176, 121.0509, 'address');
        $payload = ['code' => '100', 'name' => 'Taguig Store renamed', 'city' => 'Taguig', 'province' => 'Metro Manila', 'location' => 'MANILA'];

        // The form posts the pin back unchanged (as 7 decimals, the way it reads it from the record).
        $this->putJson(route('stores.update', $this->storeId('100')), $payload + ['latitude' => '14.5176000', 'longitude' => '121.0509000'])->assertOk();
        $this->assertSame('address', DB::table('stores')->where('code', '100')->value('geo_source'));

        // Moved: now it is a person's.
        $this->putJson(route('stores.update', $this->storeId('100')), $payload + ['latitude' => '14.6', 'longitude' => '121.0509'])->assertOk();
        $this->assertSame('manual', DB::table('stores')->where('code', '100')->value('geo_source'));
    }

    public function test_a_depot_takes_a_pin_too_and_only_editors_may_place_it(): void
    {
        $this->actingAs($this->userWith('view masterlists'))
            ->putJson(route('depots.update', $this->depotId), ['name' => 'STA ROSA', 'latitude' => '14.3', 'longitude' => '121.1'])->assertForbidden();

        $this->actingAs($this->userWith('view masterlists', 'edit masterlists'))
            ->putJson(route('depots.update', $this->depotId), ['name' => 'STA ROSA', 'profit_center' => 'BVBNEGDESTA', 'latitude' => '14.3', 'longitude' => '121.1'])->assertOk();

        $this->assertEqualsWithDelta(14.3, (float) DB::table('depots')->where('id', $this->depotId)->value('latitude'), 0.00001);
    }

    public function test_the_store_form_has_a_map_to_place_the_pin_unless_maps_are_off(): void
    {
        $this->actingAs($this->userWith('view masterlists', 'edit masterlists'));

        $this->get(route('stores.index'))->assertOk()->assertSee('data-pin-picker', false)->assertSee(config('maps.style'));
        $this->get(route('truck-types.index'))->assertOk()->assertDontSee('data-pin-picker', false);

        Setting::set(Setting::MAPS_ENABLED, '0');

        // The two boxes stay; only the map goes.
        $this->get(route('stores.index'))->assertOk()->assertDontSee('data-pin-picker', false)->assertSee('name="latitude"', false);
    }

    /* -------- The map of the waiting stops -------- */

    private function waiting(string $code, ?string $remarks = null, ?int $depotId = null): int
    {
        return (int) DB::table('trip_stops')->insertGetId([
            'trip_id' => null, 'store_id' => $this->storeId($code), 'depot_id' => $depotId ?? $this->depotId,
            'delivery_date' => '2026-12-04', 'remarks' => $remarks, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function waitingPins(array $query = []): array
    {
        $html = $this->get(route('trips.unassigned', $query))->assertOk()->getContent();

        if (! preg_match('/data-waiting-map[^>]*data-pins="([^"]*)"/', $html, $found)) {
            return [];
        }

        return json_decode(html_entity_decode($found[1]), true);
    }

    public function test_the_waiting_stops_map_has_one_pin_per_store_with_all_its_stop_ids(): void
    {
        $this->pinStore('100', 14.5176, 121.0509);
        $first = $this->waiting('100', 'Backload: Store closed');
        $second = $this->waiting('100');
        $this->waiting('200');
        $this->actingAs($this->userWith('manage trips'));

        $html = $this->get(route('trips.unassigned'))->assertOk()
            ->assertSee('data-waiting-map', false)
            ->assertSee('data-page-module="waiting-map"', false)
            ->assertSee('1 store is not on the map yet.')
            ->getContent();
        $pins = $this->waitingPins();

        $this->assertStringContainsString('data-stop="' . $first . '"', $html);
        $this->assertCount(1, $pins);
        $this->assertSame('Taguig Store', $pins[0]['name']);
        $this->assertSame([$first, $second], $pins[0]['ids']);
        // One of its stops is a backload, so the pin says so.
        $this->assertTrue($pins[0]['backload']);
        $this->assertSame($this->depotId, $pins[0]['depot']);
        // Only picked fields reach the page: no rate, no remarks, no address.
        $this->assertSame(['name', 'depot', 'lat', 'lng', 'ids', 'backload', 'rough'], array_keys($pins[0]));
    }

    public function test_the_waiting_stops_map_follows_the_filters_of_the_list(): void
    {
        $this->pinStore('100', 14.5176, 121.0509);
        $this->pinStore('200', 14.1, 120.9, 'city');
        $this->waiting('100', 'Backload: Store closed');
        $this->waiting('200');
        $this->actingAs($this->userWith('manage trips'));

        $this->assertCount(2, $this->waitingPins());
        $this->assertSame(['Taguig Store'], array_column($this->waitingPins(['kind' => 'backload']), 'name'));
        $this->assertSame([true], array_column($this->waitingPins(['kind' => 'unassigned']), 'rough'));
    }

    public function test_the_waiting_stops_page_says_so_when_no_store_has_a_pin_and_has_no_map_when_maps_are_off(): void
    {
        $this->waiting('100');
        $this->actingAs($this->userWith('manage trips'));

        $this->get(route('trips.unassigned'))->assertOk()
            ->assertSee('None of the waiting stores is on the map yet.')
            ->assertDontSee('data-waiting-map', false)
            ->assertDontSee('data-page-module="waiting-map"', false);

        $this->pinStore('100', 14.5176, 121.0509);
        Setting::set(Setting::MAPS_ENABLED, '0');

        $this->get(route('trips.unassigned'))->assertOk()
            ->assertDontSee('data-waiting-map', false)
            ->assertDontSee('on the map yet')
            ->assertDontSee('data-page-module="waiting-map"', false);
    }

    public function test_the_waiting_stops_map_needs_the_same_permission_as_the_page(): void
    {
        $this->pinStore('100', 14.5176, 121.0509);
        $this->waiting('100');

        $this->actingAs($this->userWith('view trips'))->get(route('trips.unassigned'))->assertForbidden();
    }
    /* -------- The map of a trip -------- */

    private function tripWithPins(): int
    {
        DB::table('depots')->where('id', $this->depotId)->update(['latitude' => 14.2345678, 'longitude' => 121.3456789]);
        $this->pinStore('100', 14.5176, 121.0509);
        $id = $this->trip(['status' => 'confirmed']);
        $this->stop($id, '100');
        $this->stop($id, '200');

        return $id;
    }

    public function test_the_trip_page_draws_the_stores_and_the_depot_and_says_which_have_no_pin(): void
    {
        $id = $this->tripWithPins();

        $html = $this->actingAs($this->userWith('view trips'))->get(route('trips.show', $id))->assertOk()
            ->assertSee('data-trip-map', false)
            ->assertSee('1 store is not on the map yet.')
            ->getContent();

        preg_match('/data-pins="([^"]*)"/', $html, $found);
        $pins = json_decode(html_entity_decode($found[1]), true);

        $this->assertCount(1, $pins['stops']);
        $this->assertSame(1, $pins['stops'][0]['n']);
        $this->assertSame('Taguig Store', $pins['stops'][0]['name']);
        $this->assertSame('STA ROSA', $pins['depot']['name']);
        $this->assertSame(1, $pins['missing']);
        // The module is started by its marker.
        $this->assertStringContainsString('data-page-module="trip-map"', $html);
    }

    public function test_a_trip_page_has_no_map_when_maps_are_off(): void
    {
        $id = $this->tripWithPins();
        Setting::set(Setting::MAPS_ENABLED, '0');

        $this->actingAs($this->userWith('view trips'))->get(route('trips.show', $id))->assertOk()
            ->assertDontSee('data-trip-map', false)->assertDontSee('data-page-module="trip-map"', false);
    }

    public function test_a_trip_whose_stores_have_no_pin_says_so_instead_of_drawing_an_empty_map(): void
    {
        $id = $this->trip(['status' => 'confirmed']);
        $this->stop($id, '100');

        $this->actingAs($this->userWith('view trips'))->get(route('trips.show', $id))->assertOk()
            ->assertSee('None of the stores of this trip is on the map yet.')
            ->assertDontSee('data-trip-map', false);
    }

    public function test_the_trip_map_calls_the_depot_the_starting_point_and_says_when_it_has_no_pin(): void
    {
        $id = $this->tripWithPins();

        $this->actingAs($this->userWith('view trips'))->get(route('trips.show', $id))->assertOk()
            ->assertSee('Starting point (depot)')
            ->assertDontSee('The starting point (the depot) is not on the map yet.');

        DB::table('depots')->where('id', $this->depotId)->update(['latitude' => null, 'longitude' => null]);

        // Someone who can edit Master Data gets the link to place it.
        $this->actingAs($this->userWith('view trips', 'edit masterlists'))->get(route('trips.show', $id))->assertOk()
            ->assertSee('The starting point (the depot) is not on the map yet.')
            ->assertSee(route('depots.index'), false);

        // With no store pinned either, the note still shows instead of nothing.
        $bare = $this->trip(['status' => 'confirmed']);
        $this->stop($bare, '200');
        $this->actingAs($this->userWith('view trips'))->get(route('trips.show', $bare))->assertOk()
            ->assertSee('None of the stores of this trip is on the map yet.')
            ->assertSee('The starting point (the depot) is not on the map yet.');
    }

    public function test_the_tracking_link_never_mentions_the_depot_pin(): void
    {
        $id = $this->tripWithPins();
        DB::table('depots')->where('id', $this->depotId)->update(['latitude' => null, 'longitude' => null]);
        DB::table('trips')->where('id', $id)->update(['share_token' => str_repeat('s', 40), 'status' => 'dispatched']);

        $html = $this->get(route('track.show', str_repeat('s', 40)))->assertOk()
            ->assertDontSee('The starting point (the depot) is not on the map yet.')
            ->getContent();

        preg_match('/data-pins="([^"]*)"/', $html, $found);
        $this->assertFalse(json_decode(html_entity_decode($found[1]), true)['depotMissing']);
    }

    public function test_a_trucker_sees_the_map_of_their_own_trip_only(): void
    {
        $id = $this->tripWithPins();
        $trucker = $this->userWith('confirm trips');
        $trucker->forceFill(['trucker_id' => $this->truckerId])->save();

        $this->actingAs($trucker)->get(route('trips.show', $id))->assertOk()->assertSee('data-trip-map', false);

        $other = $this->userWith('confirm trips');
        $other->forceFill(['trucker_id' => DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Co'])])->save();
        $this->actingAs($other)->get(route('trips.show', $id))->assertNotFound();
    }

    // The image viewer opens on a click inside ANY element with a data-zoom attribute, so a map must not use that
    // name for its zoom level (a click on the map then opened an empty viewer).
    public function test_a_map_never_carries_the_attribute_the_image_viewer_listens_for(): void
    {
        $id = $this->tripWithPins();
        $this->actingAs($this->userWith('view trips', 'view masterlists', 'edit masterlists'));

        $trip = $this->get(route('trips.show', $id))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<div data-trip-map[^>]*data-map-zoom=/', $trip);
        $this->assertDoesNotMatchRegularExpression('/<div data-trip-map[^>]*data-zoom/', $trip);

        $form = $this->get(route('stores.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<div data-pin-picker[^>]*data-map-zoom=/', $form);
        $this->assertDoesNotMatchRegularExpression('/<div data-pin-picker[^>]*data-zoom/', $form);
    }

    /* -------- The tracking link -------- */

    public function test_the_tracking_link_shows_store_pins_but_never_the_depot(): void
    {
        $id = $this->tripWithPins();
        DB::table('trips')->where('id', $id)->update(['share_token' => str_repeat('m', 40), 'status' => 'dispatched']);

        $html = $this->get(route('track.show', str_repeat('m', 40)))->assertOk()
            ->assertSee('data-trip-map', false)
            ->assertSee('Stores (')
            ->getContent();

        preg_match('/data-pins="([^"]*)"/', $html, $found);
        $pins = json_decode(html_entity_decode($found[1]), true);

        $this->assertNull($pins['depot']);
        $this->assertSame(['n', 'name', 'lat', 'lng', 'result', 'rough'], array_keys($pins['stops'][0]));
        // Nothing else of the depot reaches a stranger.
        $this->assertStringNotContainsString('14.234', $html);
        $this->assertStringNotContainsString('121.345', $html);
        $this->assertStringNotContainsString('profit_center', $html);
    }

    public function test_the_tracking_link_has_no_map_when_either_switch_is_off_or_the_trip_is_cancelled(): void
    {
        $id = $this->tripWithPins();
        DB::table('trips')->where('id', $id)->update(['share_token' => str_repeat('n', 40), 'status' => 'dispatched']);
        $url = route('track.show', str_repeat('n', 40));

        Setting::set(Setting::MAPS_PUBLIC_TRACKING, '0');
        $this->get($url)->assertOk()->assertDontSee('data-trip-map', false);

        Setting::set(Setting::MAPS_PUBLIC_TRACKING, '1');
        Setting::set(Setting::MAPS_ENABLED, '0');
        $this->get($url)->assertOk()->assertDontSee('data-trip-map', false);

        Setting::set(Setting::MAPS_ENABLED, '1');
        DB::table('trips')->where('id', $id)->update(['status' => 'cancelled']);
        $this->get($url)->assertOk()->assertDontSee('data-trip-map', false);
    }

    public function test_a_store_name_with_quotes_cannot_break_out_of_the_map_data(): void
    {
        DB::table('stores')->where('code', '100')->update(['name' => 'Joe"s <b>Store</b> & Sons']);
        $this->pinStore('100', 14.5, 121.0);
        $id = $this->trip(['status' => 'confirmed', 'share_token' => str_repeat('q', 40)]);
        $this->stop($id, '100');

        $html = $this->get(route('track.show', str_repeat('q', 40)))->assertOk()->getContent();

        preg_match('/data-pins="([^"]*)"/', $html, $found);
        $this->assertSame('Joe"s <b>Store</b> & Sons', json_decode(html_entity_decode($found[1]), true)['stops'][0]['name']);
        $this->assertStringNotContainsString('data-pins="{"stops"', $html);
    }

    /* -------- MapPins -------- */

    public function test_a_rough_pin_and_a_zero_pin_are_told_apart(): void
    {
        $trip = (object) ['depot_name' => 'D', 'depot_latitude' => null, 'depot_longitude' => null];
        $stops = collect([
            (object) ['store_name' => 'A', 'latitude' => '14.1', 'longitude' => '121.1', 'result' => null, 'geo_source' => 'city'],
            (object) ['store_name' => 'B', 'latitude' => '0', 'longitude' => '0', 'result' => null, 'geo_source' => null],
            (object) ['store_name' => 'C', 'latitude' => null, 'longitude' => null, 'result' => 'served', 'geo_source' => null],
        ]);

        $pins = MapPins::forTrip($trip, $stops, true);

        $this->assertCount(1, $pins['stops']);
        $this->assertTrue($pins['stops'][0]['rough']);
        $this->assertSame(2, $pins['missing']);
        $this->assertNull($pins['depot']);
    }

    /* -------- The Map pin filter of the lists -------- */

    private function storeFeed(array $filter): array
    {
        $this->actingAs($this->userWith('view masterlists'));

        return $this->getJson(route('stores.index', ['draw' => 1, 'start' => 0, 'length' => 50, 'filter' => $filter]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json();
    }

    private function pinnedStores(): void
    {
        DB::table('stores')->insert([
            ['code' => '300', 'name' => 'City Store', 'latitude' => 14.1, 'longitude' => 121.0, 'geo_source' => 'city'],
            ['code' => '400', 'name' => 'Address Store', 'latitude' => 14.2, 'longitude' => 121.1, 'geo_source' => 'address'],
            ['code' => '500', 'name' => 'Half Store', 'latitude' => 14.3, 'longitude' => null, 'geo_source' => null],
        ]);
        $this->pinStore('100', 14.5176, 121.0509);
    }

    public function test_the_stores_list_filters_by_how_the_pin_got_there(): void
    {
        $this->pinnedStores();
        $codes = fn (string $choice) => collect($this->storeFeed(['pin' => $choice])['data'])->pluck('code')->sort()->values()->all();

        // 200 has nothing, 500 has only half a pin: neither can be drawn.
        $this->assertSame(['200', '500'], $codes('none'));
        $this->assertSame(['100'], $codes('manual'));
        $this->assertSame(['300'], $codes('city'));
        $this->assertSame(['400'], $codes('address'));

        // No choice, or one that is not offered, is not a filter that hides everything by mistake or reaches the query.
        $this->assertCount(5, $this->storeFeed([])['data']);
        $this->assertCount(5, $this->storeFeed(['pin' => 'DROP TABLE stores'])['data']);
        $this->assertCount(5, $this->storeFeed(['pin' => ['none']])['data']);
        $this->assertSame(2, $this->storeFeed(['pin' => 'none'])['recordsFiltered']);
    }

    public function test_the_filter_and_the_count_are_on_the_page_of_a_list_with_pins_only(): void
    {
        $this->pinnedStores();
        $this->actingAs($this->userWith('view masterlists'));

        $this->get(route('stores.index'))->assertOk()
            ->assertSee('data-filter="pin"', false)
            ->assertSee('No pin')
            ->assertSee('Found from the address')
            ->assertSee('2 of 5 have no map pin yet.');

        // A depot is only ever placed by hand: no "found from the address".
        $this->get(route('depots.index'))->assertOk()
            ->assertSee('data-filter="pin"', false)
            ->assertDontSee('Found from the address');

        $this->get(route('truck-types.index'))->assertOk()->assertDontSee('data-filter="pin"', false)->assertDontSee('have no map pin');

        // Nothing is missing: no line.
        DB::table('stores')->update(['latitude' => 14.0, 'longitude' => 121.0]);
        $this->get(route('stores.index'))->assertOk()->assertDontSee('have no map pin');
    }

    public function test_the_depot_list_filters_too(): void
    {
        DB::table('depots')->insert(['name' => 'PINNED DEPOT', 'latitude' => 14.0, 'longitude' => 121.0, 'geo_source' => 'manual']);
        $this->actingAs($this->userWith('view masterlists'));

        $names = fn (string $choice) => collect($this->getJson(route('depots.index', ['filter' => ['pin' => $choice]]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data'))->pluck('name')->all();

        $this->assertSame(['PINNED DEPOT'], $names('manual'));
        $this->assertNotContains('PINNED DEPOT', $names('none'));
        $this->assertContains('STA ROSA', $names('none'));
        // The geocoder does not fill depots, so "city" is not a choice there: it is ignored, not an empty list.
        $this->assertContains('STA ROSA', $names('city'));
    }

    /* -------- truckrbill:geocode -------- */

    private function nominatim(array $answers): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => function ($request) use ($answers) {
            foreach ($answers as $needle => $place) {
                if (str_contains(urldecode($request->url()), $needle)) {
                    return Http::response($place === null ? [] : [['lat' => (string) $place[0], 'lon' => (string) $place[1]]]);
                }
            }

            return Http::response([]);
        }]);
    }

    public function test_the_geocoder_pins_from_the_address_and_falls_back_to_the_city(): void
    {
        DB::table('stores')->where('code', '100')->update(['address' => '1 Bonifacio High Street']);
        $this->nominatim(['1 Bonifacio' => [14.5501, 121.0501], 'Tagaytay City' => [14.1, 120.96]]);

        $this->artisan('truckrbill:geocode')->assertSuccessful();

        $one = DB::table('stores')->where('code', '100')->first();
        $this->assertSame('address', $one->geo_source);
        $this->assertEqualsWithDelta(14.5501, (float) $one->latitude, 0.00001);

        // No address on file: only the city could be asked, so the pin is approximate.
        $two = DB::table('stores')->where('code', '200')->first();
        $this->assertSame('city', $two->geo_source);
        $this->assertNotNull($two->geo_tried_at);

        // The question carries the country and an identifying user agent, and nothing about a person.
        Http::assertSent(fn ($request) => $request['countrycodes'] === 'ph' && str_contains($request->header('User-Agent')[0], 'geocoder'));
    }

    public function test_the_geocoder_never_touches_a_pin_a_person_placed_and_does_not_ask_twice(): void
    {
        $this->pinStore('100', 10.0, 120.0);
        $this->nominatim(['Tagaytay' => null]);

        $this->artisan('truckrbill:geocode')->assertSuccessful();

        $this->assertEqualsWithDelta(10.0, (float) DB::table('stores')->where('code', '100')->value('latitude'), 0.00001);
        $this->assertNull(DB::table('stores')->where('code', '200')->value('latitude'));
        $this->assertNotNull(DB::table('stores')->where('code', '200')->value('geo_tried_at'));

        // The second run has nothing to ask, until --retry.
        $asked = count(Http::recorded());
        $this->artisan('truckrbill:geocode')->expectsOutputToContain('already has a pin')->assertSuccessful();
        $this->assertCount($asked, Http::recorded());

        // (A fake already stands, so the answer of the retry is what the first one gave: change it by reading again.)
        $this->artisan('truckrbill:geocode --retry')->assertSuccessful();
        $this->assertGreaterThan($asked, count(Http::recorded()));
    }

    public function test_a_dry_run_saves_nothing(): void
    {
        $this->nominatim(['Taguig' => [14.5, 121.0], 'Tagaytay' => [14.1, 120.96]]);
        $this->artisan('truckrbill:geocode --dry-run')->assertSuccessful();
        $this->assertSame(0, DB::table('stores')->whereNotNull('latitude')->count());
        $this->assertSame(0, DB::table('stores')->whereNotNull('geo_tried_at')->count());
    }

    public function test_an_outage_stops_the_run_without_marking_stores_as_tried(): void
    {
        DB::table('stores')->insert([
            ['code' => '300', 'name' => 'Third', 'city' => 'Pasig'], ['code' => '400', 'name' => 'Fourth', 'city' => 'Makati'],
        ]);
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response('busy', 503)]);

        $this->artisan('truckrbill:geocode')->assertFailed();
        $this->assertSame(0, DB::table('stores')->whereNotNull('geo_tried_at')->count());
    }
}
