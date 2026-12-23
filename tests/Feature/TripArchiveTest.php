<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Setting;
use App\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// Archiving: a trip (any status, by hand) leaves the Trips list but stays on its bill and in the reports. A flag, never a status.
// The daily run is the stricter one: finished trips only.
class TripArchiveTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTruckingData();
    }

    private function bill(string $status): int
    {
        return (int) DB::table('bills')->insertGetId([
            'number' => 'TST' . str_pad((string) (DB::table('bills')->count() + 1), 6, '0', STR_PAD_LEFT), 'trucker_id' => $this->truckerId,
            'period_start' => '2026-11-26', 'period_end' => '2026-11-29', 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function paidTrip(array $attributes = []): int
    {
        return $this->trip($attributes + ['status' => 'closed', 'bill_id' => $this->bill('closed'), 'closed_at' => now()]);
    }

    private function archivedAt(int $id): ?string
    {
        return DB::table('trips')->where('id', $id)->value('archived_at');
    }

    public function test_archiving_needs_the_permission(): void
    {
        $id = $this->paidTrip();
        $this->actingAs($this->userWith('view trips', 'manage trips', 'dispatch trips'));

        $this->post(route('trips.archive', $id))->assertForbidden();
        $this->post(route('trips.unarchive', $id))->assertForbidden();
        $this->get(route('trips.show', $id))->assertOk()->assertDontSee('Archive trip');
        $this->assertNull($this->archivedAt($id));
    }

    public function test_a_paid_trip_is_archived_and_brought_back(): void
    {
        $id = $this->paidTrip();
        $this->actingAs($this->userWith('view trips', 'archive trips'));

        // The button only opens a window that asks first; the trip is hidden by the window's own button.
        $this->get(route('trips.show', $id))->assertOk()->assertSee('Archive trip')->assertSee('Archive this trip?')->assertSee('Keep it in the list');
        $this->post(route('trips.archive', $id))->assertSessionHasNoErrors();
        $this->assertNotNull($this->archivedAt($id));
        $this->assertSame('closed', DB::table('trips')->where('id', $id)->value('status'), 'A flag, not a status.');
        $this->assertNotNull(DB::table('trips')->where('id', $id)->value('archived_by'));

        $this->get(route('trips.show', $id))->assertOk()->assertSee('Bring back');

        $this->post(route('trips.unarchive', $id))->assertSessionHasNoErrors();
        $this->assertNull($this->archivedAt($id));
        $this->assertNotNull(DB::table('trips')->where('id', $id)->value('unarchived_at'));
    }

    // By hand a trip is archived in ANY status (it is only a flag); only the daily run is limited to finished trips.
    public function test_a_person_archives_a_trip_in_any_status_and_brings_it_back(): void
    {
        $this->actingAs($this->userWith('view trips', 'archive trips'));

        $trips = [
            'pending' => $this->trip(),
            'confirmed' => $this->trip(['status' => 'confirmed']),
            'declined' => $this->trip(['status' => 'declined']),
            'dispatched' => $this->trip(['status' => 'dispatched']),
            'closed, not billed' => $this->trip(['status' => 'closed']),
            'closed, bill still open' => $this->trip(['status' => 'closed', 'bill_id' => $this->bill('for_check')]),
            'closed, bill archived' => $this->trip(['status' => 'closed', 'bill_id' => $this->bill('archived')]),
            'closed, own truck billed' => $this->trip(['status' => 'closed', 'is_internal' => true, 'pay_mode' => 'bill']),
            'cancelled' => $this->trip(['status' => 'cancelled']),
        ];

        foreach ($trips as $why => $id) {
            $status = DB::table('trips')->where('id', $id)->value('status');

            // The card is offered, whatever the status.
            $this->get(route('trips.show', $id))->assertOk()->assertSee('Archive trip');

            $this->post(route('trips.archive', $id))->assertSessionHasNoErrors();
            $this->assertNotNull($this->archivedAt($id), $why);
            $this->assertSame($status, DB::table('trips')->where('id', $id)->value('status'), $why . ': a flag, never a status');

            // Twice is refused, not silently repeated.
            $this->post(route('trips.archive', $id))->assertSessionHasErrors('trip');

            $this->post(route('trips.unarchive', $id))->assertSessionHasNoErrors();
            $this->assertNull($this->archivedAt($id), $why);
        }
    }

    // The words of the card tell a person archiving a live trip that it is still live.
    public function test_the_card_says_when_the_trip_is_not_finished(): void
    {
        $this->actingAs($this->userWith('view trips', 'archive trips'));

        $this->get(route('trips.show', $this->trip(['status' => 'dispatched'])))->assertOk()->assertSee('This trip is not finished');
        $this->get(route('trips.show', $this->paidTrip()))->assertOk()->assertSee('Nothing is left to do on this trip')->assertDontSee('This trip is not finished');
    }

    // The archive permission is a checkbox on the Roles page (Trips, Archive), so an admin decides who archives by hand.
    public function test_archiving_by_hand_is_a_permission_on_the_roles_page(): void
    {
        $this->assertContains('archive trips', Role::PERMISSIONS);

        // The permissions exist once a user with them is made (the test base seeds them).
        $this->actingAs($this->superAdmin());

        $this->assertStringContainsString('Archive Trips', json_encode(Role::permissionGroups()));
        $this->get(route('roles.index'))->assertOk()->assertSee('Archive');
    }

    // A count that links to the Trips list must agree with it. The list leaves archived trips out, so the work queue (and
    // the stickers, which are the same numbers), today's panel and the calendar leave them out too.
    public function test_what_links_to_the_trips_list_does_not_count_archived_trips(): void
    {
        $user = $this->userWith('view trips', 'manage trips', 'dispatch trips', 'archive trips');
        $today = now()->toDateString();

        $this->trip(['status' => 'confirmed', 'delivery_date' => $today]);
        $hidden = $this->trip(['status' => 'confirmed', 'delivery_date' => $today]);
        $declined = $this->trip(['status' => 'declined', 'delivery_date' => $today]);

        $count = fn (string $status) => collect(\App\Support\Dashboard\WorkQueue::forUser($user)['lines'] ?? [])
            ->firstWhere('status', $status)['count'] ?? 0;

        $this->assertSame(2, $count('confirmed'));
        $this->assertSame(1, $count('declined'));

        $this->actingAs($user)->post(route('trips.archive', $hidden));
        $this->post(route('trips.archive', $declined));

        // Same numbers as the list the lines link to.
        $this->assertSame(1, $count('confirmed'));
        $this->assertSame(0, $count('declined'));
        $this->get(route('trips.index', ['status' => 'confirmed', 'from' => '', 'to' => '']))->assertOk()->assertViewHas('counts', fn ($counts) => (int) ($counts['confirmed'] ?? 0) === 1);

        // The stickers are the work queue dressed up, so they follow it.
        $this->assertSame([], array_values(array_filter(\App\Support\ActionStickers::forUser($user), fn (array $sticker) => $sticker['key'] === 'Trips.declined')));

        // Today's panel and the calendar count what the list shows.
        $this->assertStringStartsWith('1 ', \App\Support\Dashboard\Today::forUser($user)['title']);
        $this->assertSame(1, array_sum(\App\Support\Dashboard\TripCalendar::forUser($user)['days'][$today] ?? []));

        // Brought back, it counts again.
        $this->post(route('trips.unarchive', $hidden));
        $this->assertSame(2, $count('confirmed'));

    }

    // A trip with no rate blocks billing, archived or not: the rate filter keeps showing it (marked), so the reminder, the rate
    // requests and the billing run's warning always lead to it.
    public function test_the_rate_filters_still_show_an_archived_trip(): void
    {
        $user = $this->userWith('view trips', 'manage trips', 'view rates', 'archive trips');
        $id = $this->trip(['status' => 'confirmed', 'rate' => null]);
        $this->actingAs($user)->post(route('trips.archive', $id));

        $this->get(route('trips.index', ['from' => '', 'to' => '']))->assertOk()->assertDontSee(route('trips.show', $id));
        $this->get(route('trips.index', ['rate' => 'none', 'from' => '', 'to' => '']))->assertOk()
            ->assertSee(route('trips.show', $id))->assertSee('Archived');
    }
    // What the daily run takes is a separate, stricter rule: nothing unfinished is ever archived by itself.
    public function test_the_daily_rule_still_leaves_unfinished_trips_alone(): void
    {
        foreach (['pending', 'confirmed', 'declined', 'dispatched'] as $status) {
            $this->assertFalse(Trip::archivable(DB::table('trips')->where('id', $this->trip(['status' => $status]))->first()), $status);
        }

        $this->assertTrue(Trip::archivable(DB::table('trips')->where('id', $this->trip(['status' => 'cancelled']))->first()));
        $this->assertFalse(Trip::archivable(DB::table('trips')->where('id', $this->trip(['status' => 'closed']))->first()), 'closed, not billed');
        $this->assertTrue(Trip::archivable(DB::table('trips')->where('id', $this->paidTrip())->first()));
    }
    public function test_an_archived_trip_leaves_the_list_but_the_archived_chip_shows_it(): void
    {
        $live = $this->trip(['delivery_date' => '2026-12-05']);
        $old = $this->paidTrip(['delivery_date' => '2026-11-27', 'archived_at' => now()]);
        $this->actingAs($this->userWith('view trips'));

        $list = $this->get(route('trips.index', ['from' => '', 'to' => '']))->assertOk();
        $this->assertSame([$live], collect($list->viewData('trips')->items())->pluck('id')->all());
        $this->assertSame(1, $list->viewData('archivedCount'));
        $this->assertSame(['pending' => 1], $list->viewData('counts'));

        $archived = $this->get(route('trips.index', ['archived' => 1]))->assertOk();
        $this->assertSame([$old], collect($archived->viewData('trips')->items())->pluck('id')->all());
        $this->assertSame(['closed' => 1], $archived->viewData('counts'));

        // The trip itself still opens, and the status filter works inside the archive.
        $this->get(route('trips.show', $old))->assertOk()->assertSee('Archived');
        $this->assertCount(0, $this->get(route('trips.index', ['archived' => 1, 'status' => 'pending']))->viewData('trips')->items());
    }

    public function test_a_trucker_only_reaches_the_archived_trips_of_its_own_company(): void
    {
        $mine = $this->paidTrip(['archived_at' => now()]);
        $otherTrucker = (int) DB::table('truckers')->insertGetId(array_merge((array) DB::table('truckers')->where('id', $this->truckerId)->first(), ['id' => null, 'code' => 'OTH', 'company_name' => 'Other Co']));
        $truckId = (int) DB::table('trucks')->insertGetId(array_merge((array) DB::table('trucks')->where('id', $this->truckId)->first(), ['id' => null, 'trucker_id' => $otherTrucker, 'plate_number' => 'ZZZ 999']));
        $theirs = $this->paidTrip(['archived_at' => now(), 'trucker_id' => $otherTrucker, 'truck_id' => $truckId]);

        $trucker = $this->userWith('confirm trips');
        DB::table('users')->where('id', $trucker->id)->update(['trucker_id' => $this->truckerId]);
        \App\Models\TruckerUser::link($trucker->id, $this->truckerId);
        $this->actingAs($trucker->fresh());

        $items = collect($this->get(route('trips.index', ['archived' => 1]))->assertOk()->viewData('trips')->items())->pluck('id')->all();
        $this->assertSame([$mine], $items);
        $this->get(route('trips.show', $theirs))->assertNotFound();
        $this->post(route('trips.unarchive', $mine))->assertForbidden();
    }

    public function test_the_daily_run_archives_old_finished_trips_only_when_the_setting_is_on(): void
    {
        $old = $this->paidTrip(['delivery_date' => today()->subDays(40)->toDateString()]);
        $recent = $this->paidTrip(['delivery_date' => today()->subDays(3)->toDateString()]);
        $unpaid = $this->trip(['status' => 'closed', 'delivery_date' => today()->subDays(40)->toDateString(), 'bill_id' => $this->bill('for_release')]);
        $cancelled = $this->trip(['status' => 'cancelled', 'delivery_date' => today()->subDays(40)->toDateString()]);
        $brought = $this->paidTrip(['delivery_date' => today()->subDays(40)->toDateString(), 'unarchived_at' => now()]);

        $this->assertSame(0, Setting::tripArchiveDays(), 'Off by default.');
        $this->artisan('trips:archive')->expectsOutputToContain('off')->assertSuccessful();
        $this->assertNull($this->archivedAt($old));

        Setting::set(Setting::TRIP_ARCHIVE_DAYS, '30');
        $this->artisan('trips:archive')->expectsOutputToContain('2 trip(s) archived')->assertSuccessful();

        $this->assertNotNull($this->archivedAt($old));
        $this->assertNotNull($this->archivedAt($cancelled));
        $this->assertNull(DB::table('trips')->where('id', $old)->value('archived_by'), 'The run, not a person.');
        $this->assertNull($this->archivedAt($recent));
        $this->assertNull($this->archivedAt($unpaid));
        $this->assertNull($this->archivedAt($brought), 'A trip a person brought back stays on the list.');

        $this->artisan('trips:archive')->expectsOutputToContain('0 trip(s) archived')->assertSuccessful();
    }

    public function test_archiving_does_not_take_a_trip_off_its_bill_or_out_of_billing(): void
    {
        $id = $this->paidTrip();
        $billId = (int) DB::table('trips')->where('id', $id)->value('bill_id');
        $this->actingAs($this->userWith('view trips', 'archive trips'));

        $this->post(route('trips.archive', $id))->assertSessionHasNoErrors();

        $this->assertSame($billId, (int) DB::table('trips')->where('id', $id)->value('bill_id'));
        $this->assertSame(1, \App\Models\Bill::trips($billId)->count());
    }

    public function test_the_days_before_archiving_are_a_setting(): void
    {
        $this->actingAs($this->userWith('view settings', 'edit settings'));

        $this->get(route('settings.index'))->assertOk()->assertSee('name="trip_archive_days"', false);

        $this->putJson(route('settings.update'), ['trip_archive_days' => '45', 'app_name' => 'TruckrBill'])->assertOk();
        $this->assertSame(45, Setting::tripArchiveDays());

        $this->putJson(route('settings.update'), ['trip_archive_days' => '-1', 'app_name' => 'TruckrBill'])->assertUnprocessable()->assertJsonValidationErrors('trip_archive_days');
        $this->putJson(route('settings.update'), ['trip_archive_days' => '4000', 'app_name' => 'TruckrBill'])->assertUnprocessable();
        $this->assertSame(45, Setting::tripArchiveDays());
    }
}
