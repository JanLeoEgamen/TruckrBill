<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Support\ScheduleImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// Truck types: the list itself, and that a trip is priced and remembered with its own type.
class TruckTypeTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTruckingData();
    }

    public function test_the_types_the_app_had_are_there(): void
    {
        $this->assertSame(['CLOSE VAN', 'ELF', 'L300', 'SEMI-CLOSED'], DB::table('truck_types')->orderBy('name')->pluck('name')->all());
    }

    public function test_a_type_is_added_in_upper_case_and_brought_back_after_a_delete(): void
    {
        $this->actingAs($this->userWith('view masterlists', 'edit masterlists'));

        $this->postJson(route('truck-types.store'), ['name' => ' wing van '])->assertOk();
        $id = $this->truckTypeId('WING VAN');
        $this->assertNotSame(0, $id);
        $this->postJson(route('truck-types.store'), ['name' => 'Wing Van'])->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->deleteJson(route('truck-types.destroy', $id))->assertOk();
        // A deleted type can no longer be picked.
        $this->postJson(route('trucks.store'), ['plate_number' => 'NEW 1', 'trucker_id' => $this->truckerId, 'truck_type_id' => $id])
            ->assertUnprocessable()->assertJsonValidationErrors('truck_type_id');

        $this->postJson(route('truck-types.store'), ['name' => 'WING VAN'])->assertOk();
        $this->assertSame([$id], DB::table('truck_types')->where('name', 'WING VAN')->whereNull('deleted_at')->pluck('id')->all());
    }

    public function test_a_type_in_use_cannot_be_deleted(): void
    {
        $this->actingAs($this->superAdmin());
        $id = $this->truckTypeId('L300');
        $refused = fn (string $what) => $this->deleteJson(route('truck-types.destroy', $id))
            ->assertUnprocessable()->assertJsonPath('message', 'Truck type cannot be deleted: it still has ' . $what . '.');

        $this->trip();
        $refused('trucks');

        DB::table('trucks')->update(['deleted_at' => now()]);
        $refused('rates');

        DB::table('rates')->update(['deleted_at' => now()]);
        $refused('trips');
    }

    public function test_changing_the_list_needs_the_edit_permission(): void
    {
        $this->actingAs($this->userWith('view masterlists'));
        $id = $this->truckTypeId('ELF');

        $this->get(route('truck-types.index'))->assertOk();
        $this->postJson(route('truck-types.store'), ['name' => 'X'])->assertForbidden();
        $this->getJson(route('truck-types.edit', $id))->assertForbidden();
        $this->putJson(route('truck-types.update', $id), ['name' => 'X'])->assertForbidden();
        $this->deleteJson(route('truck-types.destroy', $id))->assertForbidden();
    }

    public function test_an_uploaded_trip_keeps_the_type_it_was_made_with(): void
    {
        ScheduleImport::create([[
            'delivery_date' => '12/4/2026', 'depot' => 'STA ROSA', 'plate_number' => 'ABC 1234', 'group_number' => '',
            'store_code' => '100', 'total_boxes' => '', 'pcs' => '', 'call_time' => '', 'helper' => '', 'line' => 2,
        ]]);
        $tripId = (int) DB::table('trips')->value('id');
        $this->assertEquals($this->truckTypeId('L300'), DB::table('trips')->value('truck_type_id'));

        // The truck is changed to a type with other prices: the trip does not follow.
        $this->price('ELF', 9000);
        DB::table('trucks')->where('id', $this->truckId)->update(['truck_type_id' => $this->truckTypeId('ELF')]);
        Trip::reprice($tripId);

        $this->assertSame('L300', Trip::find($tripId)->truck_type);
        $this->assertEquals(3850, DB::table('trips')->value('rate'));
    }

    public function test_reassigning_a_trip_takes_the_type_and_price_of_the_new_truck(): void
    {
        $this->price('ELF', 9000);
        $tripId = $this->trip();
        DB::table('trip_stops')->insert(['trip_id' => $tripId, 'store_id' => DB::table('stores')->where('code', '100')->value('id'),
            'depot_id' => $this->depotId, 'delivery_date' => '2026-12-04']);
        $elf = DB::table('trucks')->insertGetId(['plate_number' => 'ELF 1', 'trucker_id' => $this->truckerId, 'truck_type_id' => $this->truckTypeId('ELF')]);

        $this->actingAs($this->userWith('view trips', 'manage trips'))
            ->post(route('trips.reassign', $tripId), ['truck_id' => $elf])->assertSessionHasNoErrors();

        $this->assertSame('ELF', Trip::find($tripId)->truck_type);
        $this->assertEquals(9000, DB::table('trips')->value('rate'));
    }

    public function test_the_audit_trail_names_the_truck_type(): void
    {
        $rate = DB::table('rates')->where('province', 'Cavite')->first();

        $this->actingAs($this->superAdmin())->putJson(route('rates.update', $rate->id), [
            'depot_id' => $this->depotId, 'truck_type_id' => $this->truckTypeId('ELF'), 'province' => 'Cavite',
            'location' => 'CAVITE', 'amount' => 4400, 'effective_date' => '2025-10-01',
        ])->assertOk();

        $entry = DB::table('audit_logs')->where('action', 'rates.update')->sole();
        $this->assertSame('Cavite ELF', $entry->subject_label);
        $this->assertSame(['L300', 'ELF'], json_decode($entry->changes, true)['truck_type_id']);
    }

    private function price(string $type, int $amount): void
    {
        DB::table('rates')->insert([
            'depot_id' => $this->depotId, 'truck_type_id' => $this->truckTypeId($type), 'province' => 'Metro Manila',
            'city' => 'Taguig', 'amount' => $amount, 'effective_date' => '2025-10-01',
        ]);
    }
}
