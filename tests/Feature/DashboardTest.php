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

    private function truckerOf(int $truckerId): User
    {
        $user = $this->userWith('confirm trips', 'view dashboard-today', 'view dashboard-calendar');
        DB::table('users')->where('id', $user->id)->update(['trucker_id' => $truckerId]);

        return $user->fresh();
    }
}
