<?php

namespace Tests\Feature;

use App\Models\DriverPass;
use App\Models\Setting;
use App\Models\TripPosition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// Live position: the switches in System Configuration -> Maps, the driver's phone reporting where the truck is
// and pressing "I arrived", and who sees the truck (staff, the trip's company, strangers on the tracking link).
class LivePositionTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    private string $token = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMN';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->makeTruckingData();
        Carbon::setTestNow('2026-12-18 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /* -------- helpers -------- */

    private function on(array $more = []): void
    {
        foreach (['live' => Setting::MAPS_LIVE, 'arrived' => Setting::MAPS_ARRIVED, 'started' => Setting::MAPS_STARTED] as $name => $key) {
            Setting::set($key, (string) ($more[$name] ?? '1'));
        }

        foreach (['audience' => Setting::MAPS_LIVE_AUDIENCE, 'public' => Setting::MAPS_LIVE_PUBLIC, 'keep' => Setting::MAPS_LIVE_KEEP_DAYS, 'interval' => Setting::MAPS_LIVE_INTERVAL] as $name => $key) {
            if (isset($more[$name])) {
                Setting::set($key, (string) $more[$name]);
            }
        }
    }

    private function driver(?int $company = null): int
    {
        return (int) DB::table('drivers')->insertGetId([
            'code' => 'TST-D' . random_int(1000, 9999), 'trucker_id' => $company ?? $this->truckerId, 'name' => 'Juan Cruz', 'role' => 'Driver',
        ]);
    }

    // A driver of the sample company whose phone is signed in (the cookie is kept for the next requests).
    private function signedIn(): int
    {
        $driver = $this->driver();
        DB::table('driver_links')->insert(['trucker_id' => $this->truckerId, 'token' => $this->token, 'created_at' => now(), 'updated_at' => now()]);
        DriverPass::setPin($driver, '482916');

        $cookie = $this->post(route('driver.sign-in', $this->token), ['driver' => $driver, 'pin' => '482916'])->getCookie(DriverPass::COOKIE);
        $this->withCookie(DriverPass::COOKIE, $cookie->getValue());

        return $driver;
    }

    private function road(int $driver, array $more = []): int
    {
        return $this->trip($more + ['status' => 'dispatched', 'driver_id' => $driver, 'delivery_date' => '2026-12-18']);
    }

    private function stop(int $tripId, string $code = '100'): int
    {
        return (int) DB::table('trip_stops')->insertGetId([
            'trip_id' => $tripId, 'store_id' => (int) DB::table('stores')->where('code', $code)->value('id'), 'depot_id' => $this->depotId,
            'delivery_date' => '2026-12-18', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function point(int $tripId, float $lat, float $lng, $at = null): void
    {
        DB::table('trip_positions')->insert(['trip_id' => $tripId, 'latitude' => $lat, 'longitude' => $lng, 'recorded_at' => $at ?? now()]);
    }

    private function send(int $tripId, array $body = ['latitude' => 14.5995, 'longitude' => 120.9842, 'accuracy' => 12.4])
    {
        // A JSON request carries the phone's cookie only with credentials, like the page's own fetch does.
        return $this->withCredentials()->postJson(route('driver.position', $tripId), $body);
    }

    private function pinsOf(string $html): array
    {
        preg_match('/data-pins="([^"]*)"/', $html, $found);

        return json_decode(html_entity_decode($found[1]), true);
    }

    private function trucker(): \App\Models\User
    {
        $user = $this->userWith('confirm trips');
        DB::table('users')->where('id', $user->id)->update(['trucker_id' => $this->truckerId]);

        return $user->fresh();
    }

    /* -------- The settings -------- */

    public function test_everything_is_off_until_an_admin_turns_it_on(): void
    {
        $live = Setting::live();

        $this->assertFalse($live['enabled']);
        $this->assertFalse($live['public']);
        $this->assertFalse($live['arrived']);
        $this->assertFalse($live['started']);
        $this->assertSame(60, $live['interval']);
        $this->assertSame('staff', $live['audience']);
        $this->assertSame(7, $live['keep']);
    }

    public function test_it_is_off_when_the_maps_are_off(): void
    {
        $this->on();
        $this->assertTrue(Setting::live()['enabled']);

        Setting::set(Setting::MAPS_ENABLED, '0');

        $this->assertFalse(Setting::live()['enabled']);
        $this->assertFalse(Setting::live()['arrived']);
    }

    public function test_a_bad_saved_value_reads_as_its_default(): void
    {
        $this->on(['interval' => 'soon', 'keep' => 'forever', 'audience' => 'everyone']);

        $live = Setting::live();
        $this->assertSame(60, $live['interval']);
        $this->assertSame(7, $live['keep']);
        $this->assertSame('staff', $live['audience']);

        $this->on(['interval' => 5, 'keep' => 500]);
        $this->assertSame(30, Setting::live()['interval']);
        $this->assertSame(90, Setting::live()['keep']);
    }

    public function test_the_settings_save_the_live_position_options(): void
    {
        $this->actingAs($this->userWith('view settings', 'edit settings'))->putJson(route('settings.update'), [
            'maps_live' => 1, 'maps_arrived' => 1, 'maps_started' => 1, 'maps_live_public' => 1,
            'maps_live_interval' => 45, 'maps_live_audience' => 'company', 'maps_live_keep_days' => 0,
        ])->assertOk();

        $this->assertSame(['enabled' => true, 'interval' => 45, 'audience' => 'company', 'public' => true, 'keep' => 0, 'arrived' => true, 'started' => true], Setting::live());

        $this->putJson(route('settings.update'), ['maps_live' => 0, 'maps_arrived' => 0, 'maps_live_public' => 0])->assertOk();
        $this->assertFalse(Setting::live()['enabled']);
        $this->assertFalse(Setting::live()['arrived']);
    }

    public function test_the_live_position_options_are_checked(): void
    {
        $this->actingAs($this->userWith('view settings', 'edit settings'));

        $this->putJson(route('settings.update'), ['maps_live_interval' => 5])->assertUnprocessable()->assertJsonValidationErrors('maps_live_interval');
        $this->putJson(route('settings.update'), ['maps_live_interval' => 'often'])->assertUnprocessable()->assertJsonValidationErrors('maps_live_interval');
        $this->putJson(route('settings.update'), ['maps_live_audience' => 'everyone'])->assertUnprocessable()->assertJsonValidationErrors('maps_live_audience');
        $this->putJson(route('settings.update'), ['maps_live_keep_days' => 400])->assertUnprocessable()->assertJsonValidationErrors('maps_live_keep_days');
        $this->putJson(route('settings.update'), ['maps_live_keep_days' => -1])->assertUnprocessable()->assertJsonValidationErrors('maps_live_keep_days');
    }

    public function test_only_those_who_may_edit_settings_change_them(): void
    {
        $this->actingAs($this->userWith('view settings'))->putJson(route('settings.update'), ['maps_live' => 1])->assertForbidden();

        $this->assertFalse(Setting::live()['enabled']);
    }

    public function test_the_settings_page_has_the_live_position_fields(): void
    {
        $this->actingAs($this->userWith('view settings', 'edit settings'))->get(route('settings.index'))->assertOk()
            ->assertSee('name="maps_live"', false)
            ->assertSee('name="maps_live_interval"', false)
            ->assertSee('name="maps_live_audience"', false)
            ->assertSee('name="maps_live_public"', false)
            ->assertSee('name="maps_live_keep_days"', false)
            ->assertSee('name="maps_arrived"', false)->assertSee('name="maps_started"', false);
    }

    /* -------- The driver's phone: position -------- */

    public function test_a_driver_reports_the_place_of_their_trip_on_the_road(): void
    {
        $this->on();
        $driver = $this->signedIn();
        $trip = $this->road($driver);

        $this->send($trip)->assertOk()->assertJson(['status' => 'success', 'saved' => true, 'every' => 60]);

        $row = DB::table('trip_positions')->first();
        $this->assertSame($trip, (int) $row->trip_id);
        $this->assertSame($driver, (int) $row->driver_id);
        $this->assertEqualsWithDelta(14.5995, (float) $row->latitude, 0.0000001);
        $this->assertSame(12, (int) $row->accuracy);
    }

    public function test_nothing_is_accepted_while_it_is_off(): void
    {
        $driver = $this->signedIn();
        $trip = $this->road($driver);

        $this->send($trip)->assertForbidden()->assertJson(['stop' => true]);
        $this->assertSame(0, DB::table('trip_positions')->count());

        // Maps off is off too, whatever the live switch says.
        $this->on();
        Setting::set(Setting::MAPS_ENABLED, '0');
        $this->send($trip)->assertForbidden();
        $this->assertSame(0, DB::table('trip_positions')->count());
    }

    public function test_a_phone_that_is_not_signed_in_is_refused(): void
    {
        $this->on();
        $trip = $this->road($this->driver());

        $this->send($trip)->assertUnauthorized()->assertJson(['stop' => true]);
        $this->assertSame(0, DB::table('trip_positions')->count());
    }

    public function test_only_the_drivers_own_trip_on_the_road_takes_a_position(): void
    {
        $this->on();
        $me = $this->signedIn();
        $other = $this->driver();

        $this->send($this->road($other))->assertStatus(409)->assertJson(['stop' => true]);
        $this->send($this->road($me, ['status' => 'confirmed']))->assertStatus(409);
        $this->send($this->road($me, ['status' => 'closed']))->assertStatus(409);
        $this->send($this->road($me, ['status' => 'cancelled']))->assertStatus(409);
        $this->send(999999)->assertStatus(409);

        $this->assertSame(0, DB::table('trip_positions')->count());
    }

    public function test_a_position_that_cannot_be_read_is_refused_and_the_phone_keeps_trying(): void
    {
        $this->on();
        $trip = $this->road($this->signedIn());

        foreach ([
            ['latitude' => 'north', 'longitude' => 121],
            ['latitude' => 95, 'longitude' => 121],
            ['latitude' => 14.5, 'longitude' => 200],
            ['latitude' => 14.5],
            ['latitude' => 0, 'longitude' => 0],
        ] as $body) {
            $this->send($trip, $body)->assertUnprocessable()->assertJson(['stop' => false]);
        }

        $this->assertSame(0, DB::table('trip_positions')->count());
    }

    public function test_a_point_that_comes_too_soon_is_ignored(): void
    {
        $this->on(['interval' => 60]);
        $trip = $this->road($this->signedIn());

        $this->send($trip)->assertJson(['saved' => true]);
        Carbon::setTestNow(now()->addSeconds(10));
        $this->send($trip)->assertOk()->assertJson(['saved' => false]);
        Carbon::setTestNow(now()->addSeconds(40));
        $this->send($trip)->assertOk()->assertJson(['saved' => true]);

        $this->assertSame(2, DB::table('trip_positions')->count());
    }

    public function test_with_no_trail_kept_only_the_latest_point_stays(): void
    {
        $this->on(['keep' => 0, 'interval' => 30]);
        $trip = $this->road($this->signedIn());

        foreach ([14.5, 14.6, 14.7] as $lat) {
            $this->send($trip, ['latitude' => $lat, 'longitude' => 121.0]);
            Carbon::setTestNow(now()->addMinutes(2));
        }

        $this->assertSame(1, DB::table('trip_positions')->count());
        $this->assertEqualsWithDelta(14.7, (float) DB::table('trip_positions')->value('latitude'), 0.0000001);
    }

    /* -------- The driver's page -------- */

    public function test_the_driver_page_has_start_driving_only_for_a_trip_on_the_road_while_it_is_on(): void
    {
        $driver = $this->signedIn();
        $this->road($driver);
        $this->road($driver, ['status' => 'confirmed', 'delivery_date' => '2026-12-19']);

        $this->get(route('driver.trips'))->assertOk()->assertDontSee('data-live-start', false)->assertSee('http-equiv="refresh"', false);

        $this->on();
        $html = $this->get(route('driver.trips'))->assertOk()
            ->assertSee('Start driving')
            ->assertSee('data-page-module="driver-live"', false)
            ->assertDontSee('http-equiv="refresh"', false)
            ->getContent();

        // One button: the trip that is not on the road has none.
        $this->assertSame(1, substr_count($html, 'data-live-start='));
        // A driver never sees a rate.
        $this->assertStringNotContainsString('3,850', $html);
    }

    public function test_i_arrived_is_on_a_stop_of_a_trip_on_the_road_only_while_it_is_on(): void
    {
        $driver = $this->signedIn();
        $this->stop($this->road($driver));

        $this->get(route('driver.trips'))->assertDontSee('I arrived');

        // With the Start trip button off the stores are the only steps, so I arrived is there at once.
        $this->on(['live' => '0', 'started' => '0']);
        $this->get(route('driver.trips'))->assertSee('I arrived')->assertDontSee('data-live-start', false);
    }

    /* -------- The driver's phone: I arrived -------- */

    public function test_a_driver_marks_arriving_at_a_store_with_the_place(): void
    {
        $this->on();
        $driver = $this->signedIn();
        $stop = $this->stop($this->road($driver));

        $this->post(route('driver.arrived', $stop), ['latitude' => '14.5995', 'longitude' => '120.9842'])->assertRedirect(route('driver.trips'))
            ->assertSessionHas('driver_celebrate', 'driver-arrived');

        $row = DB::table('trip_stops')->find($stop);
        $this->assertNotNull($row->arrived_at);
        $this->assertEqualsWithDelta(14.5995, (float) $row->arrived_latitude, 0.0000001);

        // The page then says so, instead of offering the button again.
        // The page that follows plays the shared effect once (its marker), and a reload does not repeat it.
        $this->get(route('driver.trips'))->assertSee('You arrived at 9:00 AM')->assertDontSee('I arrived')->assertSee('data-celebrate="driver-arrived"', false);
        $this->get(route('driver.trips'))->assertDontSee('data-celebrate', false);
    }

    public function test_arriving_works_without_a_place_and_the_first_press_stands(): void
    {
        $this->on();
        $stop = $this->stop($this->road($this->signedIn()));

        $this->post(route('driver.arrived', $stop), [])->assertRedirect();
        $first = DB::table('trip_stops')->find($stop)->arrived_at;
        $this->assertNotNull($first);
        $this->assertNull(DB::table('trip_stops')->find($stop)->arrived_latitude);

        Carbon::setTestNow(now()->addMinutes(5));
        $this->post(route('driver.arrived', $stop), ['latitude' => 14.5, 'longitude' => 121.0]);

        $this->assertSame($first, DB::table('trip_stops')->find($stop)->arrived_at);
        $this->assertNull(DB::table('trip_stops')->find($stop)->arrived_latitude);
    }

    public function test_a_place_that_makes_no_sense_is_dropped_but_the_time_is_kept(): void
    {
        $this->on();
        $stop = $this->stop($this->road($this->signedIn()));

        $this->post(route('driver.arrived', $stop), ['latitude' => 'x', 'longitude' => '999']);

        $row = DB::table('trip_stops')->find($stop);
        $this->assertNotNull($row->arrived_at);
        $this->assertNull($row->arrived_latitude);
    }

    public function test_arriving_is_refused_for_what_is_not_the_drivers_or_not_open(): void
    {
        $this->on();
        $me = $this->signedIn();
        $theirs = $this->stop($this->road($this->driver()));
        $notOut = $this->stop($this->road($me, ['status' => 'confirmed']));
        $done = $this->stop($this->road($me));
        DB::table('trip_stops')->where('id', $done)->update(['result' => 'served']);

        foreach ([$theirs, $notOut, $done] as $stop) {
            $this->post(route('driver.arrived', $stop), [])->assertRedirect()->assertSessionMissing('driver_celebrate');
            $this->assertNull(DB::table('trip_stops')->find($stop)->arrived_at);
        }
    }

    /* -------- The driver's phone: Start trip -------- */

    public function test_a_driver_starts_the_trip_and_the_time_and_place_are_kept_and_shown_to_staff(): void
    {
        $this->on();
        $driver = $this->signedIn();
        $trip = $this->road($driver);

        $this->get(route('driver.trips'))->assertSee('Start trip');
        $this->post(route('driver.started', $trip), ['latitude' => '14.5995', 'longitude' => '120.9842'])->assertRedirect(route('driver.trips'))
            ->assertSessionHas('driver_celebrate', 'driver-started');

        $row = DB::table('trips')->find($trip);
        $this->assertSame('2026-12-18 09:00:00', (string) $row->started_at);
        $this->assertEqualsWithDelta(14.5995, (float) $row->started_latitude, 0.0000001);

        // The driver is told, and the button is gone. Never the place itself.
        $this->get(route('driver.trips'))->assertSee('You started at 9:00 AM')->assertDontSee('Start trip')->assertDontSee('14.5995');

        // Staff see it on the trip page, with a link to the place.
        $this->actingAs($this->userWith('view trips'))->get(route('trips.show', $trip))
            ->assertOk()->assertSee('Driver started the trip Dec 18, 9:00 AM')->assertSee('14.5995,120.9842', false);
    }

    public function test_the_trip_goes_step_by_step_start_then_each_store_in_order(): void
    {
        $this->on(['live' => '0']);
        $trip = $this->road($this->signedIn());
        $first = $this->stop($trip, '100');
        $second = $this->stop($trip, '200');

        // Step 1: only Start trip (floating at the bottom, with its question). No store has a button yet.
        $page = $this->get(route('driver.trips'))->assertOk();
        $page->assertSee('Step 1 of 3')->assertSee('Start the trip when the truck leaves.')->assertSee('data-driver-bar', false)
            ->assertSee('Start this trip?')->assertDontSee('I arrived')->assertDontSee('Open in Maps');
        // One Start trip form for the trip, the one at the bottom.
        $this->assertSame(1, substr_count($page->getContent(), 'action="' . route('driver.started', $trip) . '"'));

        // Step 2: started. The first store is next; the second waits and has no buttons.
        $this->post(route('driver.started', $trip), [])->assertRedirect();
        $page = $this->get(route('driver.trips'))->assertOk();
        $page->assertSee('Step 2 of 3')->assertSee('Go to Taguig Store, then press I arrived.')->assertSee('Your next stop')
            ->assertDontSee('data-driver-bar', false)->assertSee(route('driver.arrived', $first), false)->assertDontSee(route('driver.arrived', $second), false);
        $this->assertSame(1, substr_count($page->getContent(), 'Open in Maps'));

        // Step 3: the first store is done, the second is next.
        $this->post(route('driver.arrived', $first), [])->assertRedirect();
        $this->get(route('driver.trips'))->assertSee('Step 3 of 3')->assertSee('Go to Tagaytay Store, then press I arrived.')
            ->assertSee(route('driver.arrived', $second), false)->assertDontSee(route('driver.arrived', $first), false);

        // Every step done.
        $this->post(route('driver.arrived', $second), [])->assertRedirect();
        $this->get(route('driver.trips'))->assertSee('All steps done')->assertSee('You have reached every store.');
    }

    public function test_start_trip_also_starts_sharing_only_when_live_position_is_on(): void
    {
        $this->on();
        $trip = $this->road($this->signedIn());

        // The press is the consent: the form says so in words and names the trip the script may start sharing for.
        $this->get(route('driver.trips'))->assertSee('data-share-trip="' . $trip . '"', false)->assertSee('Your location is then shared with dispatch');

        $this->on(['live' => '0']);
        $this->get(route('driver.trips'))->assertSee('Start trip')->assertDontSee('data-share-trip', false)->assertDontSee('Your location is then shared');
    }

    public function test_starting_works_without_a_place_and_the_first_press_stands(): void
    {
        $this->on();
        $trip = $this->road($this->signedIn());

        $this->post(route('driver.started', $trip), ['latitude' => 'x', 'longitude' => '999'])->assertRedirect();
        $first = DB::table('trips')->find($trip)->started_at;
        $this->assertNotNull($first);
        $this->assertNull(DB::table('trips')->find($trip)->started_latitude);

        Carbon::setTestNow(now()->addMinutes(5));
        $this->post(route('driver.started', $trip), ['latitude' => 14.5, 'longitude' => 121.0]);

        $this->assertSame($first, DB::table('trips')->find($trip)->started_at);
        $this->assertNull(DB::table('trips')->find($trip)->started_latitude);
    }

    public function test_starting_is_refused_for_what_is_not_the_drivers_or_not_on_the_road(): void
    {
        $this->on();
        $me = $this->signedIn();
        $theirs = $this->road($this->driver());
        $notOut = $this->road($me, ['status' => 'confirmed']);
        $done = $this->road($me, ['status' => 'closed']);

        foreach ([$theirs, $notOut, $done] as $trip) {
            $this->post(route('driver.started', $trip), [])->assertRedirect();
            $this->assertNull(DB::table('trips')->find($trip)->started_at);
        }

        // A phone that is not signed in gets nothing either.
        $this->defaultCookies = [];
        $this->post(route('driver.started', $theirs), [])->assertUnauthorized();
    }

    public function test_the_start_button_is_off_until_an_admin_turns_it_on_and_with_maps(): void
    {
        $this->on(['started' => '0']);
        $trip = $this->road($this->signedIn());

        $this->get(route('driver.trips'))->assertDontSee('Start trip');
        $this->post(route('driver.started', $trip), [])->assertRedirect(route('driver.trips'))->assertSessionHas('driver_notice');
        $this->assertNull(DB::table('trips')->find($trip)->started_at);

        // Maps off means off, whatever the switch says.
        $this->on();
        Setting::set(Setting::MAPS_ENABLED, '0');
        $this->assertFalse(Setting::live()['started']);
    }

    public function test_the_start_of_a_trip_is_not_on_the_tracking_link(): void
    {
        $this->on();
        $trip = $this->road($this->signedIn(), ['share_token' => str_repeat('a', 40)]);
        DB::table('trips')->where('id', $trip)->update(['started_at' => now(), 'started_latitude' => 14.5995, 'started_longitude' => 120.9842]);

        $this->get(route('track.show', str_repeat('a', 40)))->assertOk()->assertDontSee('14.5995')->assertDontSee('started the trip');
    }

    public function test_arriving_does_nothing_while_the_button_is_off(): void
    {
        $this->on(['arrived' => '0']);
        $stop = $this->stop($this->road($this->signedIn()));

        $this->post(route('driver.arrived', $stop), [])->assertRedirect(route('driver.trips'))->assertSessionHas('driver_notice');
        $this->assertNull(DB::table('trip_stops')->find($stop)->arrived_at);
    }

    public function test_a_phone_that_is_not_signed_in_cannot_mark_arriving(): void
    {
        $this->on();
        $stop = $this->stop($this->road($this->driver()));

        $this->post(route('driver.arrived', $stop), [])->assertUnauthorized();
        $this->assertNull(DB::table('trip_stops')->find($stop)->arrived_at);
    }

    /* -------- Who sees the truck: staff and the trip's company -------- */

    public function test_staff_see_the_truck_and_its_route_on_the_trip_page(): void
    {
        $this->on();
        $trip = $this->road($this->driver());
        $this->stop($trip);
        DB::table('stores')->where('code', '100')->update(['latitude' => 14.5, 'longitude' => 121.0]);
        $this->point($trip, 14.40, 121.00, now()->subMinutes(10));
        $this->point($trip, 14.45, 121.02, now()->subMinute());

        $html = $this->actingAs($this->userWith('view trips'))->get(route('trips.show', $trip))->assertOk()
            ->assertSee('data-live-url="' . route('trips.position', $trip) . '"', false)
            ->getContent();
        $pins = $this->pinsOf($html);

        $this->assertSame(14.45, $pins['truck']['lat']);
        $this->assertSame(121.02, $pins['truck']['lng']);
        $this->assertCount(2, $pins['trail']);
    }

    public function test_nobody_sees_a_truck_while_it_is_off(): void
    {
        $trip = $this->road($this->driver());
        $this->stop($trip);
        DB::table('stores')->where('code', '100')->update(['latitude' => 14.5, 'longitude' => 121.0]);
        $this->point($trip, 14.45, 121.02);
        $staff = $this->userWith('view trips');

        $html = $this->actingAs($staff)->get(route('trips.show', $trip))->assertOk()->assertDontSee('data-live-url', false)->getContent();
        $this->assertNull($this->pinsOf($html)['truck']);
        $this->getJson(route('trips.position', $trip))->assertNotFound();
    }

    public function test_a_closed_trip_shows_its_route_but_no_truck(): void
    {
        $this->on();
        $trip = $this->road($this->driver(), ['status' => 'closed']);
        $this->stop($trip);
        DB::table('stores')->where('code', '100')->update(['latitude' => 14.5, 'longitude' => 121.0]);
        $this->point($trip, 14.40, 121.00);
        $this->point($trip, 14.45, 121.02);

        $html = $this->actingAs($this->userWith('view trips'))->get(route('trips.show', $trip))->assertOk()->assertDontSee('data-live-url', false)->getContent();
        $pins = $this->pinsOf($html);

        $this->assertNull($pins['truck']);
        $this->assertCount(2, $pins['trail']);
    }

    public function test_the_position_feed_gives_the_truck_and_the_trail(): void
    {
        $this->on();
        $trip = $this->road($this->driver());
        $this->point($trip, 14.40, 121.01, now()->subMinutes(5));
        $this->point($trip, 14.45, 121.02);

        $this->actingAs($this->userWith('view trips'))->getJson(route('trips.position', $trip))->assertOk()
            ->assertJsonPath('onRoad', true)
            ->assertJsonPath('truck.lat', 14.45)
            ->assertJsonCount(2, 'trail')
            ->assertJsonPath('trail.0', [121.01, 14.4])
            ->assertHeader('Cache-Control', 'no-store, private');

        // Another trip with no points yet: no truck, not an error.
        $this->getJson(route('trips.position', $this->road($this->driver())))->assertOk()->assertJsonPath('truck', null);
    }

    public function test_the_position_feed_keeps_a_waiting_flash_message(): void
    {
        $this->on();
        $trip = $this->road($this->driver());

        $this->actingAs($this->userWith('view trips'))->withSession(['success' => 'Saved'])->getJson(route('trips.position', $trip))->assertOk();

        $this->assertSame('Saved', session('success'));
    }

    public function test_the_trucker_of_the_trip_sees_the_truck_only_when_the_setting_says_so(): void
    {
        $trip = $this->road($this->driver());
        $this->stop($trip);
        DB::table('stores')->where('code', '100')->update(['latitude' => 14.5, 'longitude' => 121.0]);
        $this->point($trip, 14.45, 121.02);
        $trucker = $this->trucker();

        $this->on(['audience' => 'staff']);
        $this->actingAs($trucker)->get(route('trips.show', $trip))->assertOk()->assertDontSee('data-live-url', false);
        $this->getJson(route('trips.position', $trip))->assertNotFound();

        $this->on(['audience' => 'company']);
        $this->get(route('trips.show', $trip))->assertOk()->assertSee('data-live-url', false);
        $this->getJson(route('trips.position', $trip))->assertOk()->assertJsonPath('truck.lat', 14.45);
    }

    public function test_another_company_never_sees_the_truck_of_a_trip(): void
    {
        $this->on(['audience' => 'company']);
        $trip = $this->road($this->driver());
        $this->point($trip, 14.45, 121.02);
        $other = $this->userWith('confirm trips');
        DB::table('users')->where('id', $other->id)->update(['trucker_id' => DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking'])]);

        $this->actingAs($other->fresh())->getJson(route('trips.position', $trip))->assertNotFound();
    }

    public function test_the_position_feed_needs_permission_to_see_the_trip(): void
    {
        $this->on();
        $trip = $this->road($this->driver());

        $this->actingAs($this->userWith('view settings'))->getJson(route('trips.position', $trip))->assertForbidden();
    }

    public function test_arrivals_show_on_the_trip_page_to_whoever_may_watch_while_the_button_is_on(): void
    {
        $this->on();
        $trip = $this->road($this->driver());
        $stop = $this->stop($trip);
        DB::table('trip_stops')->where('id', $stop)->update(['arrived_at' => now(), 'arrived_latitude' => 14.5995, 'arrived_longitude' => 120.9842]);
        $staff = $this->userWith('view trips');

        $this->actingAs($staff)->get(route('trips.show', $trip))->assertOk()
            ->assertSee('Driver arrived 9:00 AM')
            ->assertSee('query=14.5995,120.9842', false);

        // Off means off: what was recorded is hidden, not shown.
        $this->on(['arrived' => '0']);
        $this->get(route('trips.show', $trip))->assertOk()->assertDontSee('Driver arrived');

        // A trucker's account sees it only when the audience includes the company.
        $this->on(['audience' => 'staff']);
        $this->actingAs($this->trucker())->get(route('trips.show', $trip))->assertOk()->assertDontSee('Driver arrived');
        $this->on(['audience' => 'company']);
        $this->get(route('trips.show', $trip))->assertOk()->assertSee('Driver arrived 9:00 AM');
    }

    /* -------- Strangers: the tracking link -------- */

    private function shared(array $more = []): string
    {
        $trip = $this->road($this->driver(), ['share_token' => str_repeat('k', 40)] + $more);
        $this->stop($trip);
        DB::table('stores')->where('code', '100')->update(['latitude' => 14.5, 'longitude' => 121.0]);
        $this->point($trip, 14.40, 121.00, now()->subMinutes(5));
        $this->point($trip, 14.456789, 121.023456);

        return str_repeat('k', 40);
    }

    public function test_the_tracking_link_shows_no_truck_unless_the_link_setting_is_on(): void
    {
        $token = $this->shared();
        $this->on();

        $this->assertNull($this->pinsOf($this->get(route('track.show', $token))->assertOk()->getContent())['truck']);

        $this->on(['public' => 1]);
        $this->assertNotNull($this->pinsOf($this->get(route('track.show', $token))->assertOk()->getContent())['truck']);
    }

    public function test_the_tracking_link_rounds_the_place_and_has_no_trail_and_no_polling(): void
    {
        $token = $this->shared();
        $this->on(['public' => 1]);

        $response = $this->get(route('track.show', $token))->assertOk()->assertDontSee('data-live-url', false);
        $pins = $this->pinsOf($response->getContent());

        $this->assertSame(14.457, $pins['truck']['lat']);
        $this->assertSame(121.023, $pins['truck']['lng']);
        $this->assertSame([], $pins['trail']);
        $this->assertStringNotContainsString('14.456789', $response->getContent());
        $this->assertStringNotContainsString('14.4000', $response->getContent());
    }

    public function test_the_tracking_link_needs_map_on_the_link_and_a_trip_on_the_road(): void
    {
        $token = $this->shared();
        $this->on(['public' => 1]);

        Setting::set(Setting::MAPS_PUBLIC_TRACKING, '0');
        $this->get(route('track.show', $token))->assertOk()->assertDontSee('data-trip-map', false);

        Setting::set(Setting::MAPS_PUBLIC_TRACKING, '1');
        DB::table('trips')->where('share_token', $token)->update(['status' => 'closed']);
        $this->assertNull($this->pinsOf($this->get(route('track.show', $token))->assertOk()->getContent())['truck']);
    }

    /* -------- Keeping it short -------- */

    public function test_the_prune_command_deletes_old_points_by_the_days_kept(): void
    {
        $trip = $this->road($this->driver());
        $this->point($trip, 14.5, 121.0, now()->subDays(10));
        $this->point($trip, 14.5, 121.0, now()->subDays(3));
        $this->point($trip, 14.5, 121.0, now()->subHour());

        $this->artisan('positions:prune')->assertSuccessful();
        $this->assertSame(2, DB::table('trip_positions')->count());

        Setting::set(Setting::MAPS_LIVE_KEEP_DAYS, '2');
        $this->artisan('positions:prune')->assertSuccessful();
        $this->assertSame(1, DB::table('trip_positions')->count());

        $this->artisan('positions:prune --days=1')->assertSuccessful();
        $this->assertSame(1, DB::table('trip_positions')->count());
    }

    public function test_the_prune_runs_even_when_live_position_is_off(): void
    {
        $trip = $this->road($this->driver());
        $this->point($trip, 14.5, 121.0, now()->subDays(30));

        $this->assertFalse(Setting::live()['enabled']);
        $this->artisan('positions:prune')->assertSuccessful();
        $this->assertSame(0, DB::table('trip_positions')->count());
    }

    public function test_the_model_hands_back_the_latest_point_and_a_capped_trail(): void
    {
        $trip = $this->road($this->driver());

        for ($i = 0; $i < TripPosition::TRAIL_MAX + 20; $i++) {
            $this->point($trip, 14.0 + $i / 10000, 121.0, now()->subSeconds(1000 - $i));
        }

        $this->assertCount(TripPosition::TRAIL_MAX, TripPosition::trail($trip));
        // The trail is the latest points, oldest first.
        $this->assertSame(14.002, TripPosition::trail($trip)[0][1]);
        $this->assertEqualsWithDelta(14.0319, (float) TripPosition::latest($trip)->latitude, 0.0000001);
    }
}
