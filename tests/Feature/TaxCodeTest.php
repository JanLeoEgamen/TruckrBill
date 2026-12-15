<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Support\BosExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// The Tax Codes page, the codes on a trucker, and what a bill takes from them.
class TaxCodeTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->makeTruckingData();
        $this->travelTo('2026-12-09 09:00:00'); // a Wednesday
    }

    public function test_the_bos_codes_are_there_after_migrating(): void
    {
        $this->assertSame(5, DB::table('tax_codes')->where('type', 'VAT')->count());
        $this->assertSame(29, DB::table('tax_codes')->where('type', 'Withholding')->count());
        $this->assertDatabaseHas('tax_codes', ['code' => 'VATINP-S', 'rate' => 12, 'gl_account_id' => DB::table('gl_accounts')->where('account_number', '14100010')->value('id')]);
        $this->assertDatabaseHas('tax_codes', ['code' => 'WI160', 'rate' => 2]);
        $this->assertDatabaseHas('tax_codes', ['code' => 'IC150', 'rate' => 0]);
    }

    public function test_the_page_is_under_the_system_configuration_permissions(): void
    {
        $id = $this->taxCodeId('WI158');

        // Whoever keeps the master data does not get the tax rates.
        $this->actingAs($this->userWith('view masterlists', 'edit masterlists'))->get(route('tax-codes.index'))->assertForbidden();
        $this->postJson(route('tax-codes.store'), $this->code())->assertForbidden();

        $this->actingAs($this->userWith('view settings'))->get(route('tax-codes.index'))->assertOk()
            ->assertSee('Tax Codes')->assertDontSee('create-record', false)->assertDontSee('aria-label="Master data"', false);
        $this->postJson(route('tax-codes.store'), $this->code())->assertForbidden();
        $this->getJson(route('tax-codes.edit', $id))->assertForbidden();
        $this->putJson(route('tax-codes.update', $id), $this->code())->assertForbidden();
        $this->deleteJson(route('tax-codes.destroy', $id))->assertForbidden();

        $this->actingAs($this->userWith('view settings', 'edit settings'))->get(route('tax-codes.index'))->assertOk()
            ->assertSee('create-record', false);
        $this->getJson(route('tax-codes.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('VATINP-S');
    }

    public function test_a_code_can_be_added_changed_deleted_and_added_again(): void
    {
        $this->actingAs($this->userWith('view settings', 'edit settings'));

        $this->postJson(route('tax-codes.store'), $this->code(['code' => 'wx999']))->assertOk();
        $id = (int) DB::table('tax_codes')->where('code', 'WX999')->value('id');
        $this->postJson(route('tax-codes.store'), $this->code())->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson(route('tax-codes.store'), $this->code(['code' => 'WX1000', 'rate' => 101, 'type' => 'Other']))
            ->assertUnprocessable()->assertJsonValidationErrors(['rate', 'type']);

        $this->putJson(route('tax-codes.update', $id), $this->code(['rate' => '7.5']))->assertOk();
        $this->assertEquals(7.5, DB::table('tax_codes')->where('id', $id)->value('rate'));

        $this->deleteJson(route('tax-codes.destroy', $id))->assertOk();
        $this->assertNotNull(DB::table('tax_codes')->where('id', $id)->value('deleted_at'));

        $this->postJson(route('tax-codes.store'), $this->code(['rate' => '3']))->assertOk();
        $this->assertDatabaseHas('tax_codes', ['id' => $id, 'rate' => 3, 'deleted_at' => null]);
    }

    public function test_a_code_a_trucker_uses_stays(): void
    {
        $this->actingAs($this->userWith('view settings', 'edit settings'));
        $id = $this->taxCodeId('VATINP-S');

        $this->deleteJson(route('tax-codes.destroy', $id))->assertUnprocessable();
        $this->putJson(route('tax-codes.update', $id), $this->code(['code' => 'VATINP-S', 'type' => 'Withholding']))->assertUnprocessable();
        $this->assertDatabaseHas('tax_codes', ['id' => $id, 'type' => 'VAT', 'deleted_at' => null]);
    }

    public function test_a_trucker_takes_one_code_of_each_type(): void
    {
        $this->actingAs($this->userWith('view masterlists', 'edit masterlists'));
        $trucker = ['code' => 'TST', 'company_name' => 'Sample Trucking'];

        $this->putJson(route('truckers.update', $this->truckerId), $trucker + ['vat_code_id' => $this->taxCodeId('WC160'), 'wtax_code_id' => $this->taxCodeId('VATIX')])
            ->assertUnprocessable()->assertJsonValidationErrors(['vat_code_id', 'wtax_code_id']);

        $this->putJson(route('truckers.update', $this->truckerId), $trucker + ['vat_code_id' => $this->taxCodeId('VATIX'), 'wtax_code_id' => $this->taxCodeId('WI160')])->assertOk();
        $this->assertDatabaseHas('truckers', ['id' => $this->truckerId, 'vat_code_id' => $this->taxCodeId('VATIX'), 'wtax_code_id' => $this->taxCodeId('WI160')]);

        $this->get(route('truckers.index'))->assertOk()->assertSee('VATINP-S - Input Tax - Services');
    }

    public function test_a_bill_takes_the_rates_of_the_truckers_codes_and_keeps_them(): void
    {
        DB::table('truckers')->update(['wtax_code_id' => $this->taxCodeId('WC010')]); // 10%
        $this->trip(['status' => 'closed', 'rate' => 1000]);
        Bill::generate(...Bill::weeklyRange());

        $bill = DB::table('bills')->sole();
        $this->assertEquals(120, $bill->vat_amount);
        $this->assertEquals(100, $bill->wtax_amount);
        $this->assertSame(['VATINP-S', 'Input Tax - Services', 'WC010'], [$bill->vat_code, $bill->vat_code_name, $bill->wtax_code]);

        // Neither a new rate nor another code on the trucker reaches the bill that exists.
        DB::table('tax_codes')->where('code', 'WC010')->update(['rate' => 15, 'description' => 'Changed']);
        DB::table('truckers')->update(['vat_code_id' => $this->taxCodeId('VATIX'), 'wtax_code_id' => $this->taxCodeId('WI160')]);
        Bill::recalculate($bill->id);
        $this->assertEquals(100, DB::table('bills')->value('wtax_amount'));

        DB::table('bills')->update(['status' => 'for_process']);
        $line = BosExport::rows()[1];
        $this->assertSame(['Professional (C) - 10%', 'WC010'], [$line[8], $line[9]]);
        $this->assertSame(['VATINP-S', 'Input Tax - Services'], [$line[17], $line[18]]);
    }

    public function test_a_trucker_with_a_missing_code_is_named_and_not_billed(): void
    {
        DB::table('truckers')->update(['vat_code_id' => null]);
        $this->trip(['status' => 'closed', 'rate' => 1000]);

        $result = Bill::generate(...Bill::weeklyRange());
        $this->assertSame([[], ['TST']], [$result['bills'], $result['no_code']]);
        $this->assertNull(DB::table('trips')->value('bill_id'));

        $this->artisan('bills:generate')->expectsOutputToContain('a VAT or withholding tax code is missing: TST.')->assertSuccessful();

        $logistics = $this->userWith('view bills', 'generate bills');
        $this->actingAs($logistics)->get(route('bills.index'))->assertOk()->assertSee('No bill is made for TST');
        $this->post(route('bills.generate'), ['to' => '2026-12-06'])
            ->assertSessionHas('info', 'No bills made. Not billed, a tax code is missing: TST.');

        // With the code set, the trip is billed.
        DB::table('truckers')->update(['vat_code_id' => $this->taxCodeId('VATIX')]);
        $this->assertCount(1, Bill::generate(...Bill::weeklyRange())['bills']);
        $this->assertEquals(0, DB::table('bills')->value('vat_amount'));
    }

    private function code(array $overrides = []): array
    {
        return array_merge(['type' => 'Withholding', 'code' => 'WX999', 'description' => 'Test withholding', 'rate' => '4'], $overrides);
    }
}
