<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// The filter bar of the work lists: it narrows the list, and junk in the address bar is ignored.
class WorkFilterTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTruckingData();
    }

    public function test_trips_can_be_filtered_by_date_and_missing_rate(): void
    {
        $early = $this->trip(['delivery_date' => '2026-12-04']);
        $late = $this->trip(['delivery_date' => '2026-12-10', 'rate' => null]);

        $this->actingAs($this->userWith('view trips', 'view rates'));

        $this->assertListed(['from' => '2026-12-05'], [$late], [$early]);
        $this->assertListed(['to' => '2026-12-05'], [$early], [$late]);
        $this->assertListed(['rate' => 'none'], [$late], [$early]);
        $this->assertListed(['depot' => $this->depotId + 1], [], [$early, $late]);
        $this->assertListed(['from' => 'soon', 'depot' => 'x', 'trucker' => ['1']], [$early, $late], []);
    }

    public function test_a_trucker_cannot_filter_their_way_to_another_company(): void
    {
        $other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking']);
        $mine = $this->trip();
        $theirs = $this->trip(['trucker_id' => $other, 'delivery_date' => '2026-12-05']);

        $user = $this->userWith('confirm trips');
        DB::table('users')->where('id', $user->id)->update(['trucker_id' => $this->truckerId]);

        $this->actingAs($user->fresh());

        $this->assertListed(['trucker' => $other], [$mine], [$theirs]);
    }

    // The trip's own link is how the list shows it.
    private function assertListed(array $query, array $shown, array $hidden): void
    {
        $response = $this->get(route('trips.index', $query))->assertOk();

        foreach ($shown as $id) {
            $response->assertSee('href="' . route('trips.show', $id) . '"', false);
        }

        foreach ($hidden as $id) {
            $response->assertDontSee('href="' . route('trips.show', $id) . '"', false);
        }
    }
}
