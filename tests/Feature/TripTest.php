<?php

namespace Tests\Feature;

use App\Support\RateFinder;
use App\Support\ScheduleImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

class TripTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTruckingData();
    }

    public function test_the_rate_uses_city_then_province_then_the_lowest_price_of_the_area(): void
    {
        $finder = fn (array $store, string $date = '2026-12-04') => (new RateFinder())->find($this->depotId, $this->truckTypeId('L300'), (object) $store, $date);

        $this->assertSame(3850.0, $finder(['province' => 'Metro Manila', 'city' => 'Taguig City', 'location' => 'MANILA']));
        // No price for this city: the province-wide one.
        $this->assertSame(4400.0, $finder(['province' => 'Cavite', 'city' => 'Imus', 'location' => 'CAVITE']));
        // No price for the province: the area's.
        $this->assertSame(3850.0, $finder(['province' => 'Somewhere', 'city' => 'Else', 'location' => 'MANILA']));
        $this->assertNull($finder(['province' => 'Cebu', 'city' => 'Cebu City', 'location' => 'CEBU']));
        // Before the price started.
        $this->assertNull($finder(['province' => 'Cavite', 'city' => null, 'location' => null], '2025-01-01'));
    }

    public function test_a_new_price_only_counts_from_its_start_date(): void
    {
        DB::table('rates')->insert([
            'depot_id' => $this->depotId, 'truck_type_id' => $this->truckTypeId('L300'), 'province' => 'Cavite', 'amount' => 5000, 'effective_date' => '2026-12-01',
        ]);

        $store = (object) ['province' => 'Cavite', 'city' => null, 'location' => null];

        $this->assertSame(4400.0, (new RateFinder())->find($this->depotId, $this->truckTypeId('L300'), $store, '2026-11-30'));
        $this->assertSame(5000.0, (new RateFinder())->find($this->depotId, $this->truckTypeId('L300'), $store, '2026-12-01'));
    }

    public function test_the_upload_names_every_problem_and_saves_nothing(): void
    {
        $this->trip(['delivery_date' => '2026-12-07']);

        $rows = ScheduleImport::check(array_map(fn (array $row) => array_combine(
            ['delivery_date', 'depot', 'plate_number', 'store_code'], $row,
        ) + ['group_number' => '', 'line' => 2], [
            ['13/45/2026', 'STA ROSA', 'ABC 1234', '100'],
            ['12/4/2026', 'NOWHERE', 'ABC 1234', '100'],
            ['12/4/2026', 'STA ROSA', 'XYZ 999', '100'],
            ['12/4/2026', 'STA ROSA', 'ABC 1234', '999'],
            ['12/7/2026', 'STA ROSA', 'ABC 1234', '100'],
            ['12/4/2026', 'sta rosa', 'abc1234', '100'],
        ]));

        $this->assertSame([
            'Delivery date is not a date', 'Unknown depot', 'Plate not in masterlist', 'Unknown store code', 'Truck already scheduled that day', null,
        ], array_column($rows, 'problem'));
    }

    public function test_a_repeated_row_is_one_line_even_when_it_has_a_problem(): void
    {
        $row = ['delivery_date' => '12/4/2026', 'depot' => 'STA ROSA', 'plate_number' => 'XYZ 999', 'group_number' => '', 'store_code' => '100'];

        $rows = ScheduleImport::check([$row + ['line' => 2], $row + ['line' => 3], ['store_code' => '200'] + $row + ['line' => 4]]);

        $this->assertSame([false, true, false], array_column($rows, 'repeat'));
    }

    public function test_a_file_without_the_needed_columns_is_refused(): void
    {
        $this->actingAs($this->userWith('upload trips'))
            ->post(route('schedule.preview'), ['file' => UploadedFile::fake()->createWithContent('x.csv', "a,b\n1,2\n")])
            ->assertSessionHasErrors('file');
    }

    public function test_decline_needs_a_reason_and_logistics_can_give_the_trip_to_another_truck(): void
    {
        $tripId = $this->trip();
        $staff = $this->userWith('view trips', 'confirm trips', 'manage trips');

        $this->actingAs($staff)->post(route('trips.decline', $tripId))->assertSessionHasErrors('reason');
        $this->post(route('trips.decline', $tripId), ['reason' => 'Truck broke down'])->assertSessionHasNoErrors();
        $this->post(route('trips.confirm', $tripId))->assertSessionHasErrors('trip');
        $this->post(route('trips.reassign', $tripId), ['truck_id' => $this->truckId])->assertSessionHasNoErrors();

        $this->assertSame('pending', DB::table('trips')->value('status'));
        // The trip forgot, the log did not. The refused attempt left nothing.
        $this->assertSame([['trip_id' => $tripId, 'trucker_id' => $this->truckerId, 'reason' => 'Truck broke down']],
            DB::table('trip_declines')->get(['trip_id', 'trucker_id', 'reason'])->map(fn ($row) => (array) $row)->all());
    }

    public function test_an_accepted_rate_request_changes_the_rate(): void
    {
        $tripId = $this->trip();
        $staff = $this->userWith('view trips', 'confirm trips', 'manage trips');

        $this->actingAs($staff)->post(route('trips.ask-rate', $tripId), ['requested_rate' => 4200, 'reason' => 'Far']);
        $this->get(route('trips.show', $tripId))->assertOk()->assertSee('Answer the rate request');
        $this->post(route('trips.answer-rate', $tripId), ['answer' => 'accept'])->assertSessionHasNoErrors();

        $this->assertEquals(4200, DB::table('trips')->value('rate'));
    }

    public function test_dispatch_refuses_anything_that_is_not_a_drawn_png(): void
    {
        $tripId = $this->trip(['status' => 'confirmed']);

        $this->actingAs($this->userWith('view trips', 'dispatch trips'))
            ->post(route('trips.dispatch', $tripId), ['signature' => 'data:image/png;base64,' . base64_encode('<?php echo 1;')])
            ->assertSessionHasErrors('signature');

        $this->assertSame('confirmed', DB::table('trips')->value('status'));
    }

    public function test_answers_can_be_saved_in_part_and_closing_saves_them_in_one_press(): void
    {
        $tripId = $this->trip(['status' => 'dispatched']);
        $stops = DB::table('stores')->orderBy('code')->pluck('id')->map(fn ($storeId) => DB::table('trip_stops')->insertGetId([
            'trip_id' => $tripId, 'store_id' => $storeId, 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04',
        ]))->all();
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));

        $this->post(route('trips.results', $tripId), ['results' => [$stops[0] => 'served']])->assertSessionHasNoErrors();
        $this->get(route('trips.show', $tripId))->assertOk()->assertSee('1 served · 0 backload · 1 not answered');

        $this->post(route('trips.close', $tripId), ['results' => [$stops[1] => 'backload'], 'remarks' => [$stops[1] => 'Store closed']])
            ->assertSessionHasNoErrors();

        $this->assertSame('closed', DB::table('trips')->where('id', $tripId)->value('status'));
        $this->assertSame(['served', 'backload'], DB::table('trip_stops')->where('trip_id', $tripId)->orderBy('id')->pluck('result')->all());
        $this->assertSame('Backload: Store closed', DB::table('trip_stops')->whereNull('trip_id')->value('remarks'));
    }

    public function test_the_message_after_an_action_offers_the_next_page_only_to_who_may_open_it(): void
    {
        $tripId = $this->trip();
        $this->actingAs($this->userWith('view trips', 'confirm trips'));

        $this->from(route('trips.show', $tripId))->post(route('trips.confirm', $tripId))
            ->assertSessionHas('toast_link', ['label' => 'View trips', 'url' => route('trips.index')]);
        // The page it lands on draws the button, and hands it to the in-place toast.
        $this->get(route('trips.show', $tripId))
            ->assertSee('data-link-url="' . route('trips.index') . '"', false)
            ->assertSee('data-link-label="View trips"', false);

        // Cancelling frees the stores: only someone who can open the waiting list is sent there.
        $this->actingAs($this->userWith('view trips', 'manage trips'))->post(route('trips.cancel', $tripId), ['reason' => 'No truck'])
            ->assertSessionHas('toast_link', ['label' => 'View waiting stops', 'url' => route('trips.unassigned')]);

        $dispatched = $this->trip(['status' => 'dispatched']);
        $stopId = DB::table('trip_stops')->insertGetId([
            'trip_id' => $dispatched, 'store_id' => DB::table('stores')->value('id'), 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04',
        ]);
        $this->actingAs($this->userWith('view trips', 'dispatch trips'))->post(route('trips.close', $dispatched), ['results' => [$stopId => 'backload']])
            ->assertSessionHas('toast_link', ['label' => 'View trips', 'url' => route('trips.index')]);
    }

    public function test_waiting_stops_can_be_filtered_to_backloads_or_unassigned(): void
    {
        [$taguig, $tagaytay] = DB::table('stores')->orderBy('code')->pluck('id')->all();
        $waiting = fn (int $storeId, ?string $remarks) => DB::table('trip_stops')->insert([
            'trip_id' => null, 'store_id' => $storeId, 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04', 'remarks' => $remarks,
        ]);
        $waiting($taguig, 'Backload: Store closed');
        $waiting($tagaytay, null);
        $this->actingAs($this->userWith('manage trips'));

        $codes = fn (array $query) => $this->get(route('trips.unassigned', $query))->assertOk()->viewData('stops')->pluck('store_code')->all();

        $this->assertSame(['100'], $codes(['kind' => 'backload']));
        $this->assertSame(['200'], $codes(['kind' => 'unassigned']));
        $this->assertSame(['100', '200'], $codes([]));
        $this->assertSame(['100', '200'], $codes(['kind' => 'nonsense']));
        $this->assertSame([], $codes(['kind' => 'backload', 'search' => 'Tagaytay']));
    }

    public function test_ticked_waiting_stops_are_put_on_one_trip_together(): void
    {
        $tripId = $this->trip(['rate' => null]);
        [$taguig, $tagaytay] = DB::table('stores')->orderBy('code')->pluck('id')->all();
        $elsewhere = (int) DB::table('depots')->insertGetId(['name' => 'Other depot']);
        $waiting = fn (int $storeId, int $depotId) => DB::table('trip_stops')->insertGetId([
            'trip_id' => null, 'store_id' => $storeId, 'depot_id' => $depotId, 'delivery_date' => '2026-12-01', 'remarks' => 'Backload: closed',
        ]);
        $first = $waiting($taguig, $this->depotId);
        $second = $waiting($tagaytay, $this->depotId);
        $other = $waiting($taguig, $elsewhere);
        $this->actingAs($this->userWith('view trips', 'manage trips'));

        $this->get(route('trips.unassigned'))->assertOk()->assertSeeText('Select all (2)');
        $this->post(route('stops.assign-many'), ['trip_id' => $tripId, 'stops' => [$first, $second, $other]])
            ->assertSessionHas('success', '2 stops put on the trip. 1 was left as it is: it has moved on.')
            ->assertSessionHas('toast_link', ['label' => 'View trip', 'url' => route('trips.show', $tripId)]);

        $this->assertSame([$first, $second], DB::table('trip_stops')->where('trip_id', $tripId)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertNull(DB::table('trip_stops')->where('id', $other)->value('trip_id'));
        $this->assertNull(DB::table('trip_stops')->where('id', $first)->value('remarks'));
        // The trip takes the highest rate of what it now carries.
        $this->assertEquals(DB::table('trip_stops')->where('trip_id', $tripId)->max('rate'), DB::table('trips')->where('id', $tripId)->value('rate'));
        $this->assertNotNull(DB::table('trips')->where('id', $tripId)->value('rate'));

        // Nothing left to move, nothing ticked, or a trip that has left: refused.
        $this->post(route('stops.assign-many'), ['trip_id' => $tripId, 'stops' => [$first]])->assertSessionHasErrors('trip');
        $this->post(route('stops.assign-many'), ['trip_id' => $tripId])->assertSessionHasErrors('stops');
        DB::table('trips')->where('id', $tripId)->update(['status' => 'dispatched']);
        $this->post(route('stops.assign-many'), ['trip_id' => $tripId, 'stops' => [$other]])->assertSessionHasErrors('trip');
    }

    public function test_ticked_pending_trips_are_confirmed_together(): void
    {
        $first = $this->trip();
        $second = $this->trip(['delivery_date' => '2026-12-05', 'rate' => null]);
        $declined = $this->trip(['delivery_date' => '2026-12-06', 'status' => 'declined']);
        $untouched = $this->trip(['delivery_date' => '2026-12-07']);
        $user = $this->userWith('view trips', 'confirm trips');
        $this->actingAs($user);

        $this->get(route('trips.index'))->assertOk()->assertSee('Select all (3)');
        $this->post(route('trips.confirm-many'), ['trips' => [$first, $second, $declined]])
            ->assertSessionHas('success', '2 trips confirmed. 1 was left as it is: it has moved on.');

        $this->assertSame(['confirmed', 'confirmed', 'declined', 'pending'], DB::table('trips')->orderBy('id')->pluck('status')->all());
        $this->assertSame((int) $user->id, (int) DB::table('trips')->where('id', $first)->value('confirmed_by'));

        // Pressed again, or with nothing ticked: nothing changes and it says so.
        $this->post(route('trips.confirm-many'), ['trips' => [$first]])->assertSessionHasErrors('trip');
        $this->post(route('trips.confirm-many'))->assertSessionHasErrors('trips');
        $this->assertSame('pending', DB::table('trips')->where('id', $untouched)->value('status'));
    }

    public function test_bulk_confirm_never_reaches_another_companys_trip(): void
    {
        $other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking']);
        $own = $this->trip();
        $theirs = $this->trip(['trucker_id' => $other]);
        $account = $this->userWith('confirm trips');
        $account->forceFill(['trucker_id' => $this->truckerId])->save();

        $this->actingAs($account)->post(route('trips.confirm-many'), ['trips' => [$own, $theirs]])->assertSessionHasNoErrors();

        $this->assertSame('confirmed', DB::table('trips')->where('id', $own)->value('status'));
        $this->assertSame('pending', DB::table('trips')->where('id', $theirs)->value('status'));
    }

    public function test_select_all_reaches_pending_trips_on_other_pages(): void
    {
        foreach (range(1, 25) as $day) {
            $this->trip(['delivery_date' => sprintf('2026-11-%02d', $day)]);
        }

        $other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking']);
        $this->trip(['trucker_id' => $other]);
        $account = $this->userWith('confirm trips');
        $account->forceFill(['trucker_id' => $this->truckerId])->save();
        $this->actingAs($account);

        // 20 on the page, the other 5 ride along; the other company's is in neither.
        $page = $this->get(route('trips.index'))->assertOk()->assertSee('Select all (25)')->assertSee('5 on other pages');
        $ids = $page->viewData('trips')->getCollection()->pluck('id')->merge($page->viewData('elsewhere')->pluck('id'))->all();

        $this->assertCount(25, array_unique($ids));
        $this->post(route('trips.confirm-many'), ['trips' => $ids])->assertSessionHas('success', '25 trips confirmed.');
        $this->assertSame(1, DB::table('trips')->where('status', 'pending')->count());

        // The list's filters narrow what "all" means.
        $this->assertCount(0, $this->get(route('trips.index', ['search' => 'nothing']))->viewData('elsewhere'));
    }

    public function test_every_trip_action_needs_its_permission(): void
    {
        $tripId = $this->trip();
        $this->actingAs($this->userWith('view trips'));

        foreach (['confirm', 'decline', 'ask-rate', 'answer-rate', 'rate', 'reassign', 'cancel', 'stops.store', 'dispatch', 'results', 'close'] as $action) {
            $this->post(route('trips.' . $action, $tripId))->assertForbidden();
        }

        $this->post(route('trips.confirm-many'), ['trips' => [$tripId]])->assertForbidden();
        $this->delete(route('trips.stops.destroy', [$tripId, 1]))->assertForbidden();
        $this->post(route('stops.assign', 1))->assertForbidden();
        $this->post(route('stops.assign-many'))->assertForbidden();
        $this->get(route('trips.unassigned'))->assertForbidden();
        $this->get(route('schedule.create'))->assertForbidden();
        $this->get(route('schedule.template'))->assertForbidden();
        $this->post(route('schedule.preview'))->assertForbidden();
        $this->post(route('schedule.store'))->assertForbidden();

        $this->actingAs($this->userWith());
        $this->get(route('trips.index'))->assertForbidden();
        $this->get(route('trips.show', $tripId))->assertForbidden();
        $this->get(route('trips.signature', $tripId))->assertForbidden();
    }
}
