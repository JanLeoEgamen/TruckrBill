<?php

namespace Tests\Feature;

use App\Models\Masterlist;
use App\Support\RateImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// Master Data -> Rates -> History: who added each start date of a price, and the changes made to it.
class RateHistoryTest extends TestCase
{
    use MakesTruckingData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTruckingData();
    }

    private function rate(array $overrides = []): array
    {
        return array_replace([
            'depot_id' => $this->depotId, 'truck_type_id' => $this->truckTypeId('L300'), 'location' => 'MANILA',
            'province' => 'Metro Manila', 'city' => 'Taguig', 'amount' => 3850, 'effective_date' => '2025-10-01',
        ], $overrides);
    }

    private function taguigId(): int
    {
        return (int) DB::table('rates')->where('city', 'Taguig')->value('id');
    }

    public function test_only_real_price_changes_are_recorded_with_who_made_them(): void
    {
        $user = $this->userWith('view masterlists', 'edit masterlists', 'view rates');
        $this->actingAs($user);
        $id = $this->taguigId();

        $this->putJson(route('rates.update', $id), $this->rate(['amount' => '3850.00']))->assertOk();
        $this->assertSame(0, DB::table('rate_histories')->count());

        $this->putJson(route('rates.update', $id), $this->rate(['amount' => 4000]))->assertOk();
        $this->putJson(route('rates.update', $id), $this->rate(['amount' => 4100.5]))->assertOk();

        $version = $this->getJson(route('rates.history', $id))->assertOk()->json('versions.0');

        $this->assertSame([[4000.0, 4100.5], [3850.0, 4000.0]], array_map(
            fn (array $change) => [(float) $change['old_amount'], (float) $change['new_amount']],
            $version['changes']
        ));
        $this->assertSame($user->name, $version['changes'][0]['changed_by']);
        // It was there before anyone was noted as adding it.
        $this->assertNull($version['added_by']);
    }

    public function test_the_history_holds_every_start_date_of_the_same_price_only(): void
    {
        $this->travelTo('2026-12-16 09:00');
        $user = $this->userWith('view masterlists', 'edit masterlists', 'view rates');
        $this->actingAs($user);
        $id = $this->taguigId();

        // "Taguig City" is the place "Taguig" is.
        $this->postJson(route('rates.store'), $this->rate(['city' => 'Taguig City', 'amount' => 4200, 'effective_date' => '2027-01-01']))->assertOk();
        $this->postJson(route('rates.store'), $this->rate(['amount' => 4000, 'effective_date' => '2026-06-01']))->assertOk();
        $this->postJson(route('rates.store'), $this->rate(['city' => 'Pasig']))->assertOk();
        $deleted = Masterlist::create('rates', $this->rate(['effective_date' => '2026-07-01']));
        Masterlist::delete('rates', $deleted);

        $versions = $this->getJson(route('rates.history', $id))->assertOk()->json('versions');

        $this->assertSame(
            [['2027-01-01', 'upcoming', $user->name], ['2026-06-01', 'current', $user->name], ['2025-10-01', 'past', null]],
            array_map(fn (array $version) => [$version['effective_date'], $version['state'], $version['added_by'] ?: null], $versions)
        );
    }

    public function test_an_import_records_who_added_and_changed(): void
    {
        $user = $this->userWith('view masterlists', 'edit masterlists', 'view rates');
        $this->actingAs($user);
        $id = $this->taguigId();

        $result = RateImport::store([
            ['Depot', 'Truck type', 'Area', 'Province', 'City', 'Price per trip', 'Starts on'],
            ['STA ROSA', 'L300', 'MANILA', 'Metro Manila', 'Taguig', '3900', '10/01/2025'],
            ['STA ROSA', 'L300', 'MANILA', 'Metro Manila', 'Taguig', '4300', '01/01/2026'],
        ]);

        $this->assertSame([], $result['errors']);
        $this->assertSame((int) $user->id, (int) DB::table('rates')->whereDate('effective_date', '2026-01-01')->value('created_by'));

        $change = DB::table('rate_histories')->sole();
        $this->assertSame([$id, 3850.0, 3900.0, (int) $user->id], [(int) $change->rate_id, (float) $change->old_amount, (float) $change->new_amount, (int) $change->changed_by]);
    }

    public function test_the_list_shows_each_place_once_at_the_price_in_effect(): void
    {
        $this->travelTo('2026-12-16 09:00');
        $this->actingAs($this->userWith('view masterlists', 'edit masterlists', 'view rates'));
        $old = $this->taguigId();
        $current = Masterlist::create('rates', $this->rate(['city' => 'Taguig City', 'amount' => 4000, 'effective_date' => '2026-06-01']));
        Masterlist::create('rates', $this->rate(['amount' => 4200, 'effective_date' => '2027-01-01']));
        // None of this place has started yet: its first price is the one listed.
        $first = Masterlist::create('rates', $this->rate(['city' => 'Pasig', 'effective_date' => '2027-02-01']));
        Masterlist::create('rates', $this->rate(['city' => 'Pasig', 'effective_date' => '2027-03-01']));
        $cavite = (int) DB::table('rates')->where('province', 'Cavite')->value('id');

        $listed = fn (array $query = []) => collect($this->getJson(route('rates.index', $query), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data'))
            ->pluck('id')->sort()->values()->all();

        $this->assertSame(collect([$current, $first, $cavite])->sort()->values()->all(), $listed());
        $this->assertSame(collect([$current, $first, $cavite])->sort()->values()->all(), $listed(['draw' => 1, 'length' => 10]));

        // Delete is beside each date, in History.
        $action = $this->getJson(route('rates.index'), ['X-Requested-With' => 'XMLHttpRequest'])->json('data.0.action');
        $this->assertStringNotContainsString('data-row-action="delete"', $action);

        $versions = $this->getJson(route('rates.history', $current))->json('versions');
        $this->assertSame(route('rates.destroy', $old), $versions[2]['delete_url']);

        // Without the price in effect, the one before it is listed.
        $this->deleteJson($versions[1]['delete_url'])->assertOk();
        $this->assertContains($old, $listed());
        $this->assertNotContains($current, $listed());
    }

    public function test_seeing_the_history_needs_the_master_data(): void
    {
        $id = $this->taguigId();

        $this->actingAs($this->userWith())->getJson(route('rates.history', $id))->assertForbidden();

        // Looking is enough: no edit permission.
        $this->actingAs($this->userWith('view masterlists', 'view rates'));
        $this->getJson(route('rates.history', $id))->assertOk()->assertJsonMissingPath('versions.0.delete_url');
        $this->getJson(route('rates.history', 999999))->assertNotFound();
        $this->assertStringContainsString('data-history-url', $this->getJson(route('rates.index'), ['X-Requested-With' => 'XMLHttpRequest'])->json('data.0.action'));
    }
}
