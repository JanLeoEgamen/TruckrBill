<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Setting;
use App\Support\CrewPay;
use App\Support\PayPeriod;
use App\Support\SalaryMatrix;
use App\Support\ScheduleImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// Our own trucks: paid from the salary matrix, no confirmation, and the pay goes where System
// Configuration says.
class InternalTruckingTest extends TestCase
{
    use MakesTruckingData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTruckingData();
        DB::table('truckers')->where('id', $this->truckerId)->update(['fleet' => 'Internal']);

        foreach ([['Metro Manila', 600, 500], ['Cavite', 750, 600]] as [$destination, $driver, $crew]) {
            DB::table('salary_rates')->insert([
                'depot_id' => $this->depotId, 'truck_type_id' => $this->truckTypeId('L300'), 'destination' => $destination,
                'driver_pay' => $driver, 'crew_pay' => $crew, 'effective_date' => '2026-01-01',
            ]);
        }
    }

    public function test_an_uploaded_trip_is_confirmed_and_pays_the_highest_store_of_the_matrix(): void
    {
        $trip = $this->uploaded(['100', '200'], 'Ana / Ben');

        $this->assertSame('confirmed', $trip->status);
        $this->assertEquals(1, $trip->is_internal);
        $this->assertEquals(750, $trip->driver_pay);
        $this->assertEquals(600, $trip->crew_pay);
        $this->assertEquals(1350, $trip->rate);
    }

    public function test_without_a_helper_only_the_driver_is_paid(): void
    {
        $this->assertEquals(600, $this->uploaded(['100'], '')->rate);
    }

    public function test_two_helpers_share_the_crew_amount(): void
    {
        $amounts = CrewPay::amounts((object) ['driver_pay' => 600, 'crew_pay' => 500, 'helper' => 'Ana and Ben']);

        $this->assertEquals(600, $amounts['driver']);
        $this->assertEquals(500, $amounts['crew']);
        $this->assertSame([250.0, 250.0], array_column($amounts['helpers'], 'amount'));
    }

    public function test_the_pay_form_has_no_allowance_or_backload_tick_and_ignores_them(): void
    {
        $trip = $this->uploaded(['100'], 'Ana');

        $this->actingAs($this->superAdmin())->post(route('trips.pay', $trip->id), [
            'helper' => 'Ana', 'allowance' => '1', 'backload_refused' => '1', 'driver_pay' => '600.00', 'crew_pay' => '500.00',
        ])->assertSessionHasNoErrors();

        $trip = DB::table('trips')->find($trip->id);
        $this->assertEquals(1100, $trip->rate); // 600 + 500: no allowance, no deduction
        $this->assertEquals(0, $trip->rate_locked); // the prefilled amounts are not "typed"
        $this->assertFalse(Schema::hasColumn('trips', 'driver_allowance'));
        $this->get(route('trips.show', $trip->id))->assertOk()->assertSee('Driver and crew pay')
            ->assertDontSee('allowance')->assertDontSee('refused to take backloads');
    }

    public function test_only_logistics_changes_the_amounts(): void
    {
        $trip = $this->uploaded(['100'], '');

        $this->actingAs($this->userWith('view trips', 'dispatch trips'))
            ->post(route('trips.pay', $trip->id), ['driver_pay' => '9000', 'crew_pay' => '9000'])
            ->assertSessionHasNoErrors();
        $this->assertEquals(600, DB::table('trips')->value('rate'));

        $this->actingAs($this->userWith('view trips'))->post(route('trips.pay', $trip->id))->assertForbidden();
    }

    public function test_an_outside_rate_cannot_be_typed_on_our_own_truck(): void
    {
        $trip = $this->uploaded(['100'], '');

        $this->actingAs($this->superAdmin())->post(route('trips.rate', $trip->id), ['rate' => 5000])->assertSessionHasErrors('trip');
        $this->assertEquals(600, DB::table('trips')->value('rate'));
    }

    public function test_the_weekly_summary_is_not_billed_and_is_on_the_crew_pay_page(): void
    {
        $this->closed('Ana');

        $this->assertSame('summary', DB::table('trips')->value('pay_mode'));
        $this->assertSame([], Bill::generate(null, now()->parse('2026-12-07'))['bills']);

        $days = ['from' => '2026-12-01', 'to' => '2026-12-07'];
        $this->actingAs($this->userWith('view crew-pay'))->get(route('crew-pay.index', $days))
            ->assertOk()->assertSee('Ana')->assertSee('1,100.00');
        $this->get(route('crew-pay.download', $days))->assertOk()->assertDownload('crew-pay_2026-12-01_2026-12-07.xlsx');
    }

    public function test_the_bill_setting_bills_the_pay_like_any_trucker(): void
    {
        Setting::set(Setting::INTERNAL_AFTER_CLOSE, 'bill');
        $this->closed('Ana');
        // Changing the setting afterwards does not change the trip that is closed.
        Setting::set(Setting::INTERNAL_AFTER_CLOSE, 'summary');

        $this->assertCount(1, Bill::generate(null, now()->parse('2026-12-07'))['bills']);
        $this->assertEquals(1100, DB::table('bills')->value('subtotal'));
    }

    public function test_the_show_setting_neither_bills_nor_summarises(): void
    {
        Setting::set(Setting::INTERNAL_AFTER_CLOSE, 'show');
        $this->closed('Ana');

        $this->assertSame([], Bill::generate(null, now()->parse('2026-12-07'))['bills']);
        $this->actingAs($this->superAdmin())->get(route('crew-pay.index', ['from' => '2026-12-01']))->assertSee('No closed trips');
    }

    public function test_the_settings_are_saved_and_checked(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->putJson(route('settings.update'), ['internal_after_close' => 'bill'])->assertOk();
        $this->assertSame('bill', Setting::internalAfterClose());

        $this->putJson(route('settings.update'), ['internal_after_close' => 'never'])
            ->assertUnprocessable()->assertJsonValidationErrors(['internal_after_close']);

        // The allowances and the backload deduction are gone from System Configuration.
        $this->get(route('settings.index'))->assertOk()->assertDontSee('Driver allowance')->assertDontSee('Backload refusal deduction');
    }

    public function test_a_pay_period_is_a_week_two_weeks_or_a_month(): void
    {
        $this->travelTo('2026-12-15'); // a Tuesday

        $this->assertSame(['2026-12-07', '2026-12-13'], PayPeriod::lastEnded('weekly'));
        $this->assertSame(['2026-11-23', '2026-12-06'], PayPeriod::lastEnded('biweekly'));
        $this->assertSame(['2026-11-01', '2026-11-30'], PayPeriod::lastEnded('monthly'));
        // Also before the date the two weeks are counted from.
        $this->assertSame(['2025-12-22', '2026-01-04'], PayPeriod::range('biweekly', now()->parse('2025-12-30')));

        Setting::set(Setting::INTERNAL_PAY_WEEKDAY, '4');
        Setting::set(Setting::INTERNAL_PAY_ANCHOR, '2026-12-14');
        Setting::set(Setting::INTERNAL_PAY_MONTH_DAY, '26');

        $this->assertSame(['2026-12-03', '2026-12-09'], PayPeriod::lastEnded('weekly'));
        $this->assertSame(['2026-11-30', '2026-12-13'], PayPeriod::lastEnded('biweekly'));
        $this->assertSame(['2026-10-26', '2026-11-25'], PayPeriod::lastEnded('monthly'));
    }

    public function test_the_crew_pay_page_opens_on_the_period_of_the_setting_or_the_one_asked_for(): void
    {
        $this->travelTo('2026-12-15');
        $this->actingAs($this->userWith('view crew-pay'));

        Setting::set(Setting::INTERNAL_PAY_PERIOD, 'monthly');
        $this->get(route('crew-pay.index'))->assertOk()->assertViewHas('from', '2026-11-01')->assertViewHas('to', '2026-11-30');
        $this->get(route('crew-pay.index', ['period' => 'biweekly']))->assertViewHas('from', '2026-11-23')->assertViewHas('to', '2026-12-06')
            ->assertViewHas('previous', ['2026-11-09', '2026-11-22'])->assertViewHas('next', ['2026-12-07', '2026-12-20']);
        $this->get(route('crew-pay.index', ['period' => 'weekly', 'from' => '2026-12-14']))
            ->assertViewHas('to', '2026-12-20')->assertViewHas('next', null);
        $this->get(route('crew-pay.index', ['period' => 'daily']))->assertViewHas('period', 'monthly');
    }

    public function test_the_pay_period_is_saved_and_checked(): void
    {
        $this->actingAs($this->superAdmin())->putJson(route('settings.update'), [
            'internal_pay_period' => 'biweekly', 'internal_pay_weekday' => '5',
            'internal_pay_anchor' => '2026-12-11', 'internal_pay_month_day' => '16',
        ])->assertOk();

        $this->assertSame(['biweekly', 5, '2026-12-11', 16], [Setting::payPeriod(), Setting::payWeekday(), Setting::payAnchor(), Setting::payMonthDay()]);
        $this->get(route('settings.index'))->assertOk()->assertSee('A period starts on');

        $this->putJson(route('settings.update'), ['internal_pay_period' => 'daily', 'internal_pay_anchor' => '2026-02-30', 'internal_pay_month_day' => '31'])
            ->assertUnprocessable()->assertJsonValidationErrors(['internal_pay_period', 'internal_pay_anchor', 'internal_pay_month_day']);
    }

    public function test_the_crew_pay_page_needs_its_permission(): void
    {
        $this->actingAs($this->userWith('view trips'))->get(route('crew-pay.index'))->assertForbidden();
        $this->get(route('crew-pay.download'))->assertForbidden();
    }

    public function test_the_salary_matrix_is_a_master_data_list(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get(route('salary-rates.index'))->assertOk()->assertSee('Salary matrix');
        $this->postJson(route('salary-rates.store'), [
            'depot_id' => $this->depotId, 'truck_type_id' => $this->truckTypeId('ELF'), 'destination' => 'Tarlac',
            'driver_pay' => 700, 'crew_pay' => 600, 'effective_date' => '2026-01-01',
        ])->assertOk();
    }

    public function test_the_spreadsheet_layout_is_read(): void
    {
        $matrix = SalaryMatrix::read([
            1 => [1 => 'Driver (Elf Truck)'],
            2 => [1 => 'From\\To', 2 => 'Madera Farm', 3 => 'San Pascual Farm', 4 => 'Zambales (iba)'],
            3 => [1 => 'Madera Farm', 2 => '0', 3 => 'Incentive Table', 4 => '700'],
            5 => [1 => '6W ELF TRUCK'],
            6 => [1 => 'DRIVER: 200'],
            8 => [1 => 'FROM DC VAL', 2 => 'MALOLOS', 3 => 'CALOOCAN OFFICE'],
            9 => [1 => 'DRIVER', 2 => '600', 3 => 'FREE'],
        ]);

        $pay = collect($matrix['rates'])->keyBy(fn (array $rate) => $rate['depot'] . '|' . $rate['type'] . '|' . $rate['destination']);

        $this->assertSame(200.0, $pay['MADERA|ELF|San Pascual Farm']['driver_pay']);
        $this->assertSame(700.0, $pay['MADERA|ELF|Iba']['driver_pay']);
        $this->assertFalse($pay->has('MADERA|ELF|Madera Farm'));
        $this->assertSame(600.0, $pay['VALENZUELA|10W|MALOLOS']['driver_pay']);
        $this->assertSame(0.0, $pay['VALENZUELA|ELF|CALOOCAN OFFICE']['driver_pay']);

        SalaryMatrix::save($matrix['rates'], '2026-01-01');
        $this->assertSame([0, 0], SalaryMatrix::save($matrix['rates'], '2026-01-01'));
    }

    /* -------- Helpers -------- */

    private function uploaded(array $stores, string $helper): object
    {
        ScheduleImport::create(array_map(fn (string $code) => [
            'line' => 2, 'delivery_date' => '2026-12-04', 'depot' => 'STA ROSA', 'plate_number' => 'ABC 1234', 'call_time' => '',
            'trip_number' => '', 'total_boxes' => '', 'pcs' => '', 'store_code' => $code, 'store_name' => '', 'store_address' => '',
            'location' => '', 'driver' => '', 'helper' => $helper,
        ], $stores));

        return DB::table('trips')->orderByDesc('id')->first();
    }

    // One Cavite-free Metro Manila trip (600 + 500), delivered and closed.
    private function closed(string $helper): void
    {
        $trip = $this->uploaded(['100'], $helper);
        DB::table('trips')->where('id', $trip->id)->update(['status' => 'dispatched']);

        $this->proofFor((int) DB::table('trip_stops')->value('id'));
        $this->actingAs($this->superAdmin())->post(route('trips.close', $trip->id), [
            'results' => [DB::table('trip_stops')->value('id') => 'served'],
        ])->assertSessionHasNoErrors();
    }

    public function test_internal_truckers_have_a_list_of_their_own(): void
    {
        $this->actingAs($this->superAdmin());
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $outside = (int) DB::table('truckers')->insertGetId(['code' => 'OUT', 'company_name' => 'Outside Hauling']);

        $this->getJson(route('internal-truckers.index'), $ajax)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->truckerId);
        $this->getJson(route('truckers.index'), $ajax)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $outside);

        // A record is only reached through its own list.
        $this->getJson(route('truckers.edit', $this->truckerId))->assertNotFound();
        $this->getJson(route('internal-truckers.edit', $outside))->assertNotFound();
        $this->getJson(route('truckers.edit', $outside))->assertOk()->assertJsonPath('fleet', 'Outside');
        $this->get(route('truckers.accounts', $this->truckerId))->assertOk()->assertSee('Back to internal truckers');

        // The page a company is added on decides its fleet.
        $this->postJson(route('internal-truckers.store'), ['code' => 'own2', 'company_name' => 'Own Two'])->assertOk();
        $this->assertDatabaseHas('truckers', ['code' => 'OWN2', 'fleet' => 'Internal']);

        $this->deleteJson(route('internal-truckers.destroy', $this->truckerId))->assertUnprocessable()
            ->assertJsonPath('message', 'Internal trucker cannot be deleted: it still has trucks.');

        // Changing Fleet moves it to the other list.
        $this->putJson(route('truckers.update', $outside), ['code' => 'OUT', 'company_name' => 'Outside Hauling', 'fleet' => 'Internal'])->assertOk();
        $this->getJson(route('internal-truckers.edit', $outside))->assertOk();
    }

    public function test_changing_internal_truckers_needs_the_permission(): void
    {
        $this->actingAs($this->userWith('view masterlists'));

        $this->postJson(route('internal-truckers.store'))->assertForbidden();
        $this->getJson(route('internal-truckers.edit', $this->truckerId))->assertForbidden();
        $this->putJson(route('internal-truckers.update', $this->truckerId))->assertForbidden();
        $this->deleteJson(route('internal-truckers.destroy', $this->truckerId))->assertForbidden();
    }
}
