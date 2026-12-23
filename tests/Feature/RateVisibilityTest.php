<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Support\Dashboard\Reminders;
use App\Support\Dashboard\WorkQueue;
use App\Support\Navigation;
use Database\Seeders\BusinessRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// The depot does not see what a trip pays: the permission "view rates" is what shows a rate, and the Depot and
// Depot Head roles do not hold it.
class RateVisibilityTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTruckingData();
    }

    // What a depot account holds, without "view rates".
    private function depot(string ...$more): User
    {
        return $this->userWith('view trips', 'manage trips', 'dispatch trips', 'view masterlists', 'view work-queue', 'view dashboard-reminders', ...$more);
    }

    private function stopOf(int $tripId): int
    {
        return (int) DB::table('trip_stops')->insertGetId([
            'trip_id' => $tripId, 'store_id' => DB::table('stores')->where('code', '100')->value('id'), 'depot_id' => $this->depotId,
            'delivery_date' => '2026-12-04', 'rate' => 3850, 'rate_basis' => 'City price · Taguig, Metro Manila', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_permission_is_seeded_and_the_depot_roles_do_not_hold_it(): void
    {
        $this->seedPermissions();
        $this->seed(BusinessRoleSeeder::class);

        $this->assertContains('view rates', Role::PERMISSIONS);

        $holds = fn (string $role) => Role::findByName($role, 'web')->hasPermissionTo('view rates');

        foreach (['Trucker', 'Logistics', 'Manager', 'Finance', Role::SUPER_ADMIN] as $role) {
            $this->assertTrue($holds($role), $role . ' sees rates');
        }

        foreach (['Depot', 'Depot Head'] as $role) {
            $this->assertFalse($holds($role), $role . ' does not see rates');
        }
    }

    public function test_the_trip_page_shows_a_depot_no_rate(): void
    {
        $id = $this->trip(['rate' => 3850, 'rate_basis' => 'City price · Taguig, Metro Manila']);
        $this->stopOf($id);

        $this->actingAs($this->depot())->get(route('trips.show', $id))->assertOk()
            ->assertSee('ABC 1234')
            ->assertDontSee('3,850')->assertDontSee('3850')->assertDontSee('No rate')->assertDontSee('City price')
            ->assertDontSee('Trip rate (₱)')->assertDontSee('Set rate');

        $this->actingAs($this->depot('view rates'))->get(route('trips.show', $id))->assertOk()
            ->assertSee('₱3,850.00')->assertSee('City price')->assertSee('Trip rate (₱)');
    }

    public function test_a_depot_does_not_see_a_requested_rate(): void
    {
        $id = $this->trip(['requested_rate' => 4210, 'rate_request_reason' => 'Far away']);

        $this->actingAs($this->depot())->get(route('trips.show', $id))->assertOk()
            ->assertDontSee('4,210')->assertDontSee('The trucker asks for')->assertDontSee('Far away');

        $this->actingAs($this->depot('view rates'))->get(route('trips.show', $id))->assertOk()
            ->assertSee('₱4,210.00')->assertSee('The trucker asks for')->assertSee('Far away');
    }

    public function test_the_trip_list_shows_a_depot_no_rate_and_no_rate_filter(): void
    {
        $this->trip(['rate' => 3850]);
        $this->trip(['rate' => null, 'delivery_date' => '2026-12-05']);

        $this->actingAs($this->depot())->get(route('trips.index', ['from' => '', 'to' => '']))->assertOk()
            ->assertSee('ABC 1234')->assertDontSee('3,850')->assertDontSee('No rate')->assertDontSee('Without a rate');

        // The filter is ignored too: it would tell which trips have no rate.
        $this->get(route('trips.index', ['rate' => 'none']))->assertOk()->assertSee('Dec 4')->assertSee('Dec 5');

        $this->actingAs($this->depot('view rates'))->get(route('trips.index', ['from' => '', 'to' => '']))->assertOk()
            ->assertSee('₱3,850.00')->assertSee('No rate')->assertSee('Without a rate');
    }

    public function test_a_depot_cannot_set_a_rate_even_with_manage_trips(): void
    {
        $id = $this->trip(['rate' => 3850]);
        $this->actingAs($this->depot());

        $this->post(route('trips.rate', $id), ['rate' => 1000])->assertForbidden();

        $this->assertEquals(3850, DB::table('trips')->value('rate'));

        // Someone who sees rates still can, and a rate typed there answers the trucker's request.
        DB::table('trips')->where('id', $id)->update(['requested_rate' => 4000, 'rate_request_reason' => 'Far']);
        $this->actingAs($this->depot('view rates'))->post(route('trips.rate', $id), ['rate' => 4000])->assertSessionHasNoErrors();
        $this->assertEquals(4000, DB::table('trips')->value('rate'));
        $this->assertNull(DB::table('trips')->value('requested_rate'));
        $this->assertNull(DB::table('trips')->value('rate_request_reason'));
    }

    public function test_the_pay_of_our_own_trucks_is_hidden_from_a_depot_but_not_what_it_records(): void
    {
        DB::table('truckers')->where('id', $this->truckerId)->update(['fleet' => 'Internal']);
        $id = $this->trip(['is_internal' => true, 'status' => 'confirmed', 'rate' => 900, 'driver_pay' => 600, 'crew_pay' => 300]);

        $page = $this->actingAs($this->depot())->get(route('trips.show', $id))->assertOk();
        $page->assertDontSee('₱600.00')->assertDontSee('₱900.00')->assertDontSee('Driver amount')->assertDontSee('Crew amount')
            ->assertSee('Helpers (two: Ana / Ben)');

        // Who helped still saves; a typed amount sent by hand is not taken.
        $this->post(route('trips.pay', $id), ['helper' => 'Ana', 'driver_pay' => 1, 'crew_pay' => 1])->assertSessionHasNoErrors();
        $trip = DB::table('trips')->where('id', $id)->first();
        $this->assertSame('Ana', $trip->helper);
        $this->assertEquals(600, $trip->driver_pay);

        $this->actingAs($this->depot('view rates'))->get(route('trips.show', $id))->assertOk()->assertSee('Driver amount');
    }

    public function test_the_price_lists_are_closed_to_a_depot(): void
    {
        $rateId = DB::table('rates')->value('id');
        $this->actingAs($this->depot());

        $this->get(route('rates.index'))->assertForbidden();
        $this->getJson(route('rates.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();
        $this->get(route('rates.history', $rateId))->assertForbidden();
        $this->get(route('salary-rates.index'))->assertForbidden();
        // The other lists stay open to it.
        $this->get(route('stores.index'))->assertOk();
        $this->get(route('trucks.index'))->assertOk();

        // Editing was already closed to it, and stays closed to anyone without view rates.
        $editor = $this->userWith('view masterlists', 'edit masterlists');
        $this->actingAs($editor)->get(route('rates.edit', $rateId))->assertForbidden();
        $this->get(route('rates.import.template'))->assertForbidden();
        $this->get(route('salary-rates.import.template'))->assertForbidden();

        $this->actingAs($this->userWith('view masterlists', 'view rates'))->get(route('rates.index'))->assertOk();
        $this->actingAs($this->userWith('view masterlists', 'edit masterlists', 'view rates'))->get(route('rates.edit', $rateId))->assertOk();
    }

    public function test_the_menu_leaves_the_price_lists_out_for_a_depot(): void
    {
        $links = fn (User $user) => collect(Navigation::group($user, 'master-data')['links'])->pluck('route')->all();

        $depot = $links($this->depot());
        $this->assertContains('stores.index', $depot);
        $this->assertNotContains('rates.index', $depot);
        $this->assertNotContains('salary-rates.index', $depot);

        $this->assertContains('rates.index', $links($this->depot('view rates')));
        $this->assertContains('salary-rates.index', $links($this->superAdmin()));
    }

    public function test_the_dashboard_does_not_tell_a_depot_about_rates(): void
    {
        // A closed trip nobody priced: the reminder "has no rate, so it cannot be billed".
        $this->trip(['status' => 'closed', 'rate' => null, 'delivery_date' => '2026-12-05']);

        $reminders = fn (User $user) => collect(Reminders::forUser($user)['lines'] ?? [])->pluck('text')->implode(' ');

        $this->assertStringNotContainsString('no rate', $reminders($this->depot()));
        $this->assertStringContainsString('no rate', $reminders($this->depot('view rates')));
    }

    public function test_a_rate_request_is_told_to_staff_who_adjust_bills_and_see_rates_only(): void
    {
        $id = $this->trip();
        $trucker = $this->userWith('confirm trips', 'view rates');
        $trucker->forceFill(['trucker_id' => $this->truckerId])->save();
        $depot = $this->depot();
        $logistics = $this->userWith('view trips', 'manage trips', 'adjust bills', 'view rates');

        $this->actingAs($trucker)->post(route('trips.ask-rate', $id), ['requested_rate' => 4200, 'reason' => 'Far'])->assertSessionHasNoErrors();

        $told = DB::table('user_notifications')->where('type', 'trip_rate_requested')->pluck('user_id')->map(fn ($user) => (int) $user)->all();

        $this->assertContains($logistics->id, $told);
        $this->assertNotContains($depot->id, $told);

        // Other news about a trip still reaches the depot.
        $this->actingAs($trucker)->post(route('trips.decline', $this->trip(['delivery_date' => '2026-12-06'])), ['reason' => 'Truck broke'])->assertSessionHasNoErrors();
        $this->assertContains($depot->id, DB::table('user_notifications')->where('type', 'trip_declined')->pluck('user_id')->map(fn ($user) => (int) $user)->all());
    }

    public function test_the_data_migration_gives_everyone_but_the_depot_roles_the_permission(): void
    {
        $this->seedPermissions();
        DB::table('permissions')->where('name', 'view rates')->delete();

        $make = fn (string $name) => (int) DB::table('roles')->insertGetId(['name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        $ids = ['Logistics' => $make('Logistics'), 'Depot' => $make('Depot'), 'Depot Head' => $make('Depot Head'), 'Custom' => $make('Custom')];

        (include base_path('database/migrations/2026_12_22_000010_add_view_rates_permission.php'))->up();

        $permission = DB::table('permissions')->where('name', 'view rates')->value('id');
        $holders = DB::table('role_has_permissions')->where('permission_id', $permission)->pluck('role_id')->map(fn ($id) => (int) $id)->all();

        $this->assertContains($ids['Logistics'], $holders);
        $this->assertContains($ids['Custom'], $holders);
        $this->assertNotContains($ids['Depot'], $holders);
        $this->assertNotContains($ids['Depot Head'], $holders);
    }
}
