<?php

namespace Tests\Feature;

use App\Models\Bill;
use Database\Seeders\BusinessRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// GL accounts: the list itself, the records that pick from it, and a charge keeping its own copy.
class GlAccountTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-09 09:00:00');
        $this->makeTruckingData();
        $this->seedPermissions();
        $this->seed(BusinessRoleSeeder::class);
    }

    public function test_an_account_is_added_listed_in_the_dropdown_and_copied_onto_the_charge(): void
    {
        $this->actingAs($this->userWith('view masterlists', 'edit masterlists', 'adjust bills', 'view bills'));
        $this->trip(['status' => 'closed', 'rate' => 1000, 'delivery_date' => '2026-12-04']);
        $billId = Bill::generate(null, Carbon::parse('2026-12-08'))['bills'][0]['id'];
        // The tax codes' account comes with the migrations: start from an empty list.
        DB::table('gl_accounts')->update(['deleted_at' => now()]);
        $this->get(route('bills.show', $billId))->assertOk()->assertSee('No GL accounts yet.');

        $towing = ['account_number' => '5600', 'name' => 'Towing'];
        $this->postJson(route('gl-accounts.store'), ['name' => 'Towing'])->assertUnprocessable()->assertJsonValidationErrors('account_number');
        $this->postJson(route('gl-accounts.store'), $towing)->assertOk();
        $this->postJson(route('gl-accounts.store'), $towing)->assertUnprocessable()->assertJsonValidationErrors('account_number');
        $id = (int) DB::table('gl_accounts')->where('account_number', '5600')->value('id');
        $this->get(route('gl-accounts.index'))->assertOk();
        $this->get(route('bills.show', $billId))->assertSee('5600 - Towing')->assertDontSee('No GL accounts yet.');

        $charge = ['gl_account_id' => $id, 'kind' => 'add', 'amount' => '500'];
        $this->post(route('bills.charges.store', $billId), $charge)->assertSessionHasNoErrors();

        // Changing or deleting the account later leaves the charge as it was, and it is offered no more.
        $renamed = ['account_number' => '5601', 'name' => 'Renamed'];
        $this->putJson(route('gl-accounts.update', $id), $renamed)->assertOk();
        $this->deleteJson(route('gl-accounts.destroy', $id))->assertOk();
        $this->assertDatabaseHas('bill_charges', ['description' => 'Towing', 'gl_account' => '5600']);
        $this->post(route('bills.charges.store', $billId), $charge)->assertSessionHasErrors('gl_account_id');
        $this->assertDatabaseCount('bill_charges', 1);

        // Adding a deleted number again brings the same record back.
        $this->postJson(route('gl-accounts.store'), $renamed)->assertOk();
        $this->assertDatabaseHas('gl_accounts', ['id' => $id, 'deleted_at' => null]);
    }

    public function test_truckers_and_tax_codes_pick_an_account_from_the_list(): void
    {
        $this->actingAs($this->userWith('view masterlists', 'edit masterlists', 'view settings', 'edit settings'));
        $id = $this->glAccount('Hauling');
        $number = (string) crc32('Hauling');
        $trucker = ['code' => 'TST', 'company_name' => 'Sample Trucking'];

        $this->get(route('truckers.index'))->assertOk()->assertSee($number . ' - Hauling');
        $this->get(route('tax-codes.index'))->assertOk()->assertSee($number . ' - Hauling');
        $this->putJson(route('truckers.update', $this->truckerId), $trucker + ['gl_account_id' => 999999])
            ->assertUnprocessable()->assertJsonValidationErrors('gl_account_id');
        $this->putJson(route('truckers.update', $this->truckerId), $trucker + ['gl_account_id' => $id])->assertOk();
        $this->assertDatabaseHas('truckers', ['id' => $this->truckerId, 'gl_account_id' => $id]);

        // In use, so it stays.
        $this->deleteJson(route('gl-accounts.destroy', $id))->assertUnprocessable();
    }

    public function test_changing_the_list_needs_edit_masterlists(): void
    {
        $id = $this->glAccount('Toll');
        $this->actingAs($this->userWith('view masterlists'));

        $this->get(route('gl-accounts.index'))->assertOk();
        $this->postJson(route('gl-accounts.store'), ['account_number' => '1', 'name' => 'X'])->assertForbidden();
        $this->getJson(route('gl-accounts.edit', $id))->assertForbidden();
        $this->putJson(route('gl-accounts.update', $id), ['name' => 'X'])->assertForbidden();
        $this->deleteJson(route('gl-accounts.destroy', $id))->assertForbidden();
    }
}
