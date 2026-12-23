<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Support\ActionStickers;
use App\Support\Dashboard\WorkQueue;
use App\Support\RateFinder;
use App\Support\ScheduleImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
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

    public function test_a_rate_says_where_it_came_from(): void
    {
        $explain = fn (array $store) => (new RateFinder())->explain($this->depotId, $this->truckTypeId('L300'), (object) $store, '2026-12-04');

        $this->assertSame(['amount' => 3850.0, 'basis' => 'City price · Taguig, Metro Manila'], array_intersect_key(
            $explain(['province' => 'Metro Manila', 'city' => 'Taguig City', 'location' => 'MANILA']), ['amount' => 1, 'basis' => 1],
        ));
        $this->assertSame('Province price · Cavite', $explain(['province' => 'Cavite', 'city' => 'Imus', 'location' => 'CAVITE'])['basis']);
        $this->assertStringStartsWith('Area lowest · ', $explain(['province' => 'Somewhere', 'city' => 'Else', 'location' => 'MANILA'])['basis']);
        $this->assertNull($explain(['province' => 'Cebu', 'city' => 'Cebu City', 'location' => 'CEBU']));
    }

    // A trip with one stop at the Taguig store (the city price of the world made in setUp).
    private function pricedTrip(): int
    {
        $trip = $this->trip(['rate' => null]);
        DB::table('trip_stops')->insert([
            'trip_id' => $trip, 'store_id' => DB::table('stores')->where('code', '100')->value('id'), 'depot_id' => $this->depotId,
            'delivery_date' => '2026-12-04', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Trip::reprice($trip);

        return $trip;
    }

    public function test_a_trip_keeps_the_basis_of_its_rate_and_a_typed_rate_says_so(): void
    {
        $trip = $this->pricedTrip();
        $priced = DB::table('trips')->where('id', $trip)->first();

        $this->assertSame(3850.0, (float) $priced->rate);
        $this->assertSame('City price · Taguig, Metro Manila', $priced->rate_basis);
        $this->assertSame($priced->rate_basis, DB::table('trip_stops')->where('trip_id', $trip)->value('rate_basis'));

        $this->actingAs($this->superAdmin())->post(route('trips.rate', $trip), ['rate' => 9000])->assertSessionHasNoErrors();

        $this->assertSame(Trip::BASIS_TYPED, DB::table('trips')->where('id', $trip)->value('rate_basis'));

        // Repricing leaves a typed rate and its basis alone; the stop still says what the price list gives.
        Trip::reprice($trip);

        $this->assertSame(Trip::BASIS_TYPED, DB::table('trips')->where('id', $trip)->value('rate_basis'));
        $this->assertSame('City price · Taguig, Metro Manila', DB::table('trip_stops')->where('trip_id', $trip)->value('rate_basis'));
    }

    public function test_the_trip_list_and_page_show_the_basis_of_the_rate(): void
    {
        $trip = $this->pricedTrip();
        $user = $this->userWith('view trips', 'view rates');

        $this->actingAs($user)->get(route('trips.index', ['from' => '', 'to' => '']))->assertOk()->assertSee('City price · Taguig, Metro Manila');
        $this->actingAs($user)->get(route('trips.show', $trip))->assertOk()->assertSee('Basis: City price · Taguig, Metro Manila');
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
        ) + ['trip_number' => '', 'line' => 2], [
            ['13/45/2026', 'STA ROSA', 'ABC 1234', '100'],
            ['12/4/2026', 'NOWHERE', 'ABC 1234', '100'],
            ['12/4/2026', 'STA ROSA', 'XYZ 999', '100'],
            ['12/4/2026', 'STA ROSA', 'ABC 1234', '999'],
            ['12/7/2026', 'STA ROSA', 'ABC 1234', '100'],
            ['12/4/2026', 'sta rosa', 'abc1234', '100'],
        ]));

        $this->assertSame([
            'Delivery date "13/45/2026" is not a date. Use mm/dd/yyyy', 'Unknown depot', 'Plate not in masterlist', 'Unknown store code', 'Truck already scheduled that day', null,
        ], array_column($rows, 'problem'));
    }

    public function test_a_copy_of_a_trip_is_refused_but_a_second_trip_with_other_stores_is_not(): void
    {
        $row = ['delivery_date' => '12/4/2026', 'depot' => 'STA ROSA', 'plate_number' => 'ABC 1234', 'trip_number' => '', 'store_code' => '100'];

        // An empty trip number is trip 1; the same truck and day with number 2 and the same stores is a copy; other stores are a 2nd trip.
        $rows = ScheduleImport::check([
            $row + ['line' => 2],
            ['trip_number' => '2'] + $row + ['line' => 3],
            ['trip_number' => '3', 'store_code' => '200'] + $row + ['line' => 4],
        ]);

        $this->assertSame([null, 'Same trip already scheduled', null], array_column($rows, 'problem'));

        // The same trip, saved, then sent again under a new number or none: refused both times.
        ScheduleImport::create(array_values(array_filter($rows, fn (array $r) => $r['ok'])));
        $this->assertSame(['1', '3'], DB::table('trips')->orderBy('id')->pluck('trip_number')->all());

        $again = ScheduleImport::check([$row + ['line' => 2], ['trip_number' => '4'] + $row + ['line' => 3]]);
        $this->assertSame(['Truck already scheduled that day', 'Same trip already scheduled'], array_column($again, 'problem'));
    }

    public function test_an_old_file_with_a_group_number_column_is_still_read(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "delivery_date,depot,plate_number,group_number,store_code\n12/4/2026,STA ROSA,ABC 1234,2,100\n");

        $this->assertSame('2', ScheduleImport::read($path)[0]['trip_number']);
    }

    public function test_a_repeated_row_is_one_line_even_when_it_has_a_problem(): void
    {
        $row = ['delivery_date' => '12/4/2026', 'depot' => 'STA ROSA', 'plate_number' => 'XYZ 999', 'trip_number' => '', 'store_code' => '100'];

        $rows = ScheduleImport::check([$row + ['line' => 2], $row + ['line' => 3], ['store_code' => '200'] + $row + ['line' => 4]]);

        $this->assertSame([false, true, false], array_column($rows, 'repeat'));
    }

    // The Stores boxes of Add trip suggest stores: every word must match, the list is capped, deleted stores are left out.
    public function test_the_stores_of_a_hand_made_trip_are_searched_by_the_server(): void
    {
        DB::table('stores')->insert(['code' => '300', 'name' => 'Gone Store', 'city' => 'Taguig', 'deleted_at' => now()]);
        DB::table('stores')->insert(array_map(fn (int $n) => ['code' => 'X' . $n, 'name' => 'Bulk ' . $n], range(1, 30)));
        $this->actingAs($this->userWith('upload trips'));

        $this->getJson(route('trips.stores', ['q' => 'taguig']))->assertOk()->assertJsonCount(1)->assertJsonPath('0.code', '100');
        $this->getJson(route('trips.stores', ['q' => 'store cavite']))->assertOk()->assertJsonCount(1)->assertJsonPath('0.code', '200');
        $this->getJson(route('trips.stores', ['q' => '200']))->assertOk()->assertJsonPath('0.name', 'Tagaytay Store');
        $this->getJson(route('trips.stores', ['q' => '100%']))->assertOk()->assertJsonCount(0);
        $this->getJson(route('trips.stores'))->assertOk()->assertJsonCount(20);

        // The name shown under a box: an exact lookup of the codes, a deleted or unknown one comes back empty-handed.
        $this->getJson(route('trips.stores', ['codes' => '200, 100,300,NOPE,200']))->assertOk()->assertJsonCount(2);
        $this->assertEqualsCanonicalizing(['100', '200'], array_column($this->getJson(route('trips.stores', ['codes' => '200,100,300,NOPE']))->json(), 'code'));
        $this->getJson(route('trips.stores', ['codes' => '']))->assertOk()->assertJsonCount(0);

        $this->actingAs($this->userWith('view trips'))->getJson(route('trips.stores'))->assertForbidden();
    }

    // The Add stop box of a trip suggests stores like Add trip, for the depot too (who cannot upload trips).
    public function test_the_add_stop_box_searches_stores_for_whoever_may_add_a_stop(): void
    {
        $tripId = $this->trip();

        foreach (['manage trips', 'dispatch trips'] as $permission) {
            $this->actingAs($this->userWith($permission, 'view trips'))->getJson(route('trips.stops.find', [$tripId, 'q' => 'taguig']))
                ->assertOk()->assertJsonCount(1)->assertJsonPath('0.code', '100');
        }

        $this->actingAs($this->userWith('view trips'))->getJson(route('trips.stops.find', $tripId))->assertForbidden();
    }

    public function test_a_trip_added_by_hand_is_priced_and_opens_its_page(): void
    {
        $staff = $this->userWith('upload trips', 'view trips');
        $form = [
            'delivery_date' => '2026-12-20', 'depot_id' => $this->depotId, 'truck_id' => $this->truckId,
            'store_codes' => "100\n200, 100", 'call_time' => '6:00 AM', 'total_boxes' => 40,
        ];

        $this->actingAs($staff)->get(route('trips.create'))->assertOk()->assertSee('ABC 1234')
            ->assertSee('id="trip-stores"', false)->assertSee('data-max="100"', false);

        $response = $this->post(route('trips.store'), $form);
        $trip = DB::table('trips')->first();

        $response->assertRedirect(route('trips.show', $trip->id))->assertSessionHasNoErrors();
        $this->assertSame('pending', $trip->status);
        $this->assertSame($this->truckerId, (int) $trip->trucker_id);
        $this->assertSame($this->truckTypeId('L300'), (int) $trip->truck_type_id);
        $this->assertSame('6:00 AM', $trip->call_time);
        $this->assertSame(40, (int) $trip->total_boxes);
        // The repeated code is one stop; the trip takes the highest stop rate.
        $this->assertSame(2, DB::table('trip_stops')->where('trip_id', $trip->id)->count());
        $this->assertEquals(4400, $trip->rate);
        $this->get(route('trips.show', $trip->id))->assertOk();
    }

    public function test_a_trip_added_by_hand_names_what_is_wrong_and_saves_nothing(): void
    {
        $this->trip(['delivery_date' => '2026-12-20']);
        $this->actingAs($this->userWith('upload trips'));
        $form = ['delivery_date' => '2026-12-20', 'depot_id' => $this->depotId, 'truck_id' => $this->truckId, 'store_codes' => '100'];

        // Same truck, same day, the same trip number (an empty one is trip 1): refused.
        $this->post(route('trips.store'), ['trip_number' => '1'] + $form)->assertSessionHasErrors('truck_id');
        $this->post(route('trips.store'), ['delivery_date' => '2026-12-21', 'store_codes' => '100, 999'] + $form)->assertSessionHasErrors('store_codes');
        $this->post(route('trips.store'), ['store_codes' => ' '] + $form)->assertSessionHasErrors('store_codes');
        $this->post(route('trips.store'), ['depot_id' => 9999] + $form)->assertSessionHasErrors('depot_id');
        $this->assertSame(1, DB::table('trips')->count());

        // No number typed: the truck's next trip of the day, 2. The same stores again would be a copy.
        $this->post(route('trips.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('trips')->count());
        $this->assertSame('2', DB::table('trips')->orderByDesc('id')->value('trip_number'));
        $this->post(route('trips.store'), $form)->assertSessionHasErrors('store_codes');
        $this->post(route('trips.store'), ['trip_number' => '3'] + $form)->assertSessionHasErrors('store_codes');
        $this->post(route('trips.store'), ['store_codes' => '200'] + $form)->assertSessionHasNoErrors();
        $this->assertSame('3', DB::table('trips')->orderByDesc('id')->value('trip_number'));
        $this->assertSame(3, DB::table('trips')->count());
    }

    // Upload a CSV as the signed-in person and return the preview token.
    private function previewToken(string $csv, string $name = 'week.csv'): string
    {
        $response = $this->post(route('schedule.preview'), ['file' => UploadedFile::fake()->createWithContent($name, $csv)]);
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query['preview'];
    }

    public function test_a_checked_file_can_be_saved_as_a_draft_opened_later_and_submitted(): void
    {
        $csv = "delivery_date,depot,plate_number,store_code\n12/20/2026,STA ROSA,ABC 1234,100\n12/20/2026,STA ROSA,NOPE 999,200\n";
        $this->actingAs($this->userWith('upload trips'));
        $token = $this->previewToken($csv);

        // Saved with a problem row in it: nothing is made, the file is kept under its name.
        $this->post(route('schedule.drafts.store'), ['token' => $token])->assertRedirect(route('schedule.create'))->assertSessionHas('success');
        $this->assertSame(0, DB::table('trips')->count());
        $draft = DB::table('schedule_drafts')->sole();
        $this->assertSame('week.csv', $draft->name);
        $this->assertSame(2, (int) $draft->row_count);
        $this->get(route('schedule.create'))->assertOk()->assertSee('Saved drafts')->assertSee('week.csv');

        // Opening it checks the rows again and still shows the problem.
        $open = $this->get(route('schedule.drafts.open', $draft->id));
        parse_str(parse_url($open->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame((string) $draft->id, $query['draft']);
        $this->get(route('schedule.create', $query))->assertOk()->assertSee('Update draft')->assertSee('NOPE 999');

        // Saving again updates the same draft instead of adding another.
        $this->post(route('schedule.drafts.store'), ['token' => $query['preview'], 'draft' => $draft->id])->assertSessionHas('success');
        $this->assertSame(1, DB::table('schedule_drafts')->count());

        // A good file opened from a draft is submitted, and the draft is used up.
        $good = $this->previewToken("delivery_date,depot,plate_number,store_code\n12/20/2026,STA ROSA,ABC 1234,100\n");
        $this->post(route('schedule.drafts.store'), ['token' => $good, 'draft' => $draft->id]);
        $this->post(route('schedule.store'), ['token' => $good, 'draft' => $draft->id])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('trips')->count());
        $this->assertSame(0, DB::table('schedule_drafts')->count());
    }

    public function test_a_draft_belongs_to_the_person_who_saved_it(): void
    {
        $mine = $this->userWith('upload trips');
        $other = $this->userWith('upload trips');
        $this->actingAs($mine);
        $this->post(route('schedule.drafts.store'), ['token' => $this->previewToken("delivery_date,depot,plate_number,store_code\n12/20/2026,STA ROSA,ABC 1234,100\n", 'mine-only.csv')]);
        $id = DB::table('schedule_drafts')->value('id');
        $this->get(route('schedule.create'))->assertSee('mine-only.csv');

        $this->actingAs($other);
        $this->get(route('schedule.create'))->assertDontSee('mine-only.csv');
        $this->get(route('schedule.drafts.open', $id))->assertNotFound();
        $this->delete(route('schedule.drafts.destroy', $id))->assertNotFound();
        // Another person's id in the form updates nothing of theirs: it makes a new draft of the sender's own.
        $token = $this->previewToken("delivery_date,depot,plate_number,store_code\n12/21/2026,STA ROSA,ABC 1234,100\n");
        $this->post(route('schedule.drafts.store'), ['token' => $token, 'draft' => $id]);
        $this->assertSame(2, DB::table('schedule_drafts')->count());
        $this->assertSame(1, DB::table('schedule_drafts')->where('id', $id)->where('user_id', $mine->id)->count());

        $this->actingAs($mine)->delete(route('schedule.drafts.destroy', $id))->assertRedirect(route('schedule.create'));
        $this->assertSame(1, DB::table('schedule_drafts')->count());
    }

    public function test_a_person_keeps_a_limited_number_of_drafts(): void
    {
        $user = $this->userWith('upload trips');
        $this->actingAs($user);
        $token = $this->previewToken("delivery_date,depot,plate_number,store_code\n12/20/2026,STA ROSA,ABC 1234,100\n");

        for ($i = 0; $i < \App\Models\ScheduleDraft::MAX_PER_USER; $i++) {
            $this->post(route('schedule.drafts.store'), ['token' => $token]);
        }

        $this->post(route('schedule.drafts.store'), ['token' => $token])->assertSessionHasErrors('file');
        $this->assertSame(\App\Models\ScheduleDraft::MAX_PER_USER, DB::table('schedule_drafts')->count());
    }

    public function test_a_row_with_a_problem_can_be_fixed_on_the_preview_and_then_submitted(): void
    {
        $user = $this->userWith('upload trips');
        $this->actingAs($user);
        $token = $this->previewToken("delivery_date,depot,plate_number,store_code\n12/20/2026,STA ROSA,NOPE 999,100\n12/21/2026,STA ROSA,ABC 1234,100\n");

        // The wrong box is marked, and nothing can be submitted yet.
        $this->get(route('schedule.create', ['preview' => $token]))->assertOk()
            ->assertSee('value="NOPE 999"', false)->assertSee('aria-invalid="true"', false)->assertSee('Plate not in masterlist');

        $this->post(route('schedule.rows.update'), ['token' => $token, 'rows' => [2 => ['plate_number' => 'ABC 1234']]])
            ->assertRedirect(route('schedule.create', ['preview' => $token]))
            ->assertSessionHas('success', '1 row updated. Everything checks out.');

        $this->get(route('schedule.create', ['preview' => $token]))->assertOk()->assertDontSee('NOPE 999');
        $this->assertSame(0, DB::table('trips')->count(), 'editing the preview saves no trip');

        $this->post(route('schedule.store'), ['token' => $token])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('trips')->count());
    }

    public function test_a_stop_listed_on_several_rows_is_edited_and_removed_as_one(): void
    {
        $rows = array_map(fn (int $line) => [
            'delivery_date' => '12/20/2026', 'depot' => 'STA ROSA', 'plate_number' => 'ABC 1234', 'trip_number' => '', 'store_code' => '100', 'driver' => 'Joe', 'line' => $line,
        ], [2, 3, 4]);
        $rows[] = ['delivery_date' => '12/21/2026', 'depot' => 'STA ROSA', 'plate_number' => 'ABC 1234', 'trip_number' => '', 'store_code' => '100', 'driver' => '', 'line' => 5];

        // Only the shown row (line 2) is sent, yet its copies on lines 3 and 4 move with it; other columns are not editable.
        $moved = ScheduleImport::edit($rows, [2 => ['trip_number' => ' 2 ', 'driver' => 'Someone else']]);
        $this->assertSame(['2', '2', '2', ''], array_column($moved, 'trip_number'));
        $this->assertSame(['Joe', 'Joe', 'Joe', ''], array_column($moved, 'driver'));
        $this->assertCount(0, array_filter(ScheduleImport::check($moved), fn (array $row) => $row['repeat'] && $row['trip_number'] !== '2'));

        // Taking the stop out takes its copies out; a line that is not in the file is ignored.
        $this->assertSame([5], array_column(ScheduleImport::edit($rows, [], [2, 99]), 'line'));
    }

    public function test_the_button_to_press_next_hops_only_when_there_is_nothing_left_to_fix(): void
    {
        $this->actingAs($this->userWith('upload trips'));

        // Choosing the file: "Check the file" is the next thing to press.
        $this->get(route('schedule.create'))->assertOk()->assertSee('data-nudge', false);

        // A file with a bad row: Submit is off, so it does not call attention to itself.
        $bad = $this->previewToken("delivery_date,depot,plate_number,store_code\n12/20/2026,STA ROSA,NOPE 999,100\n");
        $page = $this->get(route('schedule.create', ['preview' => $bad]))->assertOk()->assertSee('Submit and tell truckers');
        $this->assertStringNotContainsString('data-nudge', $page->getContent());

        // A clean file: Submit is the next step.
        $good = $this->previewToken("delivery_date,depot,plate_number,store_code\n12/20/2026,STA ROSA,ABC 1234,100\n");
        $this->get(route('schedule.create', ['preview' => $good]))->assertOk()->assertSee('data-nudge="true"', false);
    }

    public function test_the_preview_edit_refuses_an_empty_schedule_an_expired_preview_and_other_peoples_previews(): void
    {
        $mine = $this->userWith('upload trips');
        $this->actingAs($mine);
        $token = $this->previewToken("delivery_date,depot,plate_number,store_code\n12/20/2026,STA ROSA,ABC 1234,100\n");

        // Everything removed: nothing is changed and the person is told why.
        $this->post(route('schedule.rows.update'), ['token' => $token, 'remove' => [2]])->assertSessionHasErrors('file');
        $this->get(route('schedule.create', ['preview' => $token]))->assertOk()->assertSee('value="ABC 1234"', false);

        $this->post(route('schedule.rows.update'), ['token' => $token, 'rows' => [2 => ['depot' => str_repeat('x', 101)]]])->assertSessionHasErrors('rows.2.depot');

        // Someone else's token is an expired one.
        $this->actingAs($this->userWith('upload trips'))
            ->post(route('schedule.rows.update'), ['token' => $token, 'rows' => [2 => ['plate_number' => 'XYZ 999']]])
            ->assertRedirect(route('schedule.create'))->assertSessionHasErrors('file');
        $this->actingAs($mine)->get(route('schedule.create', ['preview' => $token]))->assertSee('value="ABC 1234"', false);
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

    public function test_a_trip_with_no_stores_cannot_be_confirmed(): void
    {
        $empty = $this->trip();
        $full = $this->trip(['delivery_date' => '2026-12-05']);
        $this->withOneStop($full);
        $this->actingAs($this->userWith('view trips', 'confirm trips'));

        // The page draws the button off, and the server refuses it anyway (a hidden button is not the check).
        $this->get(route('trips.show', $empty))->assertOk()->assertSee('This trip has no stores yet.');
        $this->post(route('trips.confirm', $empty))->assertSessionHasErrors('trip');
        $this->assertSame('pending', DB::table('trips')->where('id', $empty)->value('status'));

        // In bulk the empty one is left out and the other goes through; it is not offered for ticking either.
        $this->get(route('trips.index', ['from' => '', 'to' => '']))->assertOk()->assertSee('Select all (1)');
        $this->post(route('trips.confirm-many'), ['trips' => [$empty, $full]])->assertSessionHas('success');
        $this->assertSame('pending', DB::table('trips')->where('id', $empty)->value('status'));
        $this->assertSame('confirmed', DB::table('trips')->where('id', $full)->value('status'));
    }

    public function test_a_rate_request_is_a_note_that_does_not_stop_the_trip(): void
    {
        $tripId = $this->trip();
        $this->withOneStop($tripId);
        $before = DB::table('trips')->value('rate');
        $staff = $this->userWith('view trips', 'confirm trips', 'manage trips', 'view rates');

        $this->actingAs($staff)->post(route('trips.ask-rate', $tripId), ['requested_rate' => 4200, 'reason' => 'Far'])->assertSessionHasNoErrors();

        // Still Pending, rate untouched, the request kept on the trip.
        $trip = DB::table('trips')->first();
        $this->assertSame('pending', $trip->status);
        $this->assertEquals($before, $trip->rate);
        $this->assertEquals(4200, $trip->requested_rate);
        $this->assertSame('Far', $trip->rate_request_reason);
        $this->get(route('trips.show', $tripId))->assertOk()->assertSee('The trucker asks for')->assertSee('data-action-bar', false);

        // The trucker confirms the trip as it is; the note stays for the bill.
        $this->post(route('trips.confirm', $tripId))->assertSessionHasNoErrors();
        $this->assertSame('confirmed', DB::table('trips')->value('status'));
        $this->assertEquals(4200, DB::table('trips')->value('requested_rate'));

        // It can be sent again, and there is no route that answers it on the trip any more.
        $this->post(route('trips.ask-rate', $tripId), ['requested_rate' => 4300, 'reason' => 'Fuel'])->assertSessionHasNoErrors();
        $this->assertEquals(4300, DB::table('trips')->value('requested_rate'));
        $this->assertFalse(Route::has('trips.answer-rate'));
    }

    public function test_unanswered_rate_requests_are_a_work_queue_line_and_a_filter_for_who_adjusts_bills(): void
    {
        $asked = $this->trip(['requested_rate' => 4200, 'rate_request_reason' => 'Far']);
        $this->trip(['delivery_date' => '2026-12-05']);
        $declined = $this->trip(['delivery_date' => '2026-12-06', 'status' => 'declined', 'requested_rate' => 4100]);
        $logistics = $this->userWith('view trips', 'manage trips', 'adjust bills', 'view rates');

        $line = fn ($user) => collect(WorkQueue::forUser($user)['lines'] ?? [])->firstWhere('status', 'rate_asked');

        $this->assertSame(1, $line($logistics)['count']);
        $this->assertSame(route('trips.index', ['rate' => 'asked']), $line($logistics)['url']);

        // The sticker in the corner follows the same line.
        $this->assertContains('Trips.rate_asked', collect(ActionStickers::forUser($logistics))->pluck('key')->all());

        // The list narrows to the trip that asked, and the declined one is not in it.
        $this->actingAs($logistics)->get(route('trips.index', ['rate' => 'asked']))->assertOk()
            ->assertSee('href="' . route('trips.show', $asked) . '"', false)
            ->assertDontSee('href="' . route('trips.show', $declined) . '"', false);

        // Not asked of someone who cannot adjust a bill, nor of someone who may not see rates.
        $this->assertNull($line($this->userWith('view trips', 'manage trips', 'view rates')));
        $this->assertNull($line($this->userWith('view trips', 'manage trips', 'adjust bills')));

        // Answered (the rate is set), and it is gone.
        $this->post(route('trips.rate', $asked), ['rate' => 4200])->assertSessionHasNoErrors();
        $this->assertNull($line($logistics));
    }
    public function test_what_the_trucker_owes_floats_in_an_action_bar_with_its_dialogs_outside_it(): void
    {
        $tripId = $this->trip();
        $this->withOneStop($tripId);
        $staff = $this->userWith('view trips', 'confirm trips', 'view rates');

        $html = $this->actingAs($staff)->get(route('trips.show', $tripId))->assertOk()
            ->assertSee('Will you do this trip?')->getContent();

        // Both modals come after the bar: a sticky bar is a stacking context and would trap them under the top bar.
        $bar = strpos($html, 'data-action-bar');
        $this->assertNotFalse($bar);
        $this->assertSame(1, substr_count($html, 'data-action-bar'));
        $this->assertGreaterThan($bar, strpos($html, 'data-overlay="decline"'));
        // Asking for another rate is not an answer the bar owes: its button sits by the rate, above the bar, and its modal exists.
        $this->assertNotFalse(strpos($html, 'data-overlay="ask-rate"'));
        $this->assertLessThan($bar, strpos($html, "'open-modal', 'ask-rate'"));

        // Once confirmed there is nothing left to ask of the trucker, but the rate can still be asked for until the trip is billed.
        $this->post(route('trips.confirm', $tripId))->assertSessionHasNoErrors();
        $this->get(route('trips.show', $tripId))->assertOk()->assertDontSee('data-action-bar', false)->assertSee("'open-modal', 'ask-rate'", false);

        DB::table('trips')->where('id', $tripId)->update(['bill_id' => null, 'status' => 'closed']);
        $this->get(route('trips.show', $tripId))->assertOk()->assertSee("'open-modal', 'ask-rate'", false);
    }

    public function test_a_typed_rate_over_the_limit_is_refused(): void
    {
        $tripId = $this->trip();
        $this->actingAs($this->userWith('view trips', 'confirm trips', 'manage trips', 'view rates'));
        $before = DB::table('trips')->value('rate');

        foreach ([3600000, 0, 100.555] as $rate) {
            $this->post(route('trips.rate', $tripId), ['rate' => $rate])->assertSessionHasErrors('rate');
        }

        $this->post(route('trips.ask-rate', $tripId), ['requested_rate' => 3600000, 'reason' => 'Far'])->assertSessionHasErrors('requested_rate');
        $this->assertEquals($before, DB::table('trips')->value('rate'));

        $this->post(route('trips.rate', $tripId), ['rate' => Trip::MAX_RATE])->assertSessionHasNoErrors();
        $this->assertEquals(Trip::MAX_RATE, DB::table('trips')->value('rate'));
    }

    public function test_dispatch_refuses_anything_that_is_not_a_drawn_png(): void
    {
        $tripId = $this->trip(['status' => 'confirmed']);

        $this->actingAs($this->userWith('view trips', 'dispatch trips'))
            ->post(route('trips.dispatch', $tripId), ['signature' => 'data:image/png;base64,' . base64_encode('<?php echo 1;')])
            ->assertSessionHasErrors('signature');

        $this->assertSame('confirmed', DB::table('trips')->value('status'));
    }

    public function test_a_confirmed_trip_floats_a_button_that_goes_to_the_dispatch_card(): void
    {
        $tripId = $this->trip(['status' => 'confirmed']);

        // The depot sees the bar and the card it points at (data-dispatch-card), nobody else does.
        $this->actingAs($this->userWith('view trips', 'dispatch trips'))->get(route('trips.show', $tripId))
            ->assertOk()->assertSee('Ready to dispatch')->assertSee('data-dispatch-jump', false)
            ->assertSee('data-dispatch-card', false)->assertSee('id="dispatch-section"', false);

        $this->actingAs($this->userWith('view trips'))->get(route('trips.show', $tripId))
            ->assertOk()->assertDontSee('data-dispatch-jump', false)->assertDontSee('Ready to dispatch');

        // Once it is on the road there is nothing left to dispatch.
        DB::table('trips')->where('id', $tripId)->update(['status' => 'dispatched']);
        $this->actingAs($this->userWith('view trips', 'dispatch trips'))->get(route('trips.show', $tripId))
            ->assertOk()->assertDontSee('data-dispatch-jump', false);
    }

    // Sending a truck out is asked about once the driver has signed (the form's data-confirm, ui/work.js), and a trip the trucker
    // has not confirmed says so in the question.
    public function test_dispatching_asks_for_confirmation_and_names_an_unconfirmed_trip(): void
    {
        $confirmed = $this->trip(['status' => 'confirmed']);
        $pending = $this->trip(['status' => 'pending', 'delivery_date' => '2026-12-05']);
        array_map(fn (int $id) => $this->withOneStop($id), [$confirmed, $pending]);
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));

        $this->get(route('trips.show', $confirmed))->assertOk()
            ->assertSee('data-confirm-title="Dispatch this truck?"', false)->assertSee('data-confirm-yes="Dispatch"', false)
            ->assertSee('leaves with 1 store.', false)->assertDontSee('Not confirmed by trucker&quot; and the trucker is told', false);

        $this->get(route('trips.show', $pending))->assertOk()
            ->assertSee('leaves with 1 store.', false)->assertSee('The trucker has not confirmed it: the trip is tagged', false);
    }

    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private function withOneStop(int $tripId): void
    {
        DB::table('trip_stops')->insert([
            'trip_id' => $tripId, 'store_id' => DB::table('stores')->value('id'), 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04',
        ]);
    }

    public function test_the_depot_can_dispatch_a_pending_trip_and_it_is_tagged(): void
    {
        Storage::fake('local');
        $tripId = $this->trip(['status' => 'pending']);
        $this->withOneStop($tripId);
        $depot = $this->userWith('view trips', 'dispatch trips');
        $account = $this->userWith('view trips', 'confirm trips');
        $account->forceFill(['trucker_id' => $this->truckerId])->save();

        // The page offers it, with the warning and the box that has to be ticked.
        $this->actingAs($depot)->get(route('trips.show', $tripId))
            ->assertOk()->assertSee('data-dispatch-card', false)->assertSee('name="without_confirmation"', false)->assertSee('Dispatch it without the trucker');

        // Without the tick nothing moves, and the signature is not kept.
        $this->post(route('trips.dispatch', $tripId), ['signature' => self::PNG])->assertSessionHasErrors('trip')->assertSessionMissing('celebrate');
        $this->assertSame('pending', DB::table('trips')->where('id', $tripId)->value('status'));
        $this->assertSame([], Storage::disk('local')->allFiles('signatures'));

        $this->post(route('trips.dispatch', $tripId), ['signature' => self::PNG, 'without_confirmation' => '1'])->assertSessionHasNoErrors()->assertSessionHas('celebrate', 'trip-dispatched');

        $trip = DB::table('trips')->where('id', $tripId)->first();
        $this->assertSame('dispatched', $trip->status);
        $this->assertTrue((bool) $trip->dispatched_unconfirmed);
        $this->assertNull($trip->confirmed_at);

        // The tag shows on the trip and in the list, and the company is told (the queue runs inline in tests).
        $this->get(route('trips.show', $tripId))->assertOk()->assertSee('Not confirmed by trucker');
        $this->get(route('trips.index', ['from' => '', 'to' => '']))->assertOk()->assertSee('Not confirmed by trucker');
        $this->assertTrue(DB::table('user_notifications')->where('user_id', $account->id)->where('type', 'trip_dispatched_unconfirmed')->exists());
    }

    public function test_the_trucker_cannot_confirm_a_trip_that_was_dispatched_without_it(): void
    {
        $tripId = $this->trip(['status' => 'dispatched', 'dispatched_unconfirmed' => true]);
        $account = $this->userWith('view trips', 'confirm trips');
        $account->forceFill(['trucker_id' => $this->truckerId])->save();

        // The tag shows, but there is no Confirm button or bar: the truck is already out.
        $this->actingAs($account)->get(route('trips.show', $tripId))
            ->assertOk()->assertSee('Not confirmed by trucker')->assertDontSee('Confirm this trip')->assertDontSee(route('trips.confirm', $tripId), false)->assertDontSee('Decline this trip');
        $this->get(route('trips.index', ['from' => '', 'to' => '']))->assertOk()->assertSee('Not confirmed by trucker')->assertDontSee(route('trips.confirm', $tripId), false);

        // A posted confirm is refused and nothing is kept.
        $this->post(route('trips.confirm', $tripId))->assertSessionHasErrors('trip');
        $trip = DB::table('trips')->where('id', $tripId)->first();
        $this->assertSame('dispatched', $trip->status);
        $this->assertNull($trip->confirmed_at);
        $this->assertNull($trip->confirmed_by);
        $this->assertTrue((bool) $trip->dispatched_unconfirmed);
    }

    public function test_a_trip_that_was_dispatched_the_usual_way_cannot_be_confirmed_again(): void
    {
        $tripId = $this->trip(['status' => 'dispatched', 'confirmed_at' => now(), 'dispatched_unconfirmed' => false]);
        $account = $this->userWith('view trips', 'confirm trips');
        $account->forceFill(['trucker_id' => $this->truckerId])->save();

        $this->actingAs($account)->post(route('trips.confirm', $tripId))->assertSessionHasErrors('trip');
        $this->assertNull(DB::table('trips')->where('id', $tripId)->value('confirmed_by'));
    }

    public function test_a_confirmed_trip_dispatched_the_usual_way_has_no_tag(): void
    {
        Storage::fake('local');
        $tripId = $this->trip(['status' => 'confirmed']);
        $this->withOneStop($tripId);

        $this->actingAs($this->userWith('view trips', 'dispatch trips'))
            ->post(route('trips.dispatch', $tripId), ['signature' => self::PNG])->assertSessionHasNoErrors();

        $this->assertFalse((bool) DB::table('trips')->where('id', $tripId)->value('dispatched_unconfirmed'));
        $this->actingAs($this->userWith('view trips'))->get(route('trips.show', $tripId))->assertOk()->assertDontSee('Not confirmed by trucker');
    }

    public function test_only_a_pending_or_confirmed_trip_can_be_dispatched(): void
    {
        Storage::fake('local');
        $depot = $this->userWith('view trips', 'dispatch trips');

        foreach (['declined', 'cancelled'] as $status) {
            $tripId = $this->trip(['status' => $status]);
            $this->withOneStop($tripId);

            $this->actingAs($depot)->post(route('trips.dispatch', $tripId), ['signature' => self::PNG, 'without_confirmation' => '1'])->assertSessionHasErrors('trip');
            $this->assertSame($status, DB::table('trips')->where('id', $tripId)->value('status'));
        }

        // Without a stop there is nothing to send out.
        $empty = $this->trip(['status' => 'pending', 'truck_id' => $this->truckId]);
        $this->actingAs($depot)->post(route('trips.dispatch', $empty), ['signature' => self::PNG, 'without_confirmation' => '1'])->assertSessionHasErrors('trip');
    }

    public function test_dispatching_an_unconfirmed_trip_needs_the_dispatch_permission(): void
    {
        $tripId = $this->trip(['status' => 'pending']);
        $this->withOneStop($tripId);

        $this->actingAs($this->userWith('view trips', 'manage trips', 'confirm trips'))
            ->post(route('trips.dispatch', $tripId), ['signature' => self::PNG, 'without_confirmation' => '1'])->assertForbidden();
        $this->actingAs($this->userWith('view trips'))->get(route('trips.show', $tripId))->assertOk()->assertDontSee('data-dispatch-card', false);
    }

    public function test_answers_can_be_saved_in_part_and_closing_saves_them_in_one_press(): void
    {
        $tripId = $this->trip(['status' => 'dispatched']);
        $stops = DB::table('stores')->orderBy('code')->pluck('id')->map(fn ($storeId) => DB::table('trip_stops')->insertGetId([
            'trip_id' => $tripId, 'store_id' => $storeId, 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04',
        ]))->all();
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));

        $this->post(route('trips.results', $tripId), ['results' => [$stops[0] => 'served']])->assertSessionHasNoErrors();
        $this->get(route('trips.show', $tripId))->assertOk()->assertSee('1 served · 0 backload · 0 cancelled · 1 not answered');

        // The served store has no file yet: a delivery needs its proof, so it does not close (nothing is kept).
        $this->post(route('trips.close', $tripId), ['results' => [$stops[1] => 'backload'], 'remarks' => [$stops[1] => 'Store closed']])
            ->assertSessionHasErrors('trip');
        $this->assertSame('dispatched', DB::table('trips')->where('id', $tripId)->value('status'));
        $this->get(route('trips.show', $tripId))->assertOk()->assertSee('Upload a file for every Served store first');

        $this->proofFor($stops[0]);
        $this->post(route('trips.close', $tripId), ['results' => [$stops[1] => 'backload'], 'remarks' => [$stops[1] => 'Store closed']])
            ->assertSessionHasNoErrors();

        $this->assertSame('closed', DB::table('trips')->where('id', $tripId)->value('status'));
        $this->assertSame(['served', 'backload'], DB::table('trip_stops')->where('trip_id', $tripId)->orderBy('id')->pluck('result')->all());
        $this->assertSame('Backload: Store closed', DB::table('trip_stops')->whereNull('trip_id')->value('remarks'));
    }

    public function test_the_trip_closes_by_itself_when_the_last_store_is_answered(): void
    {
        $tripId = $this->trip(['status' => 'dispatched']);
        [$first, $second] = DB::table('stores')->orderBy('code')->limit(2)->pluck('id')->map(fn ($storeId) => DB::table('trip_stops')->insertGetId([
            'trip_id' => $tripId, 'store_id' => $storeId, 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04',
        ]))->all();
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));
        $this->proofFor($first);

        // One store answered, one not: only saved.
        $this->post(route('trips.results', $tripId), ['results' => [$first => 'served']])->assertSessionHas('success', 'Delivery results saved.')->assertSessionMissing('celebrate');
        $this->assertSame('dispatched', DB::table('trips')->where('id', $tripId)->value('status'));

        // The last answer, a backload, closes it with no Close trip press; the backload waits for a truck as it does when closed by hand.
        $this->post(route('trips.results', $tripId), ['results' => [$second => 'backload'], 'remarks' => [$second => 'Store closed']])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Every store is answered, so the trip is closed.')->assertSessionHas('celebrate', 'trip-closed');

        $this->assertSame('closed', DB::table('trips')->where('id', $tripId)->value('status'));
        $this->assertNotNull(DB::table('trips')->where('id', $tripId)->value('closed_at'));
        $this->assertSame('Backload: Store closed', DB::table('trip_stops')->whereNull('trip_id')->value('remarks'));
        $this->assertSame(1, DB::table('trip_stops')->whereNull('trip_id')->count());

        // A closed trip is not saved over a second time.
        $this->post(route('trips.results', $tripId), ['results' => [$first => 'backload']])->assertSessionHasErrors('trip');
        $this->assertSame('served', DB::table('trip_stops')->where('id', $first)->value('result'));
    }

    public function test_answers_that_leave_something_missing_are_saved_and_the_trip_stays_open(): void
    {
        $tripId = $this->trip(['status' => 'dispatched']);
        [$served, $cancelled] = DB::table('stores')->orderBy('code')->limit(2)->pluck('id')->map(fn ($storeId) => DB::table('trip_stops')->insertGetId([
            'trip_id' => $tripId, 'store_id' => $storeId, 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04',
        ]))->all();
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));

        // Everything is answered, but a Served store has no file: the answers are kept, the message says what is left.
        $this->post(route('trips.results', $tripId), ['results' => [$served => 'served', $cancelled => 'cancelled'], 'remarks' => [$cancelled => 'Shop closed']])
            ->assertSessionHasNoErrors()->assertSessionMissing('celebrate')
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'not closed yet') && str_contains($message, 'Upload a file for every Served store'));
        $this->assertSame('dispatched', DB::table('trips')->where('id', $tripId)->value('status'));
        $this->assertSame(['served', 'cancelled'], DB::table('trip_stops')->where('trip_id', $tripId)->orderBy('id')->pluck('result')->all());

        // The file comes, and the next save closes it.
        $this->proofFor($served);
        $this->post(route('trips.results', $tripId))->assertSessionHas('celebrate', 'trip-closed');
        $this->assertSame('closed', DB::table('trips')->where('id', $tripId)->value('status'));
    }

    public function test_a_trip_that_was_never_started_does_not_close_by_itself(): void
    {
        \App\Models\Setting::set(\App\Models\Setting::MAPS_STARTED, '1');
        $driver = (int) DB::table('drivers')->insertGetId(['code' => 'TST-D001', 'trucker_id' => $this->truckerId, 'name' => 'Pedro Cruz', 'role' => 'Driver']);
        $tripId = $this->trip(['status' => 'dispatched', 'driver_id' => $driver]);
        $stop = DB::table('trip_stops')->insertGetId(['trip_id' => $tripId, 'store_id' => DB::table('stores')->where('code', '100')->value('id'), 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04']);
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));
        $this->proofFor($stop);

        $this->post(route('trips.results', $tripId), ['results' => [$stop => 'served']])
            ->assertSessionHasNoErrors()->assertSessionMissing('celebrate')
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'Start trip'));
        $this->assertSame('dispatched', DB::table('trips')->where('id', $tripId)->value('status'));
        $this->assertSame('served', DB::table('trip_stops')->where('id', $stop)->value('result'));

        DB::table('trips')->where('id', $tripId)->update(['started_at' => now()]);
        $this->post(route('trips.results', $tripId))->assertSessionHas('celebrate', 'trip-closed');
        $this->assertSame('closed', DB::table('trips')->where('id', $tripId)->value('status'));
    }

    public function test_a_cancelled_store_stays_on_the_trip_with_a_note_and_leaves_its_rate(): void
    {
        $tripId = $this->trip(['status' => 'dispatched', 'rate' => 5000]);
        [$near, $far] = DB::table('stores')->orderBy('code')->limit(2)->pluck('id')->map(fn ($storeId, $i) => DB::table('trip_stops')->insertGetId([
            'trip_id' => $tripId, 'store_id' => $storeId, 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04', 'rate' => $i === 0 ? 3850 : 5000, 'rate_basis' => 'Test price',
        ]))->all();
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));
        $this->proofFor($near);

        $this->post(route('trips.results', $tripId), ['results' => [$far => 'lost']])->assertSessionHasErrors('results.' . $far);

        // The page offers it, and a cancelled store without a reason does not close the trip.
        $this->get(route('trips.show', $tripId))->assertOk()->assertSee('Nothing delivered');
        $this->post(route('trips.close', $tripId), ['results' => [$near => 'served', $far => 'cancelled']])->assertSessionHasErrors('trip');
        $this->assertSame('dispatched', DB::table('trips')->where('id', $tripId)->value('status'));

        $this->post(route('trips.close', $tripId), ['results' => [$near => 'served', $far => 'cancelled'], 'remarks' => [$far => 'Store was closed for renovation']])
            ->assertSessionHasNoErrors();

        // It stays on the trip as a record: it does not go to the waiting stops, and the trip is paid the other store's rate.
        $this->assertSame('closed', DB::table('trips')->where('id', $tripId)->value('status'));
        $this->assertSame(['served', 'cancelled'], DB::table('trip_stops')->where('trip_id', $tripId)->orderBy('id')->pluck('result')->all());
        $this->assertSame(0, DB::table('trip_stops')->whereNull('trip_id')->count());
        $this->assertEquals(3850, DB::table('trips')->where('id', $tripId)->value('rate'));
        $this->assertEquals(5000, DB::table('trip_stops')->where('id', $far)->value('rate'));
    }

    public function test_the_message_after_an_action_offers_the_next_page_only_to_who_may_open_it(): void
    {
        $tripId = $this->trip();
        $this->withOneStop($tripId);
        $this->actingAs($this->userWith('view trips', 'confirm trips'));

        $this->from(route('trips.show', $tripId))->post(route('trips.confirm', $tripId))
            ->assertSessionHas('toast_link', ['label' => 'View trips', 'url' => route('trips.index')]);
        // The page it lands on draws the button, and hands it to the in-place toast.
        $this->get(route('trips.show', $tripId))
            ->assertSee('data-link-url="' . route('trips.index') . '"', false)
            ->assertSee('data-link-label="View trips"', false);

        $this->actingAs($this->userWith('view trips', 'manage trips'))->post(route('trips.cancel', $tripId), ['reason' => 'No truck'])
            ->assertSessionHas('toast_link', ['label' => 'View trips', 'url' => route('trips.index')]);

        $dispatched = $this->trip(['status' => 'dispatched']);
        $stopId = DB::table('trip_stops')->insertGetId([
            'trip_id' => $dispatched, 'store_id' => DB::table('stores')->value('id'), 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04',
        ]);
        $this->actingAs($this->userWith('view trips', 'dispatch trips'))->post(route('trips.close', $dispatched), ['results' => [$stopId => 'backload']])
            ->assertSessionHas('toast_link', ['label' => 'View trips', 'url' => route('trips.index')]);
    }

    public function test_the_stores_of_a_cancelled_trip_do_not_go_to_the_waiting_stops(): void
    {
        $tripId = $this->trip();
        $stopId = DB::table('trip_stops')->insertGetId([
            'trip_id' => $tripId, 'store_id' => DB::table('stores')->value('id'), 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04',
        ]);
        $this->actingAs($this->userWith('view trips', 'manage trips'));

        $this->post(route('trips.cancel', $tripId), ['reason' => 'No truck'])->assertSessionHas('success', 'Trip cancelled.');

        $this->assertSame($tripId, (int) DB::table('trip_stops')->where('id', $stopId)->value('trip_id'));
        $this->assertCount(0, $this->get(route('trips.unassigned'))->assertOk()->viewData('stops'));
    }

    public function test_a_trip_can_be_cancelled_with_its_stores_put_in_the_waiting_stops(): void
    {
        $tripId = $this->trip();
        $stopId = DB::table('trip_stops')->insertGetId([
            'trip_id' => $tripId, 'store_id' => DB::table('stores')->value('id'), 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04', 'remarks' => 'Fragile',
        ]);
        $this->actingAs($this->userWith('view trips', 'manage trips'));

        $this->post(route('trips.cancel', $tripId), ['reason' => 'No truck', 'stores' => 'waiting'])
            ->assertSessionHas('success', 'Trip cancelled. Its stores are waiting for a truck.')
            ->assertSessionHas('toast_link', ['label' => 'View waiting stops', 'url' => route('trips.unassigned')]);

        // The cancelled trip keeps its own record, and a copy waits for a truck.
        $this->assertSame('cancelled', DB::table('trips')->where('id', $tripId)->value('status'));
        $this->assertSame($tripId, (int) DB::table('trip_stops')->where('id', $stopId)->value('trip_id'));
        $waiting = $this->get(route('trips.unassigned'))->assertOk()->viewData('stops');
        $this->assertCount(1, $waiting);
        $this->assertSame('Fragile', $waiting->first()->remarks);
    }

    public function test_cancelling_refuses_an_unknown_choice_for_the_stores(): void
    {
        $tripId = $this->trip();
        $this->actingAs($this->userWith('view trips', 'manage trips'));

        $this->post(route('trips.cancel', $tripId), ['reason' => 'No truck', 'stores' => 'delete'])->assertSessionHasErrors('stores');
        $this->assertSame('pending', DB::table('trips')->where('id', $tripId)->value('status'));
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
            ->assertSessionHas('success', '2 stops put on the trip. 1 was left as it is: it has moved on, or the trip already has the store.')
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

    // Removing a stop from a trip: by default it waits for another truck; "removed" takes it off and keeps it on record
    // under Sent away (a soft delete), out of the waiting list and its counts, and Put back returns it to the waiting list.
    public function test_a_stop_is_removed_to_the_waiting_list_or_removed_and_kept_on_record(): void
    {
        $tripId = $this->trip(['status' => 'confirmed']);
        [$taguig, $tagaytay] = DB::table('stores')->orderBy('code')->pluck('id')->all();
        $stop = fn (int $storeId) => DB::table('trip_stops')->insertGetId([
            'trip_id' => $tripId, 'store_id' => $storeId, 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04',
        ]);
        [$first, $second] = [$stop($taguig), $stop($tagaytay)];
        $user = $this->userWith('view trips', 'manage trips');
        $this->actingAs($user);

        // The page offers both choices.
        $this->get(route('trips.show', $tripId))->assertOk()->assertSee('Put it in the waiting stops')->assertSee('Remove it');

        // No choice = the old behaviour.
        $this->delete(route('trips.stops.destroy', [$tripId, $first]))->assertSessionHas('success', 'Stop removed. It is waiting for a truck.');
        $row = DB::table('trip_stops')->where('id', $first)->first();
        $this->assertNull($row->trip_id);
        $this->assertNull($row->disposition);
        $this->assertSame(1, Trip::unassignedCount());

        // Removed: off the trip, not waiting, on record with who and the note.
        $this->delete(route('trips.stops.destroy', [$tripId, $second]), ['how' => 'removed', 'note' => '  Wrong store  '])
            ->assertSessionHas('success', 'Stop removed. It is kept under Sent away on the waiting stops.');
        $row = DB::table('trip_stops')->where('id', $second)->first();
        $this->assertNull($row->trip_id);
        $this->assertSame('removed', $row->disposition);
        $this->assertSame('Wrong store', $row->disposition_note);
        $this->assertSame($user->id, (int) $row->disposed_by);
        $this->assertSame(1, Trip::unassignedCount());
        $this->assertSame(0, Trip::assignStops(Trip::find($tripId), [$second]));
        $this->get(route('trips.unassigned'))->assertOk()->assertDontSee('Tagaytay Store');
        $this->get(route('trips.unassigned', ['view' => 'sent']))->assertOk()->assertSee('Removed from a trip')->assertSee('Wrong store')->assertSee('Put back');

        // Put back: it waits for a truck again.
        $this->post(route('stops.undispose'), ['stops' => [$second]]);
        $this->assertSame(2, Trip::unassignedCount());

        // Anything else is refused and nothing moves.
        $third = $stop($tagaytay);
        $this->delete(route('trips.stops.destroy', [$tripId, $third]), ['how' => 'vanish'])->assertSessionHasErrors('how');
        $this->assertSame($tripId, (int) DB::table('trip_stops')->where('id', $third)->value('trip_id'));
    }

    public function test_waiting_stops_go_to_transpotify_or_back_to_the_farm_and_leave_the_list(): void
    {
        $tripId = $this->trip(['rate' => null]);
        [$taguig, $tagaytay] = DB::table('stores')->orderBy('code')->pluck('id')->all();
        $farm = (int) DB::table('depots')->insertGetId(['name' => 'Farm depot']);
        $waiting = fn (int $storeId) => DB::table('trip_stops')->insertGetId([
            'trip_id' => null, 'store_id' => $storeId, 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-01',
        ]);
        [$first, $second] = [$waiting($taguig), $waiting($tagaytay)];
        $user = $this->userWith('view trips', 'manage trips');
        $this->actingAs($user);

        // Transpotify: no depot is kept, the note is trimmed.
        $this->post(route('stops.dispose'), ['stops' => [$first], 'how' => 'transpotify', 'depot_id' => $farm, 'note' => '  Booking 55  '])
            ->assertSessionHas('success', '1 stop sent to Transpotify.');
        $row = DB::table('trip_stops')->where('id', $first)->first();
        $this->assertSame('transpotify', $row->disposition);
        $this->assertNull($row->disposition_depot_id);
        $this->assertSame('Booking 55', $row->disposition_note);
        $this->assertSame($user->id, (int) $row->disposed_by);

        // It left the waiting list and cannot be put on a trip, but is on record under Sent away.
        $this->get(route('trips.unassigned'))->assertOk()->assertDontSee('Taguig Store')->assertSee('Tagaytay Store');
        $this->assertSame(1, Trip::unassignedByDepot()->sum('total'));
        $this->assertSame([$second], Trip::unassignedStops()->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(0, Trip::assignStops(Trip::find($tripId), [$first]));
        $this->get(route('trips.unassigned', ['view' => 'sent']))->assertOk()
            ->assertSee('Sent to Transpotify')->assertSee('Booking 55')->assertSee('Put back');

        // Back to the farm needs a depot that exists; it is kept for that choice only.
        $this->post(route('stops.dispose'), ['stops' => [$second], 'how' => 'returned'])->assertSessionHasErrors('depot_id');
        $this->post(route('stops.dispose'), ['stops' => [$second], 'how' => 'returned', 'depot_id' => 99999])->assertSessionHasErrors('depot_id');
        $this->post(route('stops.dispose'), ['stops' => [$second], 'how' => 'elsewhere'])->assertSessionHasErrors('how');
        $this->post(route('stops.dispose'), ['stops' => [$second], 'how' => 'returned', 'depot_id' => $farm])
            ->assertSessionHas('success', '1 stop returned to the farm.');
        $this->assertSame($farm, (int) DB::table('trip_stops')->where('id', $second)->value('disposition_depot_id'));
        $this->get(route('trips.unassigned', ['view' => 'sent']))->assertSee('Returned to farm → Farm depot', false);

        // One already sent away is left alone and refused; nothing ticked is refused.
        $this->post(route('stops.dispose'), ['stops' => [$first], 'how' => 'transpotify'])->assertSessionHasErrors('stops');
        $this->post(route('stops.dispose'), ['how' => 'transpotify'])->assertSessionHasErrors('stops');

        // A stop on a trip is not waiting: it cannot be sent away.
        $onTrip = DB::table('trip_stops')->insertGetId(['trip_id' => $tripId, 'store_id' => $taguig, 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-01']);
        $this->post(route('stops.dispose'), ['stops' => [$onTrip], 'how' => 'transpotify'])->assertSessionHasErrors('stops');

        // Put back: waiting again, with no trace of where it went.
        $this->post(route('stops.undispose'), ['stops' => [$first, $second]])->assertSessionHas('success', '2 stops are waiting for a truck again.');
        $this->assertNull(DB::table('trip_stops')->where('id', $second)->value('disposition'));
        $this->assertNull(DB::table('trip_stops')->where('id', $second)->value('disposition_depot_id'));
        $this->assertSame(2, Trip::unassignedByDepot()->sum('total'));
        $this->post(route('stops.undispose'), ['stops' => [$first]])->assertSessionHasErrors('stops');
    }

    public function test_the_stores_of_a_trip_backloaded_whole_wait_together_under_that_trip(): void
    {
        $tripId = $this->trip(['status' => 'dispatched']);
        $stops = DB::table('stores')->orderBy('code')->limit(2)->pluck('id')->map(fn ($storeId) => DB::table('trip_stops')->insertGetId([
            'trip_id' => $tripId, 'store_id' => $storeId, 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04',
        ]))->all();
        $this->actingAs($this->userWith('view trips', 'manage trips', 'dispatch trips'));

        $this->post(route('trips.close', $tripId), ['results' => array_fill_keys($stops, 'backload')])->assertSessionHasNoErrors();

        // Each waiting copy remembers the trip it came back from.
        $this->assertSame([$tripId, $tripId], DB::table('trip_stops')->whereNull('trip_id')->pluck('backload_of_trip_id')->map(fn ($id) => (int) $id)->all());

        // With no open trip at the depot the header offers only Send all elsewhere; with one it can assign all of them.
        $this->get(route('trips.unassigned'))->assertOk()->assertSee('Whole trip backloaded')->assertSee('Send all elsewhere')->assertDontSee('Assign all');
        $this->trip();
        $page = $this->get(route('trips.unassigned'))->assertOk()->assertSee('Assign all');
        $blocks = $page->viewData('blocks');
        $this->assertCount(1, $blocks);
        $this->assertSame($tripId, (int) $blocks->first()->trip->id);
        $this->assertCount(2, $blocks->first()->stops);

        // Sent away is a record: no groups there.
        $this->assertCount(0, $this->get(route('trips.unassigned', ['view' => 'sent']))->assertOk()->viewData('blocks'));
    }

    public function test_a_trip_backloaded_only_in_part_does_not_group_its_stores(): void
    {
        $tripId = $this->trip(['status' => 'dispatched']);
        [$served, $back] = DB::table('stores')->orderBy('code')->limit(2)->pluck('id')->map(fn ($storeId) => DB::table('trip_stops')->insertGetId([
            'trip_id' => $tripId, 'store_id' => $storeId, 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04',
        ]))->all();
        $this->actingAs($this->userWith('view trips', 'manage trips', 'dispatch trips'));
        $this->proofFor($served);

        $this->post(route('trips.close', $tripId), ['results' => [$served => 'served', $back => 'backload']])->assertSessionHasNoErrors();

        $page = $this->get(route('trips.unassigned'))->assertOk()->assertDontSee('Whole trip backloaded');
        $this->assertCount(1, $page->viewData('blocks'));
        $this->assertNull($page->viewData('blocks')->first()->trip);
    }

    public function test_the_waiting_stops_button_shows_how_many_stops_wait(): void
    {
        $this->trip();
        $store = DB::table('stores')->value('id');
        $stop = fn (array $extra = []) => DB::table('trip_stops')->insertGetId($extra + [
            'trip_id' => null, 'store_id' => $store, 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-01',
        ]);
        $this->actingAs($this->userWith('view trips', 'manage trips'));

        // Nothing waits: no number.
        $this->assertSame(0, $this->get(route('trips.index'))->assertOk()->viewData('waitingStops'));

        // Two wait; one sent to Transpotify is not counted.
        $stop();
        $stop();
        $stop(['disposition' => 'transpotify']);
        $this->assertSame(2, $this->get(route('trips.index'))->assertOk()->viewData('waitingStops'));
        $this->assertSame(2, Trip::unassignedCount());
    }

    public function test_a_store_the_trip_already_has_stays_waiting(): void
    {
        $tripId = $this->trip(['rate' => null]);
        $storeId = (int) DB::table('stores')->orderBy('code')->value('id');
        $stop = fn () => DB::table('trip_stops')->insertGetId([
            'trip_id' => null, 'store_id' => $storeId, 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-01', 'remarks' => 'Backload: closed',
        ]);
        [$first, $second] = [$stop(), $stop()];
        $this->actingAs($this->userWith('view trips', 'manage trips'));

        // Two ticked copies of one store: one goes, one waits.
        $this->post(route('stops.assign-many'), ['trip_id' => $tripId, 'stops' => [$first, $second]])
            ->assertSessionHas('success', '1 stop put on the trip. 1 was left as it is: it has moved on, or the trip already has the store.');
        $this->assertSame(1, DB::table('trip_stops')->where('trip_id', $tripId)->where('store_id', $storeId)->count());
        $this->assertNull(DB::table('trip_stops')->where('id', $second)->value('trip_id'));

        // A third copy, ticked later or put on one by one: the trip has the store, so it is refused.
        $third = $stop();
        $this->post(route('stops.assign-many'), ['trip_id' => $tripId, 'stops' => [$third]])->assertSessionHasErrors('trip');
        $this->post(route('stops.assign', $third), ['trip_id' => $tripId])->assertSessionHasErrors();
        $this->assertSame(1, DB::table('trip_stops')->where('trip_id', $tripId)->where('store_id', $storeId)->count());
    }

    public function test_ticked_pending_trips_are_confirmed_together(): void
    {
        $first = $this->trip();
        $second = $this->trip(['delivery_date' => '2026-12-05', 'rate' => null]);
        $declined = $this->trip(['delivery_date' => '2026-12-06', 'status' => 'declined']);
        $untouched = $this->trip(['delivery_date' => '2026-12-07']);
        array_map(fn (int $id) => $this->withOneStop($id), [$first, $second, $untouched]);
        $user = $this->userWith('view trips', 'confirm trips');
        $this->actingAs($user);

        $this->get(route('trips.index', ['from' => '', 'to' => '']))->assertOk()->assertSee('Select all (3)');
        $this->post(route('trips.confirm-many'), ['trips' => [$first, $second, $declined]])
            ->assertSessionHas('success', '2 trips confirmed. 1 was left as it is: it has moved on.')
            ->assertSessionHas('celebrate', 'trip-confirmed');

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
        array_map(fn (int $id) => $this->withOneStop($id), [$own, $theirs]);
        $account = $this->userWith('confirm trips');
        $account->forceFill(['trucker_id' => $this->truckerId])->save();

        $this->actingAs($account)->post(route('trips.confirm-many'), ['trips' => [$own, $theirs]])->assertSessionHasNoErrors();

        $this->assertSame('confirmed', DB::table('trips')->where('id', $own)->value('status'));
        $this->assertSame('pending', DB::table('trips')->where('id', $theirs)->value('status'));
    }

    public function test_select_all_reaches_pending_trips_on_other_pages(): void
    {
        foreach (range(1, 25) as $day) {
            $this->withOneStop($this->trip(['delivery_date' => sprintf('2026-11-%02d', $day)]));
        }

        $other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking']);
        $this->withOneStop($this->trip(['trucker_id' => $other]));
        $account = $this->userWith('confirm trips');
        $account->forceFill(['trucker_id' => $this->truckerId])->save();
        $this->actingAs($account);

        // 20 on the page, the other 5 ride along; the other company's is in neither.
        $page = $this->get(route('trips.index', ['from' => '', 'to' => '']))->assertOk()->assertSee('Select all (25)')->assertSee('5 on other pages');
        $ids = $page->viewData('trips')->getCollection()->pluck('id')->merge($page->viewData('elsewhere')->pluck('id'))->all();

        $this->assertCount(25, array_unique($ids));
        $this->post(route('trips.confirm-many'), ['trips' => $ids])->assertSessionHas('success', '25 trips confirmed.');
        $this->assertSame(1, DB::table('trips')->where('status', 'pending')->count());

        // The list's filters narrow what "all" means.
        $this->assertCount(0, $this->get(route('trips.index', ['search' => 'nothing']))->viewData('elsewhere'));
    }

    public function test_a_trucker_names_the_driver_of_one_trip_and_the_truck_keeps_its_usual_driver(): void
    {
        $usual = (int) DB::table('drivers')->insertGetId(['code' => 'TST-D001', 'trucker_id' => $this->truckerId, 'name' => 'Pedro Cruz', 'role' => 'Driver']);
        $cover = (int) DB::table('drivers')->insertGetId(['code' => 'TST-D002', 'trucker_id' => $this->truckerId, 'name' => 'Juan Lopez', 'role' => 'Driver']);
        DB::table('trucks')->where('id', $this->truckId)->update(['driver_id' => $usual]);
        $tripId = $this->trip(['driver_id' => $usual]);
        $account = $this->userWith('confirm trips');
        $account->forceFill(['trucker_id' => $this->truckerId])->save();

        $this->actingAs($account)->get(route('trips.show', $tripId))->assertOk()->assertSee('Driver for this trip')->assertSee('Juan Lopez');
        $this->post(route('trips.driver', $tripId), ['driver_id' => $cover])->assertSessionHasNoErrors()->assertSessionHas('success', 'Driver saved.');

        $this->assertSame($cover, (int) DB::table('trips')->where('id', $tripId)->value('driver_id'));
        // Only this trip: the truck's usual driver is as it was, and the next trip starts from it.
        $this->assertSame($usual, (int) DB::table('trucks')->where('id', $this->truckId)->value('driver_id'));

        // Cleared again.
        $this->post(route('trips.driver', $tripId), ['driver_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('trips')->where('id', $tripId)->value('driver_id'));
    }

    public function test_the_driver_of_a_trip_is_one_of_the_trips_own_companys_drivers(): void
    {
        $other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking']);
        $theirDriver = (int) DB::table('drivers')->insertGetId(['code' => 'OTH-D001', 'trucker_id' => $other, 'name' => 'Not Ours', 'role' => 'Driver']);
        $helper = (int) DB::table('drivers')->insertGetId(['code' => 'TST-D003', 'trucker_id' => $this->truckerId, 'name' => 'Helper Man', 'role' => 'Crew']);
        $own = $this->trip();
        $theirs = $this->trip(['trucker_id' => $other]);
        $account = $this->userWith('confirm trips');
        $account->forceFill(['trucker_id' => $this->truckerId])->save();

        $this->actingAs($account);
        $this->post(route('trips.driver', $own), ['driver_id' => $theirDriver])->assertSessionHasErrors('driver_id');
        $this->post(route('trips.driver', $own), ['driver_id' => $helper])->assertSessionHasErrors('driver_id');
        // Another company's trip does not exist for this account.
        $this->post(route('trips.driver', $theirs), ['driver_id' => $theirDriver])->assertNotFound();

        $this->assertNull(DB::table('trips')->where('id', $own)->value('driver_id'));
        $this->assertNull(DB::table('trips')->where('id', $theirs)->value('driver_id'));
    }

    public function test_the_driver_of_a_trip_is_refused_once_it_is_closed_and_on_our_own_trucks(): void
    {
        $driver = (int) DB::table('drivers')->insertGetId(['code' => 'TST-D001', 'trucker_id' => $this->truckerId, 'name' => 'Pedro Cruz', 'role' => 'Driver']);
        $closed = $this->trip(['status' => 'closed']);
        $internal = $this->trip(['is_internal' => true, 'status' => 'confirmed']);
        $staff = $this->userWith('view trips', 'manage trips');

        $this->actingAs($staff)->post(route('trips.driver', $closed), ['driver_id' => $driver])->assertSessionHasErrors('trip');
        $this->post(route('trips.driver', $internal), ['driver_id' => $driver])->assertSessionHasErrors('trip');
        $this->assertSame(0, DB::table('trips')->whereNotNull('driver_id')->count());

        // No pick is offered where it would be refused.
        $this->get(route('trips.show', $closed))->assertOk()->assertDontSee('Driver for this trip');

        // Logistics can name the driver of an open trip too.
        $open = $this->trip();
        $this->post(route('trips.driver', $open), ['driver_id' => $driver])->assertSessionHasNoErrors();
        $this->assertSame($driver, (int) DB::table('trips')->where('id', $open)->value('driver_id'));
    }

    public function test_a_trip_that_was_never_started_cannot_be_closed_while_start_trip_is_on(): void
    {
        \App\Models\Setting::set(\App\Models\Setting::MAPS_STARTED, '1');
        $driver = (int) DB::table('drivers')->insertGetId(['code' => 'TST-D001', 'trucker_id' => $this->truckerId, 'name' => 'Pedro Cruz', 'role' => 'Driver']);
        $tripId = $this->trip(['status' => 'dispatched', 'driver_id' => $driver]);
        DB::table('trip_stops')->insert(['trip_id' => $tripId, 'store_id' => DB::table('stores')->where('code', '100')->value('id'), 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04', 'created_at' => now(), 'updated_at' => now()]);
        $stop = (int) DB::table('trip_stops')->value('id');
        $staff = $this->userWith('view trips', 'dispatch trips');

        // The page says why, and the button is off.
        $this->actingAs($staff)->get(route('trips.show', $tripId))->assertOk()
            ->assertSee('Waiting for the driver to press Start trip')->assertSee('data-needs-start', false);

        // The server refuses too, and keeps nothing of the answers.
        $this->post(route('trips.close', $tripId), ['results' => [$stop => 'served']])->assertSessionHasErrors('trip');
        $this->assertSame('dispatched', DB::table('trips')->where('id', $tripId)->value('status'));
        $this->assertNull(DB::table('trip_stops')->where('id', $stop)->value('result'));

        // Once the driver has started it, it closes.
        DB::table('trips')->where('id', $tripId)->update(['started_at' => now()]);
        $this->proofFor($stop);
        $this->post(route('trips.close', $tripId), ['results' => [$stop => 'served']])->assertSessionHasNoErrors();
        $this->assertSame('closed', DB::table('trips')->where('id', $tripId)->value('status'));
    }

    public function test_a_trip_closes_without_a_start_when_the_button_is_off_or_nobody_can_press_it(): void
    {
        $staff = $this->userWith('view trips', 'dispatch trips');
        $driver = (int) DB::table('drivers')->insertGetId(['code' => 'TST-D001', 'trucker_id' => $this->truckerId, 'name' => 'Pedro Cruz', 'role' => 'Driver']);
        $stop = fn (int $tripId) => DB::table('trip_stops')->insertGetId(['trip_id' => $tripId, 'store_id' => DB::table('stores')->where('code', '100')->value('id'), 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04', 'created_at' => now(), 'updated_at' => now()]);

        // The button is off (the default): the rule is off.
        $off = $this->trip(['status' => 'dispatched', 'driver_id' => $driver]);
        $offStop = $stop($off);
        $this->proofFor($offStop);
        $this->actingAs($staff)->post(route('trips.close', $off), ['results' => [$offStop => 'served']])->assertSessionHasNoErrors()
            ->assertSessionHas('celebrate', 'trip-closed');
        $this->assertSame('closed', DB::table('trips')->where('id', $off)->value('status'));

        // The button is on, but the trip has no driver, so nobody could press it.
        \App\Models\Setting::set(\App\Models\Setting::MAPS_STARTED, '1');
        $none = $this->trip(['status' => 'dispatched', 'truck_id' => DB::table('trucks')->insertGetId(['plate_number' => 'NODRV 1', 'trucker_id' => $this->truckerId, 'truck_type_id' => $this->truckTypeId('L300')])]);
        $noneStop = $stop($none);
        $this->proofFor($noneStop);
        $this->post(route('trips.close', $none), ['results' => [$noneStop => 'served']])->assertSessionHasNoErrors();
        $this->assertSame('closed', DB::table('trips')->where('id', $none)->value('status'));
    }

    // The layout hands the milestone to ui/celebrate.js, and only beside a success: an error never celebrates.
    public function test_the_flash_carries_the_celebration_only_with_a_success(): void
    {
        $this->actingAs($this->userWith('view trips'));

        $this->withSession(['success' => 'Trip closed.', 'celebrate' => 'trip-closed'])->get(route('trips.index'))
            ->assertOk()->assertSee('data-celebrate="trip-closed"', false);
        $this->flushSession();
        $this->withSession(['error' => 'No.', 'celebrate' => 'trip-closed'])->get(route('trips.index'))
            ->assertOk()->assertDontSee('data-celebrate', false);
    }

    // With more of the same work waiting, the effect stays and offers the next one from the person's own work queue; with
    // nothing left (or nothing they may do) it only celebrates.
    public function test_the_celebration_offers_the_next_trip_only_while_one_is_waiting(): void
    {
        $first = $this->trip();
        $second = $this->trip(['delivery_date' => '2026-12-05']);
        array_map(fn (int $id) => $this->withOneStop($id), [$first, $second]);
        $account = $this->userWith('view trips', 'confirm trips');
        $account->forceFill(['trucker_id' => $this->truckerId])->save();
        $this->actingAs($account);

        $this->post(route('trips.confirm', $first))->assertSessionHas('celebrate', 'trip-confirmed');
        $this->get(route('trips.index'))->assertOk()
            ->assertSee('data-next-label="Confirm another trip"', false)->assertSee('data-next-count="1"', false)
            ->assertSee('data-next-url="' . route('trips.index', ['status' => 'pending']) . '"', false);

        $this->post(route('trips.confirm', $second));
        $this->get(route('trips.index'))->assertOk()->assertSee('data-celebrate="trip-confirmed"', false)->assertDontSee('data-next-url', false);
    }

    public function test_the_depot_is_offered_the_next_truck_to_dispatch(): void
    {
        $first = $this->trip(['status' => 'confirmed']);
        $second = $this->trip(['status' => 'confirmed', 'delivery_date' => '2026-12-05']);
        array_map(fn (int $id) => $this->withOneStop($id), [$first, $second]);
        $this->actingAs($this->userWith('view trips', 'dispatch trips'));

        $this->post(route('trips.dispatch', $first), ['signature' => self::PNG])->assertSessionHas('celebrate', 'trip-dispatched');
        $this->get(route('trips.index'))->assertOk()
            ->assertSee('data-next-label="Dispatch another truck"', false)
            ->assertSee('data-next-url="' . route('trips.index', ['status' => 'confirmed']) . '"', false);

        // Someone who cannot dispatch is never pointed at that queue.
        $this->actingAs($this->userWith('view trips'))->withSession(['success' => 'Truck dispatched.', 'celebrate' => 'trip-dispatched'])
            ->get(route('trips.index'))->assertOk()->assertDontSee('data-next-url', false);
    }

    public function test_every_trip_action_needs_its_permission(): void
    {
        $tripId = $this->trip();
        $this->actingAs($this->userWith('view trips'));

        foreach (['confirm', 'driver', 'decline', 'ask-rate', 'rate', 'reassign', 'cancel', 'stops.store', 'dispatch', 'results', 'close'] as $action) {
            $this->post(route('trips.' . $action, $tripId))->assertForbidden();
        }

        $this->post(route('trips.confirm-many'), ['trips' => [$tripId]])->assertForbidden();
        $this->delete(route('trips.stops.destroy', [$tripId, 1]))->assertForbidden();
        $this->get(route('trips.stops.find', $tripId))->assertForbidden();
        $this->post(route('stops.assign', 1))->assertForbidden();
        $this->post(route('stops.assign-many'))->assertForbidden();
        $this->post(route('stops.dispose'))->assertForbidden();
        $this->post(route('stops.undispose'))->assertForbidden();
        $this->get(route('trips.unassigned'))->assertForbidden();
        $this->get(route('schedule.create'))->assertForbidden();
        $this->get(route('schedule.template'))->assertForbidden();
        $this->post(route('schedule.preview'))->assertForbidden();
        $this->post(route('schedule.store'))->assertForbidden();
        $this->post(route('schedule.rows.update'))->assertForbidden();
        $this->post(route('schedule.drafts.store'))->assertForbidden();
        $this->get(route('schedule.drafts.open', 1))->assertForbidden();
        $this->delete(route('schedule.drafts.destroy', 1))->assertForbidden();
        $this->get(route('trips.create'))->assertForbidden();
        $this->get(route('trips.stores'))->assertForbidden();
        $this->post(route('trips.store'))->assertForbidden();

        $this->actingAs($this->userWith());
        $this->get(route('trips.index'))->assertForbidden();
        $this->get(route('trips.show', $tripId))->assertForbidden();
        $this->get(route('trips.signature', $tripId))->assertForbidden();
    }
}
