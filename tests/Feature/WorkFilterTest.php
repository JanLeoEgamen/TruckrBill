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

    public function test_a_plain_visit_to_trips_opens_on_this_week_monday_to_sunday(): void
    {
        $this->travelTo('2026-12-23 10:00:00'); // a Wednesday
        $lastSunday = $this->trip(['delivery_date' => '2026-12-20']);
        $monday = $this->trip(['delivery_date' => '2026-12-21']);
        $sunday = $this->trip(['delivery_date' => '2026-12-27']);
        $nextMonday = $this->trip(['delivery_date' => '2026-12-28']);

        $this->actingAs($this->userWith('view trips'));

        $plain = $this->get(route('trips.index'))->assertOk();
        $this->assertSame(['2026-12-21', '2026-12-27'], [$plain->viewData('filters')['from'], $plain->viewData('filters')['to']]);
        $this->assertTrue($plain->viewData('weekDefault'));
        $plain->assertSee('From Dec 21')->assertSee('Until Dec 27');
        $this->assertListed([], [$monday, $sunday], [$lastSunday, $nextMonday]);

        // The page's own links send the dates, empty for "all dates": that is never turned back into a week.
        $this->assertListed(['from' => '', 'to' => ''], [$lastSunday, $monday, $sunday, $nextMonday], []);
        // A link that carries any filter (the work queue's, the overview's) keeps every date.
        $this->assertListed(['status' => 'pending'], [$lastSunday, $monday, $sunday, $nextMonday], []);
        $this->assertFalse($this->get(route('trips.index', ['status' => 'pending']))->viewData('weekDefault'));
        // The week can be moved by hand.
        $this->assertListed(['from' => '2026-12-28', 'to' => '2026-12-28'], [$nextMonday], [$monday, $sunday]);
    }

    public function test_an_empty_week_says_so_and_offers_all_trips(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        $this->trip(['delivery_date' => '2026-11-02']);

        $this->actingAs($this->userWith('view trips'));

        $this->get(route('trips.index'))->assertOk()->assertSee('No trips this week.')
            ->assertSee(e(route('trips.index', ['from' => '', 'to' => ''])), false);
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
