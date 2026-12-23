<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Trip;
use App\Models\User;
use App\Support\BillFlow;
use App\Support\BillStatement;
use App\Support\BosExport;
use Database\Seeders\BusinessRoleSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

class BillingFlowTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->seed(BusinessRoleSeeder::class);
        $this->makeTruckingData();
        Storage::fake('local');
        $this->travelTo('2026-12-09 09:00:00'); // a Wednesday
    }

    public function test_the_whole_process_from_schedule_to_payment(): void
    {
        $logistics = $this->person('Logistics');
        $depot = $this->person('Depot');
        $manager = $this->person('Manager');
        $finance = $this->person('Finance');
        $trucker = $this->person('Trucker', $this->truckerId);

        // 1-2. Logistics uploads the schedule.
        $csv = "delivery_date,depot,plate_number,store_code,total_boxes\n12/4/2026,STA ROSA,ABC 1234,100,50\n12/4/2026,STA ROSA,ABC 1234,100,\n12/4/2026,STA ROSA,ABC 1234,200,\n";
        $preview = $this->actingAs($logistics)->post(route('schedule.preview'), ['file' => UploadedFile::fake()->createWithContent('schedule.csv', $csv)]);
        parse_str(parse_url($preview->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->get(route('schedule.create', $query))->assertOk()->assertSee('Everything checks out.');
        $this->post(route('schedule.store'), ['token' => $query['preview']])->assertRedirect()->assertSessionHas('celebrate', 'schedule-saved');

        $trip = DB::table('trips')->sole();
        $this->assertSame('pending', $trip->status);
        // The repeated row is one stop, and the trip takes the higher of the two prices.
        $this->assertSame(2, DB::table('trip_stops')->where('trip_id', $trip->id)->count());
        $this->assertEquals(4400, $trip->rate);

        // 3. The trucker confirms.
        $this->actingAs($trucker)->post(route('trips.confirm', $trip->id))->assertSessionHasNoErrors();

        // 4. The depot dispatches (signature), marks the stores and closes.
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
        $this->actingAs($depot)->post(route('trips.dispatch', $trip->id), ['signature' => $png])->assertSessionHasNoErrors();
        $stops = DB::table('trip_stops')->where('trip_id', $trip->id)->pluck('id');
        $this->post(route('trips.close', $trip->id))->assertSessionHasErrors('trip');
        $this->post(route('trips.results', $trip->id), ['results' => [$stops[0] => 'served', $stops[1] => 'backload']])->assertSessionHasNoErrors();
        $this->proofFor($stops[0]);
        $this->post(route('trips.close', $trip->id))->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('trip_stops')->whereNull('trip_id')->count(), 'The backload waits for a new truck.');

        // 5. The Wednesday run.
        $this->artisan('bills:generate')->assertSuccessful();
        $bill = DB::table('bills')->sole();
        $this->assertSame('TST000001', $bill->number);
        $this->assertEquals(4400, $bill->subtotal);
        $this->assertEquals(528, $bill->vat_amount);
        $this->assertEquals(4928, $bill->total);
        $this->assertEquals(88, $bill->wtax_amount);

        // 6-9. Trucker, Logistics, Manager, Finance.
        $this->step($trucker, $bill->id, 'confirm', 'for_logistics');
        $this->step($logistics, $bill->id, 'approve', 'for_manager');
        $this->step($manager, $bill->id, 'final-approve', 'for_check');
        $this->step($finance, $bill->id, 'check', 'awaiting_si');

        // 10. The invoice.
        $this->step($trucker, $bill->id, 'invoice', 'for_process', ['si_number' => '0148', 'invoice' => [UploadedFile::fake()->image('si.jpg'), UploadedFile::fake()->create('page2.pdf', 20, 'application/pdf')]]);

        // 11. BOS file, RFP number, release.
        $rows = BosExport::rows();
        $this->assertCount(2, $rows);
        $this->assertStringStartsWith('TST000001 12/04/2026 - 12/04/2026', $rows[1][10]);
        $this->assertSame('TST000001', $rows[1][19]);
        $this->assertEquals(4400, $rows[1][12]);
        $this->actingAs($finance)->get(route('bills.bos-export'))->assertOk()->assertDownload();
        // No going on without the RFP number.
        $this->actingAs($finance)->post(route('bills.process', $bill->id))->assertSessionHasErrors('rfp_number');
        $this->step($finance, $bill->id, 'process', 'for_release', ['rfp_number' => '88808']);
        $this->step($finance, $bill->id, 'release', 'for_closing');

        // 12. The trucker has the money.
        $this->step($trucker, $bill->id, 'receive', 'closed');
        $this->assertSame(9, DB::table('bill_events')->where('bill_id', $bill->id)->count());

        // Every page of the finished flow renders.
        $this->actingAs($finance)->get(route('bills.index'))->assertOk()->assertSee('TST000001');
        $this->get(route('bills.show', $bill->id))->assertOk()->assertSee('4,928.00')
            // Each invoice file is there as a small preview, not only as a link.
            ->assertSee('<img src="' . route('bills.invoice-file', [$bill->id, 0]) . '"', false)
            ->assertSee(route('bills.invoice-file', [$bill->id, 1]), false);
        $this->get(route('bills.invoice-file', [$bill->id, 1]))->assertOk();
        $this->get(route('bills.invoice-file', [$bill->id, 2]))->assertNotFound();
        $this->actingAs($depot)->get(route('trips.show', $trip->id))->assertOk();
        $this->actingAs($logistics)->get(route('trips.unassigned'))->assertOk();
        $this->actingAs($trucker)->get(route('dashboard'))->assertOk();
    }

    public function test_rfp_numbers_are_saved_for_many_bills_at_once(): void
    {
        $first = $this->billedTrip(1000);
        $second = $this->billedTrip(2000);
        $third = $this->billedTrip(3000);
        DB::table('bills')->whereIn('id', [$first, $third])->update(['status' => 'for_process']);
        DB::table('bills')->where('id', $second)->update(['status' => 'for_release']);
        $finance = $this->person('Finance');

        $this->actingAs($finance)->get(route('bills.index'))->assertOk()->assertSee('RFP numbers (3)');
        $this->get(route('bills.rfp'))->assertOk()->assertSee(['TST000001', 'TST000002', 'TST000003']);
        $this->post(route('bills.rfp.store'), ['rfp' => [$first => '']])->assertSessionHasErrors('rfp');

        // The empty box is skipped.
        $this->post(route('bills.rfp.store'), ['rfp' => [$first => '501', $second => '502', $third => '']])
            ->assertSessionHasNoErrors()->assertSessionHas('success', '2 RFP numbers saved.');

        $bills = DB::table('bills')->orderBy('id')->get();
        $this->assertSame(['501', '502', null], $bills->pluck('rfp_number')->all());
        $this->assertSame(['for_release', 'for_release', 'for_process'], $bills->pluck('status')->all());
        $this->get(route('bills.rfp'))->assertDontSee('TST000001')->assertSee('TST000003');

        // A number already there is not written over, and a bill not yet in BOS takes none.
        DB::table('bills')->where('id', $third)->update(['status' => 'awaiting_si']);
        $this->post(route('bills.rfp.store'), ['rfp' => [$first => '999', $third => '503']])->assertSessionHasErrors('rfp');
        $this->assertSame(['501', '502', null], DB::table('bills')->orderBy('id')->pluck('rfp_number')->all());
    }

    public function test_each_bill_row_has_a_print_and_download_menu(): void
    {
        $billId = $this->billedTrip(1000);

        // Beside the row's link (a link cannot hold a button), never fetched by the soft navigation.
        $this->actingAs($this->person('Finance'))->get(route('bills.index'))->assertOk()
            ->assertSee('aria-label="Print or download TST000001"', false)
            ->assertSee('href="' . route('bills.print', $billId) . '" target="_blank"', false)
            ->assertSee('href="' . route('bills.pdf', $billId) . '" data-soft-nav="off"', false)
            ->assertSee('href="' . route('bills.excel', $billId) . '" data-soft-nav="off"', false)
            // Each asks first (ui/work.js), saying which bill and what will happen.
            ->assertSee('data-confirm="TST000001, ₱', false)
            ->assertSee('data-confirm-title="Print this bill?"', false)
            ->assertSee('data-confirm-yes="Download"', false);

        // Under the total: whose move it is, in one word (Finance has nothing to do on a bill the trucker has not confirmed).
        $this->get(route('bills.index'))->assertSee('Waiting on Trucker')->assertDontSee('Your turn');

        // A trucker gets the menu for their own bills too, and sees the bill is theirs to confirm.
        $this->actingAs($this->person('Trucker', $this->truckerId))->get(route('bills.index'))->assertOk()
            ->assertSee('href="' . route('bills.pdf', $billId) . '"', false)
            ->assertSee('Your turn')->assertDontSee('Waiting on');
    }

    public function test_the_message_after_a_bill_step_links_to_the_bills(): void
    {
        $billId = $this->billedTrip(1000);

        $this->actingAs($this->person('Trucker', $this->truckerId))->post(route('bills.confirm', $billId))
            ->assertSessionHas('toast_link', ['label' => 'View bills', 'url' => route('bills.index')]);
    }

    public function test_an_invoice_takes_no_more_than_the_file_limit_and_only_pictures_or_pdfs(): void
    {
        $billId = $this->billedTrip(1000);
        DB::table('bills')->where('id', $billId)->update(['status' => 'awaiting_si']);
        $this->actingAs($this->person('Trucker', $this->truckerId));

        $many = array_map(fn ($i) => UploadedFile::fake()->image("si{$i}.jpg"), range(0, Bill::INVOICE_FILES_MAX));
        $this->post(route('bills.invoice', $billId), ['si_number' => '1', 'invoice' => $many])->assertSessionHasErrors('invoice');
        $this->post(route('bills.invoice', $billId), ['si_number' => '1', 'invoice' => [
            UploadedFile::fake()->image('si.jpg'), UploadedFile::fake()->create('notes.txt', 1, 'text/plain'),
        ]])->assertSessionHasErrors('invoice.1');

        $this->assertSame('awaiting_si', DB::table('bills')->value('status'));
        $this->assertSame([], Storage::disk('local')->allFiles('invoices'));
    }

    public function test_the_invoice_dialog_hints_at_its_send_button_once_a_file_is_picked(): void
    {
        $billId = $this->billedTrip(1000);
        DB::table('bills')->where('id', $billId)->update(['status' => 'awaiting_si']);

        // ui/work.js turns the hint on when a file is in; the markup only says which button it is for.
        $this->actingAs($this->person('Trucker', $this->truckerId))->get(route('bills.show', $billId))
            ->assertOk()->assertSee('data-nudge-on-file', false);
    }

    public function test_monday_to_wednesday_deliveries_are_billed_the_following_wednesday(): void
    {
        $this->assertSame(['2026-12-03', '2026-12-06'], $this->period());

        // Thursday and Sunday of last week, then Monday and Wednesday of this one.
        foreach (['2026-12-03', '2026-12-06', '2026-12-07', '2026-12-09'] as $day) {
            $this->trip(['status' => 'closed', 'rate' => 1000, 'delivery_date' => $day]);
        }

        $billed = fn () => DB::table('trips')->whereNotNull('bill_id')->orderBy('delivery_date')->pluck('delivery_date')
            ->map(fn ($date) => substr($date, 0, 10))->all();

        $this->artisan('bills:generate')->assertSuccessful();
        $this->assertSame(['2026-12-03', '2026-12-06'], $billed());

        $this->travelTo('2026-12-16 06:00:00'); // the following Wednesday
        $this->artisan('bills:generate')->assertSuccessful();
        $this->assertSame(['2026-12-03', '2026-12-06', '2026-12-07', '2026-12-09'], $billed());
    }

    public function test_a_trip_outside_the_billing_days_is_pointed_out_and_can_be_billed_by_hand(): void
    {
        Setting::setBilling(Setting::BILLING_INCLUDE_OLDER, '0');
        $this->trip(['status' => 'closed', 'rate' => 1000, 'delivery_date' => '2026-12-02']);
        $logistics = $this->person('Logistics');

        $this->actingAs($logistics)->get(route('bills.index'))->assertOk()->assertSee('1 closed trip delivered before Dec 3 is not billed yet.');

        $this->post(route('bills.generate'), ['from' => '2026-12-07', 'to' => '2026-12-06'])->assertSessionHasErrors('from');
        $this->post(route('bills.generate'), ['from' => '2026-12-01', 'to' => '2026-12-06'])->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('bills')->count());
        $this->get(route('bills.index'))->assertDontSee('not billed yet');
    }

    public function test_the_billing_days_come_from_system_configuration(): void
    {
        Setting::setBilling(Setting::BILLING_FROM_DAY, '1');
        Setting::setBilling(Setting::BILLING_TO_DAY, '6');
        $this->assertSame(['2026-11-30', '2026-12-05'], $this->period());

        // Run on the same weekday as the last day: that day is not over, so it is last week's.
        Setting::setBilling(Setting::BILLING_TO_DAY, '3');
        $this->assertSame(['2026-11-30', '2026-12-02'], $this->period());

        // One day only.
        Setting::setBilling(Setting::BILLING_FROM_DAY, '3');
        $this->assertSame(['2026-12-02', '2026-12-02'], $this->period());
    }

    public function test_with_the_switch_off_only_the_billing_days_are_taken(): void
    {
        Setting::setBilling(Setting::BILLING_INCLUDE_OLDER, '0');
        $this->trip(['status' => 'closed', 'rate' => 1000, 'delivery_date' => '2026-12-02']);

        $this->artisan('bills:generate')->expectsOutputToContain('1 trip(s) delivered before 2026-12-03 are still not billed.')->assertSuccessful();

        $this->assertNull(DB::table('trips')->value('bill_id'));
    }

    public function test_the_schedule_runs_on_the_chosen_day(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'bills:generate'));

        $this->assertSame('0 6 * * *', $event->expression);
        $this->assertTrue($event->filtersPass($this->app), 'Wednesday is the default');

        $this->travelTo('2026-12-11 06:00:00'); // Friday
        $this->assertFalse($event->filtersPass($this->app));

        Setting::setBilling(Setting::BILLING_RUN_DAY, '5');
        $this->assertTrue($event->filtersPass($this->app));
    }

    public function test_request_adjustment_returns_the_bill_and_resubmit_starts_the_approvals_again(): void
    {
        $billId = $this->billedTrip(4000);
        $logistics = $this->person('Logistics');
        $trucker = $this->person('Trucker', $this->truckerId);
        $tripId = DB::table('trips')->value('id');

        // A reason is required.
        $this->actingAs($trucker)->post(route('bills.request-adjustment', $billId))->assertSessionHasErrors('reason');
        $this->step($trucker, $billId, 'request-adjustment', 'returned', ['reason' => 'Rate is wrong']);

        $this->actingAs($logistics)->get(route('bills.show', $billId))->assertOk()->assertSee('Save adjustment');
        $this->post(route('bills.trips.rate', [$billId, $tripId]), ['rate' => 3500])->assertSessionHasNoErrors();
        $this->assertEquals(3920, DB::table('bills')->value('total'));

        $this->step($logistics, $billId, 'resubmit', 'waiting_trucker', ['reason' => 'Rate fixed']);
    }

    public function test_a_trip_rate_request_is_answered_on_the_bill_before_the_trucker_confirms_it(): void
    {
        $billId = $this->billedTrip(4000);
        $logistics = $this->person('Logistics');
        $trucker = $this->person('Trucker', $this->truckerId);
        $tripId = DB::table('trips')->value('id');
        DB::table('trips')->where('id', $tripId)->update(['requested_rate' => 3500, 'rate_request_reason' => 'Far away']);

        $this->assertSame('waiting_trucker', DB::table('bills')->value('status'));

        // Both see the request on the bill; only Logistics gets the rate form.
        $this->actingAs($trucker)->get(route('bills.show', $billId))->assertOk()->assertSee('Rate request')->assertSee('Far away')->assertDontSee('Save rate');
        $this->actingAs($logistics)->get(route('bills.show', $billId))->assertOk()->assertSee('Rate request')->assertSee("'open-modal', 'rate-{$tripId}'", false)
            // One button per trip; the choices (keep, accept, another amount) are in its dialog.
            ->assertSee('Accept ₱3,500.00')->assertSee('Keep ₱4,000.00')->assertSee('Or set another amount');

        $this->post(route('bills.trips.rate', [$billId, $tripId]), ['rate' => 3500])->assertSessionHasNoErrors();

        $trip = DB::table('trips')->first();
        $this->assertEquals(3500, $trip->rate);
        $this->assertNull($trip->requested_rate);
        $this->assertNull($trip->rate_request_reason);
        $this->assertSame(Trip::BASIS_REQUESTED, $trip->rate_basis);
        $this->assertEquals(3920, DB::table('bills')->value('total'));
        $this->assertSame('waiting_trucker', DB::table('bills')->value('status'));
        $this->assertSame('Rate changed', DB::table('bill_events')->latest('id')->value('action'));

        // Nothing to answer now, and the same rate again is not a change.
        $this->post(route('bills.trips.rate', [$billId, $tripId]), ['rate' => 3500])->assertSessionHasErrors('bill');
    }

    public function test_keeping_the_rate_answers_a_request_without_changing_the_bill(): void
    {
        $billId = $this->billedTrip(4000);
        $tripId = DB::table('trips')->value('id');
        DB::table('trips')->where('id', $tripId)->update(['requested_rate' => 5000, 'rate_request_reason' => 'Fuel']);
        $total = DB::table('bills')->value('total');

        $this->actingAs($this->person('Logistics'))->post(route('bills.trips.rate', [$billId, $tripId]), ['rate' => 4000])->assertSessionHasNoErrors();

        $this->assertEquals(4000, DB::table('trips')->value('rate'));
        $this->assertNull(DB::table('trips')->value('requested_rate'));
        $this->assertEquals($total, DB::table('bills')->value('total'));
        $this->assertSame('Rate request kept', DB::table('bill_events')->latest('id')->value('action'));
    }

    public function test_a_rate_on_the_bill_is_closed_once_the_trucker_has_confirmed_it(): void
    {
        $billId = $this->billedTrip(4000);
        $tripId = DB::table('trips')->value('id');
        $logistics = $this->person('Logistics');

        foreach (['for_logistics', 'for_manager', 'for_check', 'awaiting_si'] as $status) {
            DB::table('bills')->where('id', $billId)->update(['status' => $status]);

            $this->actingAs($logistics)->post(route('bills.trips.rate', [$billId, $tripId]), ['rate' => 3500])->assertSessionHasErrors('bill');
            $this->assertEquals(4000, DB::table('trips')->value('rate'));
        }
    }
    // The "well done" effect (ui/celebrate.js) is asked for by a flash key: a step forward gets the small one, paying
    // the bill the big one, and a step back (returned, disapproved) none.
    public function test_a_bill_step_asks_for_the_celebration_only_when_it_moves_forward(): void
    {
        $billId = $this->billedTrip(1000);
        $trucker = $this->person('Trucker', $this->truckerId);

        DB::table('bills')->where('id', $billId)->update(['status' => 'for_logistics']);
        $this->actingAs($this->person('Logistics'))->post(route('bills.approve', $billId))->assertSessionHas('celebrate', 'bill-step');

        DB::table('bills')->where('id', $billId)->update(['status' => 'for_closing']);
        $this->actingAs($trucker)->post(route('bills.receive', $billId))->assertSessionHas('celebrate', 'bill-closed');

        DB::table('bills')->where('id', $billId)->update(['status' => 'waiting_trucker']);
        $this->actingAs($trucker)->post(route('bills.request-adjustment', $billId), ['reason' => 'Rate is wrong'])->assertSessionMissing('celebrate');
        $this->assertSame('returned', DB::table('bills')->value('status'));
    }

    // The next bill waiting in the same step is offered beside Continue; once none is left, only the celebration.
    public function test_a_bill_step_offers_the_next_bill_waiting_in_the_same_step(): void
    {
        $billId = $this->billedTrip(1000);
        $copy = (array) DB::table('bills')->find($billId);
        unset($copy['id']);
        $copy['number'] = 'TST000099';
        $otherId = DB::table('bills')->insertGetId($copy);
        DB::table('bills')->whereIn('id', [$billId, $otherId])->update(['status' => 'for_logistics']);
        $logistics = $this->person('Logistics');

        $this->actingAs($logistics)->post(route('bills.approve', $billId))->assertSessionHas('celebrate_from', 'for_logistics');
        $this->get(route('bills.index'))->assertOk()
            ->assertSee('data-next-label="Approve another bill"', false)->assertSee('data-next-count="1"', false)
            ->assertSee('data-next-url="' . route('bills.index', ['status' => 'for_logistics']) . '"', false);

        $this->post(route('bills.approve', $otherId));
        $this->get(route('bills.index'))->assertOk()->assertSee('data-celebrate="bill-step"', false)->assertDontSee('data-next-url', false);
    }

    public function test_only_the_trucker_step_can_request_an_adjustment(): void
    {
        $billId = $this->billedTrip(1000);

        foreach (['for_logistics' => 'Logistics', 'for_manager' => 'Manager', 'for_check' => 'Finance'] as $status => $role) {
            DB::table('bills')->where('id', $billId)->update(['status' => $status]);

            $this->actingAs($this->person($role))->get(route('bills.show', $billId))
                ->assertOk()->assertDontSee(route('bills.request-adjustment', $billId));
            $this->post(route('bills.request-adjustment', $billId), ['reason' => 'Rate is wrong'])->assertSessionHasErrors('bill');
            $this->assertSame($status, DB::table('bills')->value('status'));
        }
    }

    public function test_disapprove_archives_the_bill_and_frees_its_trips(): void
    {
        $billId = $this->billedTrip(4000);
        DB::table('bills')->where('id', $billId)->update(['status' => 'for_logistics']);

        $this->step($this->person('Logistics'), $billId, 'disapprove', 'archived', ['reason' => 'Wrong week']);

        $this->assertNull(DB::table('trips')->value('bill_id'));

        // The trip can be billed again, under a new number.
        $result = Bill::generate(...Bill::weeklyRange());
        $this->assertSame('TST000002', $result['bills'][0]['number']);
    }

    public function test_the_run_makes_one_bill_per_trucker_and_charging_company(): void
    {
        $depot = fn (string $name, ?string $company) => DB::table('depots')->insertGetId(['name' => $name, 'profit_center' => 'PC', 'charging_company' => $company]);
        DB::table('depots')->where('id', $this->depotId)->update(['charging_company' => 'Acme Foods']);
        $cebu = $depot('CEBU', ' acme foods ');   // the same company, spelled differently
        $davao = $depot('DAVAO', 'Beta Trading');
        $bohol = $depot('BOHOL', null);            // no company

        $this->trip(['status' => 'closed', 'rate' => 1000, 'delivery_date' => '2026-12-04']);
        $this->trip(['status' => 'closed', 'rate' => 500, 'delivery_date' => '2026-12-05', 'depot_id' => $cebu]);
        $this->trip(['status' => 'closed', 'rate' => 700, 'delivery_date' => '2026-12-06', 'depot_id' => $davao]);
        $this->trip(['status' => 'closed', 'rate' => 300, 'delivery_date' => '2026-12-06', 'depot_id' => $bohol]);

        $result = Bill::generate(...Bill::weeklyRange());

        $this->assertSame(['TST000001', 'TST000002', 'TST000003'], array_column($result['bills'], 'number'));

        $bills = DB::table('bills')->orderBy('id')->get();
        $this->assertSame(['Acme Foods', 'Beta Trading', null], $bills->pluck('charging_company')->all());
        $this->assertEquals([1500, 700, 300], $bills->pluck('subtotal')->all());
        $this->assertSame(['2026-12-04', '2026-12-06', '2026-12-06'], $bills->pluck('period_start')->all());
        $this->assertSame(4, DB::table('trips')->whereNotNull('bill_id')->count());

        // Running again bills nothing twice.
        $this->assertSame([], Bill::generate(...Bill::weeklyRange())['bills']);

        // A later change to the depot does not change a bill that exists, and the bill says who it is charged to.
        DB::table('depots')->where('id', $this->depotId)->update(['charging_company' => 'Renamed Inc.']);
        $billId = $bills->first()->id;
        $this->actingAs($this->userWith('view bills'))->get(route('bills.show', $billId))->assertOk()->assertSee('Charged to')->assertSee('Acme Foods');
        $this->assertSame('Acme Foods', DB::table('bills')->where('id', $billId)->value('charging_company'));
        $this->assertArrayHasKey('Charged to', BillStatement::data(Bill::find($billId))['facts']);
    }

    public function test_a_trucker_without_vat_and_a_changed_withholding_rate(): void
    {
        DB::table('tax_codes')->where('code', 'WC160')->update(['rate' => 5]);
        DB::table('truckers')->update(['vat_code_id' => $this->taxCodeId('VATIX')]);

        $this->billedTrip(1000);
        $bill = DB::table('bills')->sole();

        $this->assertEquals(0, $bill->vat_amount);
        $this->assertEquals(1000, $bill->total);
        $this->assertEquals(50, $bill->wtax_amount);
    }

    public function test_a_trip_with_no_rate_or_after_the_billing_days_is_not_billed(): void
    {
        $this->trip(['status' => 'closed', 'rate' => null, 'delivery_date' => '2026-12-04']);
        $this->trip(['status' => 'closed', 'rate' => 900, 'delivery_date' => '2026-12-08']);

        $result = Bill::generate(...Bill::weeklyRange());

        $this->assertSame([], $result['bills']);
        $this->assertSame(1, $result['no_rate']);
    }

    public function test_a_step_is_refused_without_its_permission_or_in_the_wrong_status(): void
    {
        $billId = $this->billedTrip(1000);
        $nobody = $this->userWith();
        $viewer = $this->userWith('view bills');

        foreach (array_keys(BillFlow::STEPS) as $step) {
            $this->actingAs($nobody)->post(route('bills.' . $step, $billId))->assertForbidden();
            $this->actingAs($viewer)->post(route('bills.' . $step, $billId))->assertForbidden();
        }

        // The bill waits for the trucker: Logistics cannot approve it yet, nor confirm it for them.
        $logistics = $this->person('Logistics');
        $this->actingAs($logistics)->post(route('bills.approve', $billId))->assertSessionHasErrors('bill');
        $this->post(route('bills.confirm', $billId))->assertForbidden();

        $this->actingAs($viewer)->post(route('bills.generate'), ['to' => '2026-12-06'])->assertForbidden();
        $this->get(route('bills.bos-export'))->assertForbidden();
        $this->get(route('bills.rfp'))->assertForbidden();
        $this->post(route('bills.rfp.store'), ['rfp' => [$billId => '1']])->assertForbidden();
        $this->post(route('bills.adjustment', $billId))->assertForbidden();
        $this->post(route('bills.trips.rate', [$billId, 1]))->assertForbidden();
        $this->delete(route('bills.trips.destroy', [$billId, 1]))->assertForbidden();

        $this->assertSame('waiting_trucker', DB::table('bills')->value('status'));
    }

    public function test_a_trucker_only_reaches_their_own_company(): void
    {
        $billId = $this->billedTrip(1000);
        $tripId = DB::table('trips')->value('id');
        $otherCompany = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking']);
        $stranger = $this->person('Trucker', $otherCompany);
        $unlinked = $this->person('Trucker');

        foreach ([$stranger, $unlinked] as $user) {
            $this->actingAs($user)->get(route('bills.show', $billId))->assertNotFound();
            $this->post(route('bills.confirm', $billId))->assertNotFound();
            $this->get(route('trips.show', $tripId))->assertNotFound();
            $this->get(route('bills.index'))->assertOk()->assertDontSee('TST000001');
            $this->get(route('trips.index'))->assertOk()->assertDontSee('ABC 1234');
        }
    }

    public function test_charges_change_the_total_but_no_tax_in_any_status(): void
    {
        $billId = $this->billedTrip(1000);
        $logistics = $this->person('Logistics');
        $before = DB::table('bills')->find($billId);

        $this->actingAs($logistics)->post(route('bills.charges.store', $billId), ['gl_account_id' => $this->glAccount('Toll fee'), 'kind' => 'add', 'amount' => '500'])->assertSessionHasNoErrors();
        $this->post(route('bills.charges.store', $billId), ['gl_account_id' => $this->glAccount('Penalty'), 'kind' => 'deduct', 'amount' => '120.50'])->assertSessionHasNoErrors();

        $bill = DB::table('bills')->find($billId);
        $this->assertEquals(379.5, $bill->charges_amount);
        $this->assertEquals($before->total + 379.5, $bill->total);
        $this->assertEquals($before->vat_amount, $bill->vat_amount);
        $this->assertEquals($before->wtax_amount, $bill->wtax_amount);
        $this->get(route('bills.show', $billId))->assertOk()->assertSee('Toll fee')->assertSee('−₱120.50', false)->assertSee('Add charge')
            ->assertSee('+₱500.00', false)->assertSee('Today');

        // An archived bill has no trips left: a charge must not wipe its subtotal.
        DB::table('trips')->where('bill_id', $billId)->update(['bill_id' => null]);
        DB::table('bills')->where('id', $billId)->update(['status' => 'archived']);
        $toll = DB::table('bill_charges')->where('description', 'Toll fee')->value('id');
        $this->delete(route('bills.charges.destroy', [$billId, $toll]))->assertSessionHasNoErrors();

        $bill = DB::table('bills')->find($billId);
        $this->assertEquals(1000, $bill->subtotal);
        $this->assertEquals($before->total - 120.5, $bill->total);
        $this->assertSame(['Charge removed', 'Charge added'], DB::table('bill_events')->where('bill_id', $billId)->orderByDesc('id')->limit(2)->pluck('action')->all());
    }

    public function test_a_charge_is_refused_below_zero_or_without_permission(): void
    {
        $billId = $this->billedTrip(1000);
        $logistics = $this->person('Logistics');
        $total = DB::table('bills')->value('total');

        $this->actingAs($logistics)->post(route('bills.charges.store', $billId), ['gl_account_id' => $this->glAccount('Too much'), 'kind' => 'deduct', 'amount' => '999999'])->assertSessionHasErrors('bill');
        $this->post(route('bills.charges.store', $billId), ['gl_account_id' => $this->glAccount('Nothing'), 'kind' => 'add', 'amount' => '0'])->assertSessionHasErrors('amount');
        $this->delete(route('bills.charges.destroy', [$billId, 999]))->assertSessionHasErrors('bill');
        $this->assertDatabaseCount('bill_charges', 0);
        $this->assertEquals($total, DB::table('bills')->value('total'));

        $this->actingAs($this->person('Finance'));
        $this->post(route('bills.charges.store', $billId), ['gl_account_id' => $this->glAccount('Toll'), 'kind' => 'add', 'amount' => '1'])->assertForbidden();
        $this->delete(route('bills.charges.destroy', [$billId, 1]))->assertForbidden();
        $this->get(route('bills.show', $billId))->assertOk()->assertDontSee(route('bills.charges.store', $billId));
    }

    public function test_each_charge_goes_to_bos_as_its_own_untaxed_line(): void
    {
        $billId = $this->billedTrip(1000);
        $this->actingAs($this->person('Logistics'));
        $this->post(route('bills.charges.store', $billId), ['gl_account_id' => $this->glAccount('Deduction'), 'kind' => 'deduct', 'amount' => '50']);
        $this->post(route('bills.charges.store', $billId), ['gl_account_id' => $this->glAccount('Toll'), 'kind' => 'add', 'amount' => '80', 'remarks' => 'SLEX both ways']);
        $this->get(route('bills.show', $billId))->assertOk()->assertSee('SLEX both ways');
        DB::table('bills')->where('id', $billId)->update(['status' => 'for_process']);
        $hauling = DB::table('gl_accounts')->insertGetId(['account_number' => '56001010', 'name' => 'HAULING FEES']);
        DB::table('truckers')->update(['gl_account_id' => $hauling]);

        $rows = BosExport::rows();

        $this->assertCount(4, $rows);
        $this->assertEquals([1000, 0], [$rows[1][12], $rows[1][13]]);
        $this->assertEquals([0, 50], [$rows[2][12], $rows[2][13]]);
        $this->assertEquals([80, 0], [$rows[3][12], $rows[3][13]]);
        $this->assertSame(['', 'IC150', 'VATIX'], [$rows[2][0], $rows[2][9], $rows[2][17]]);

        // Remarks: the bill and its billing period. Item Remarks names each charge.
        $number = DB::table('bills')->value('number');
        $this->assertStringStartsWith($number . ' 12/04/2026 - 12/04/2026', $rows[1][10]);
        $this->assertSame($rows[1][10], $rows[2][10]);
        $this->assertSame($rows[1][10] . '; SLEX both ways', $rows[3][10]);
        $this->assertSame([$number, $number . ' Deduction', $number . ' Toll'], [$rows[1][19], $rows[2][19], $rows[3][19]]);

        // GL Account: the trucker's on the trip line, the picked account on a charge line.
        $this->assertSame(['56001010', (string) crc32('Deduction'), (string) crc32('Toll')], [$rows[1][11], $rows[2][11], $rows[3][11]]);
    }

    private function period(): array
    {
        return array_map(fn ($date) => $date->toDateString(), Bill::period());
    }

    public function test_a_bill_is_printed_and_saved_as_pdf_and_excel_with_its_taxes(): void
    {
        $id = $this->billedTrip(4400);
        DB::table('bill_charges')->insert(['bill_id' => $id, 'description' => '=Toll', 'amount' => 100, 'created_at' => now()]);
        Bill::recalculate($id, false);
        $trucker = $this->person('Trucker', $this->truckerId);

        foreach (DB::table('stores')->orderBy('code')->pluck('id') as $store) {
            DB::table('trip_stops')->insert(['trip_id' => DB::table('trips')->value('id'), 'store_id' => $store, 'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04']);
        }

        $this->actingAs($trucker)->get(route('bills.show', $id))->assertOk()
            ->assertSee(route('bills.print', $id), false)->assertSee(route('bills.pdf', $id), false)->assertSee(route('bills.excel', $id), false);

        // 4,400 + 528 VAT + 100 charge = 5,028; 88 withholding is shown, not taken off.
        $this->get(route('bills.print', $id))->assertOk()->assertSeeInOrder([
            'TST000001', 'Sample Trucking', 'ABC 1234', '₱4,400.00',
            'VATable Amount', '₱4,400.00', 'VAT-Exempt Amount', '₱0.00', 'VAT (12%, VATINP-S)', '₱528.00',
            'Charge: =Toll', '₱100.00', 'Withholding (2%, WC160)', '₱88.00', 'Total', '₱5,028.00', 'Adjustment',
        ]);

        $pdf = $this->get(route('bills.pdf', $id))->assertOk()->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="Billing_TST000001.pdf"');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $excel = $this->get(route('bills.excel', $id))->assertOk()->assertDownload('Billing_TST000001.xlsx');
        $sheet = IOFactory::load($excel->getFile()->getPathname())->getActiveSheet();
        $rows = collect($sheet->toArray(null, false, false))->keyBy(0);
        // One store to a row (so each has its own line), the trip's other columns merged down beside them.
        $stores = array_column($sheet->toArray(null, false, false), 4);
        $this->assertContains('Taguig Store', $stores);
        $this->assertContains('Tagaytay Store', $stores);
        $this->assertSame(1, array_search('Tagaytay Store', $stores) - array_search('Taguig Store', $stores));
        $row = array_search('Taguig Store', $stores) + 1;
        $this->assertContains('G' . $row . ':G' . ($row + 1), array_values($sheet->getMergeCells()));
        $this->assertEquals(528, $rows['VAT (12%, VATINP-S)'][6]);
        $this->assertEquals(88, $rows['Withholding (2%, WC160)'][6]);
        $this->assertEquals(5028, $rows['Total'][6]);
        // A name starting with "=" stays text.
        $this->assertEquals(100, $rows['Charge: =Toll'][6]);
    }

    public function test_the_statement_is_signed_by_who_confirmed_and_approved_it(): void
    {
        $id = $this->billedTrip(4400);
        $trucker = $this->person('Trucker', $this->truckerId);
        $logistics = $this->person('Logistics');
        $manager = $this->person('Manager');
        $signed = fn () => array_map(fn (array $by) => trim($by['name'] . ' ' . $by['at']), BillStatement::data(Bill::find($id))['signatures']);
        $stamp = fn (User $user) => $user->name . ' Dec 9, 2026 09:00 AM';

        $this->step($trucker, $id, 'confirm', 'for_logistics');
        $this->step($logistics, $id, 'approve', 'for_manager');
        $this->assertSame(['Confirmed by' => $stamp($trucker), 'Checked by' => $stamp($logistics), 'Approved by' => ''], $signed());

        $this->step($manager, $id, 'final-approve', 'for_check');
        $this->actingAs($trucker)->get(route('bills.print', $id))->assertOk()->assertSeeTextInOrder([
            'TOTAL', 'CONFIRMED BY', $stamp($trucker), 'CHECKED BY', $stamp($logistics), 'APPROVED BY', $stamp($manager),
        ]);

        // Sent back and resubmitted: every approval starts again, and so do the names.
        DB::table('bills')->where('id', $id)->update(['status' => 'waiting_trucker']);
        $this->step($trucker, $id, 'request-adjustment', 'returned', ['reason' => 'Rate is low']);
        $this->step($logistics, $id, 'resubmit', 'waiting_trucker', ['reason' => 'Fixed']);
        $this->assertSame(['Confirmed by' => '', 'Checked by' => '', 'Approved by' => ''], $signed());
    }

    public function test_only_who_may_open_a_bill_can_print_or_download_it(): void
    {
        $id = $this->billedTrip(4400);
        $other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking']);
        $outsider = $this->person('Trucker', $other);
        $nobody = User::factory()->create();

        foreach (['bills.print', 'bills.pdf', 'bills.excel'] as $route) {
            $this->actingAs($outsider)->get(route($route, $id))->assertNotFound();
            $this->actingAs($nobody)->get(route($route, $id))->assertForbidden();
        }
    }

    private function person(string $role, ?int $truckerId = null): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        if ($truckerId) {
            DB::table('users')->where('id', $user->id)->update(['trucker_id' => $truckerId]);
        }

        return $this->withRoleApprovals($user, $role);
    }

    private function step(User $user, int $billId, string $step, string $expected, array $input = []): void
    {
        $this->actingAs($user)->post(route('bills.' . $step, $billId), $input)->assertSessionHasNoErrors();

        $this->assertSame($expected, DB::table('bills')->where('id', $billId)->value('status'), "After {$step}");
    }

    private function billedTrip(float $rate): int
    {
        $this->trip(['status' => 'closed', 'rate' => $rate, 'delivery_date' => '2026-12-04']);

        return Bill::generate(...Bill::weeklyRange())['bills'][0]['id'];
    }
}
