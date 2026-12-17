<?php

namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

class TripTrackingTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTruckingData();
    }

    private function token(int $tripId): ?string
    {
        return DB::table('trips')->where('id', $tripId)->value('share_token');
    }

    private function stop(int $tripId, array $attributes = []): void
    {
        DB::table('trip_stops')->insert($attributes + [
            'trip_id' => $tripId, 'store_id' => DB::table('stores')->where('code', '100')->value('id'), 'depot_id' => $this->depotId,
            'delivery_date' => '2026-12-04', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // A shared trip and its public address.
    private function shared(array $attributes = [], string $letter = 'a'): array
    {
        $token = str_repeat($letter, 40);
        $id = $this->trip($attributes + ['share_token' => $token]);

        return [$id, route('track.show', $token)];
    }

    public function test_sharing_needs_the_permission(): void
    {
        $id = $this->trip();
        $this->actingAs($this->userWith('view trips', 'manage trips', 'dispatch trips'));

        $this->post(route('trips.share.store', $id))->assertForbidden();
        $this->delete(route('trips.share.destroy', $id))->assertForbidden();
        $this->get(route('trips.show', $id))->assertOk()->assertDontSee('Tracking link');
    }

    public function test_a_link_is_made_once_and_can_be_turned_off(): void
    {
        $id = $this->trip();
        $this->actingAs($this->userWith('view trips', 'share trips'));

        $this->post(route('trips.share.store', $id))->assertSessionHasNoErrors();
        $token = $this->token($id);
        $this->assertSame(40, strlen($token));

        $this->post(route('trips.share.store', $id));
        $this->assertSame($token, $this->token($id));
        $this->get(route('trips.show', $id))->assertOk()->assertSee(route('track.show', $token));

        $this->delete(route('trips.share.destroy', $id))->assertSessionHasNoErrors();
        $this->assertNull($this->token($id));
        $this->get(route('track.show', $token))->assertNotFound();
    }

    public function test_a_trucker_shares_only_their_own_company_trips(): void
    {
        $id = $this->trip();
        $trucker = $this->userWith('confirm trips', 'share trips');
        $trucker->forceFill(['trucker_id' => null])->save();

        $this->actingAs($trucker)->post(route('trips.share.store', $id))->assertNotFound();
        $this->delete(route('trips.share.destroy', $id))->assertNotFound();
        $this->assertNull($this->token($id));
    }

    public function test_a_visitor_follows_the_trip_without_signing_in_and_sees_no_money_or_notes(): void
    {
        [$id, $url] = $this->shared(['status' => 'dispatched', 'dispatched_at' => now(), 'rate' => 4400, 'reason' => 'Private reason', 'helper' => 'Pedro Helper']);
        $this->stop($id, ['rate' => 4400, 'result' => 'served', 'remarks' => 'Private note']);
        $store = DB::table('stores')->where('code', '100')->value('name');

        $response = $this->get($url)->assertOk()
            ->assertSee('ABC 1234')->assertSee('On the road')->assertSee($store)->assertSee('Delivered')
            ->assertDontSee('4,400')->assertDontSee('Private reason')->assertDontSee('Private note')->assertDontSee('Pedro Helper')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Referrer-Policy', 'no-referrer');

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        // Its readers need no account; the other public pages still offer one.
        $response->assertDontSee('href="' . route('login') . '"', false)->assertDontSee('href="' . route('register') . '"', false);
        $this->get(route('support'))->assertOk()->assertSee('href="' . route('login') . '"', false)->assertSee('href="' . route('register') . '"', false);
    }

    public function test_what_is_between_us_and_the_trucker_reads_scheduled(): void
    {
        [, $url] = $this->shared(['status' => 'declined', 'reason' => 'Truck is broken']);

        $this->get($url)->assertOk()->assertSee('Scheduled')->assertDontSee('Declined')->assertDontSee('Truck is broken');
    }

    public function test_a_wrong_link_finds_nothing(): void
    {
        $this->shared();

        $this->get(route('track.show', str_repeat('b', 40)))->assertNotFound();
        $this->get('/track/short')->assertNotFound();
    }

    public function test_the_link_ends_some_days_after_the_trip_is_over(): void
    {
        [$id, $url] = $this->shared(['status' => 'closed', 'closed_at' => now()]);

        $this->travel(6)->days();
        $this->get($url)->assertOk()->assertSee('Completed');

        $this->travel(2)->days();
        $this->get($url)->assertNotFound();

        DB::table('trips')->where('id', $id)->update(['share_token' => null]);
        $this->actingAs($this->userWith('view trips', 'share trips'))->post(route('trips.share.store', $id))->assertSessionHasErrors('trip');
        $this->assertNull($this->token($id));
    }

    public function test_a_cancelled_trip_cannot_be_shared_but_a_shared_one_says_so(): void
    {
        $id = $this->trip(['status' => 'cancelled']);

        $this->actingAs($this->userWith('view trips', 'share trips'))->post(route('trips.share.store', $id))->assertSessionHasErrors('trip');
        $this->assertNull($this->token($id));

        [, $url] = $this->shared(['status' => 'cancelled'], 'c');
        $this->get($url)->assertOk()->assertSee('This trip was cancelled.');
    }

    public function test_the_audit_trail_never_holds_the_link(): void
    {
        config(['audit.log_views' => true]);
        $id = $this->trip();
        $this->actingAs($this->userWith('view trips', 'share trips'));

        $this->post(route('trips.share.store', $id));
        $this->get(route('track.show', $this->token($id)))->assertOk();
        $this->delete(route('trips.share.destroy', $id));

        $log = json_encode(DB::table('audit_logs')->get());
        $this->assertStringNotContainsString('track/', $log);
        $this->assertStringNotContainsString('share_token', $log);
        $this->assertDatabaseHas('audit_logs', ['description' => 'Created the tracking link of a trip']);
    }

    public function test_the_seeded_job_roles(): void
    {
        $this->assertContains('share trips', Role::BUSINESS_ROLES['Logistics']);
        $this->assertContains('share trips', Role::BUSINESS_ROLES['Depot']);
        $this->assertNotContains('share trips', Role::BUSINESS_ROLES[Role::TRUCKER]);
    }
}
