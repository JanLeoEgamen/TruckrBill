<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Support\Dashboard;
use Database\Seeders\BusinessRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    private const CARDS = ['view dashboard-today', 'view dashboard-reminders', 'view dashboard-calendar'];

    // Words only the card itself draws.
    private const TODAY = '1 trip today';

    private const REMINDER = 'No trips are scheduled for tomorrow.';

    private const CALENDAR = 'Previous month';

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTruckingData();
        $this->travelTo('2026-12-09 09:00:00');
    }

    public function test_each_card_needs_its_own_permission_and_a_trips_permission(): void
    {
        $this->trip(['delivery_date' => '2026-12-09']);

        // The pages without the cards, and the cards without the pages: nothing either way.
        foreach ([['view trips', 'upload trips'], self::CARDS] as $permissions) {
            $this->actingAs($this->userWith(...$permissions))
                ->get(route('dashboard'))
                ->assertOk()
                ->assertDontSee(self::TODAY)
                ->assertDontSee(self::REMINDER)
                ->assertDontSee(self::CALENDAR);
        }

        $this->actingAs($this->userWith('view trips', 'upload trips', ...self::CARDS))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(self::TODAY)
            ->assertSee(self::REMINDER)
            ->assertSee(self::CALENDAR)
            ->assertSee('1 trip on Dec 9');
    }

    public function test_a_trucker_only_counts_their_own_trips(): void
    {
        $this->trip(['delivery_date' => '2026-12-09']);

        $other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking']);

        $this->actingAs($this->truckerOf($other))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('No trips scheduled')
            ->assertDontSee('1 trip on Dec 9');

        $this->actingAs($this->truckerOf($this->truckerId))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(self::TODAY)
            ->assertSee('1 trip on Dec 9');
    }

    public function test_the_big_card_names_the_next_delivery_when_today_has_none(): void
    {
        $this->trip(['delivery_date' => '2026-12-11']);

        $this->actingAs($this->userWith('view trips', 'view dashboard-today'))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('No trips today')
            ->assertSee('The next one is Friday, Dec 11, with 1 trip.');
    }

    public function test_the_calendar_turns_to_the_month_asked_for_and_ignores_anything_else(): void
    {
        $user = $this->userWith('view trips', 'view dashboard-calendar');

        $this->actingAs($user)->get(route('dashboard', ['month' => '2027-01']))->assertOk()->assertSee('January 2027');

        foreach (['2027-13', 'next', ['2027-01']] as $month) {
            $this->get(route('dashboard', ['month' => $month]))->assertOk()->assertSee('December 2026');
        }
    }

    public function test_roles_that_saw_the_work_queue_are_given_the_new_cards(): void
    {
        $this->seedPermissions();
        $this->seed(BusinessRoleSeeder::class);

        // A database from before the cards existed.
        DB::table('permissions')->whereIn('name', self::CARDS)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        (require database_path('migrations/2026_12_11_000004_add_dashboard_permissions.php'))->up();

        $this->assertTrue(Role::findByName('Finance')->hasPermissionTo('view dashboard-today'));
        $this->assertFalse(Role::findByName(Role::CUSTOMER)->hasPermissionTo('view dashboard-today'));
    }

    public function test_the_money_cards_need_their_permission_and_view_bills(): void
    {
        $this->bill('for_manager', 4312, ['for_manager' => '2026-12-04']);
        $cards = ['view dashboard-money', 'view dashboard-pipeline'];

        foreach ([['view bills'], $cards, ['confirm bills', ...$cards]] as $permissions) {
            $this->actingAs($this->userWith(...$permissions))
                ->get(route('dashboard'))
                ->assertOk()
                ->assertDontSee('Not yet paid')
                ->assertDontSee('Where the bills are')
                ->assertDontSee('4,312.00');
        }

        $this->actingAs($this->userWith('view bills', ...$cards))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Not yet paid')
            ->assertSee('Where the bills are')
            ->assertSee('4,312.00')
            ->assertSee('oldest has waited 5 days')
            // No "view trips", so no link to them.
            ->assertDontSee('See the trips');
    }

    public function test_the_money_summary_adds_up_unpaid_paid_this_month_and_delivered_this_month(): void
    {
        $this->bill('for_manager', 1000, ['for_manager' => '2026-12-04']);
        $this->bill('returned', 200, ['returned' => '2026-12-05']);
        // Released this month, last month, and a disapproved one.
        $this->bill('closed', 30, ['for_closing' => '2026-12-02', 'closed' => '2026-12-03']);
        $this->bill('closed', 4000, ['for_closing' => '2026-11-30', 'closed' => '2026-12-03']);
        $this->bill('for_closing', 7, ['for_closing' => '2026-12-08']);
        $this->bill('archived', 50000, ['archived' => '2026-12-03']);

        $this->trip(['status' => 'closed', 'delivery_date' => '2026-12-01', 'rate' => 3850]);
        $this->trip(['status' => 'closed', 'delivery_date' => '2026-12-31', 'rate' => null]);
        $this->trip(['status' => 'closed', 'delivery_date' => '2026-11-30', 'rate' => 999]);
        $this->trip(['status' => 'dispatched', 'delivery_date' => '2026-12-09', 'rate' => 999]);

        $tiles = Dashboard::widgetsFor($this->userWith('view bills', 'view dashboard-money'))['money']['data']['tiles'];

        $this->assertSame([1200.0, 37.0, 3850.0], array_column($tiles, 'amount'));
        $this->assertSame('2 closed trips, before VAT · 1 has no rate', $tiles[2]['note']);
    }

    public function test_the_pipeline_lists_unfinished_bills_in_order_with_the_oldest_wait(): void
    {
        $this->bill('returned', 200, ['returned' => '2026-12-01']);
        $this->bill('for_manager', 1000, ['for_manager' => '2026-12-08']);
        // Left the stage and came back: the wait starts at the return, not the first visit.
        $this->bill('for_manager', 500, ['for_manager' => '2026-11-01', 'returned' => '2026-11-02'], ['for_manager' => '2026-12-06']);
        // Fixing a returned bill writes more events; they do not restart its wait.
        $this->bill('returned', 100, ['returned' => '2026-12-07'], ['returned' => '2026-12-09']);
        $this->bill('closed', 9999, ['closed' => '2026-12-01']);

        $lines = Dashboard::widgetsFor($this->userWith('view bills', 'view dashboard-pipeline'))['pipeline']['data']['lines'];

        $this->assertSame(['For 2nd approval', 'Returned'], array_column($lines, 'label'));
        $this->assertSame([2, 2], array_column($lines, 'count'));
        $this->assertSame([1500.0, 300.0], array_column($lines, 'amount'));
        $this->assertSame([3, 8], array_column($lines, 'days'));
    }

    public function test_the_money_cards_are_given_to_the_roles_that_give_the_final_approval(): void
    {
        $this->seedPermissions();
        $this->seed(BusinessRoleSeeder::class);

        // A database from before the cards existed.
        DB::table('permissions')->whereIn('name', ['view dashboard-money', 'view dashboard-pipeline'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        (require database_path('migrations/2026_12_11_000005_add_money_dashboard_permissions.php'))->up();

        $this->assertTrue(Role::findByName('Manager')->hasPermissionTo('view dashboard-money'));
        $this->assertTrue(Role::findByName('Manager')->hasPermissionTo('view dashboard-pipeline'));
        $this->assertFalse(Role::findByName('Finance')->hasPermissionTo('view dashboard-money'));
        $this->assertFalse(Role::findByName(Role::TRUCKER)->hasPermissionTo('view dashboard-money'));
    }

    // A bill in $status. Each of $history is [status => day]; they are written in the order given.
    private function bill(string $status, float $total, array ...$history): void
    {
        static $number = 0;

        $id = (int) DB::table('bills')->insertGetId([
            'number' => 'TST' . ++$number, 'trucker_id' => $this->truckerId, 'status' => $status, 'total' => $total,
            'period_start' => '2026-11-26', 'period_end' => '2026-11-29',
            'created_at' => '2026-11-01 08:00:00', 'updated_at' => now(),
        ]);

        foreach ($history as $events) {
            foreach ($events as $to => $day) {
                DB::table('bill_events')->insert(['bill_id' => $id, 'action' => 'Step', 'status' => $to, 'created_at' => $day . ' 08:00:00']);
            }
        }
    }

    private function truckerOf(int $truckerId): User
    {
        $user = $this->userWith('confirm trips', 'view dashboard-today', 'view dashboard-calendar');
        DB::table('users')->where('id', $user->id)->update(['trucker_id' => $truckerId]);

        return $user->fresh();
    }
}
