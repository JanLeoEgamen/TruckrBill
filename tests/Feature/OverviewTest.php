<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\OverviewMetrics;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

// The page behind a sidebar group's title (OverviewController, App\Support\Navigation).
class OverviewTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTruckingData();
    }

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $this->get(route('overview.show', 'operations'))->assertRedirect(route('login'));
    }

    public function test_every_group_shows_a_card_for_each_of_its_pages(): void
    {
        $admin = $this->superAdmin();

        $expected = [
            'operations' => ['trips.index', 'schedule.create', 'bills.index', 'crew-pay.index', 'adjustments.index', 'incidents.index', 'announcements.index'],
            'master-data' => ['truckers.index', 'internal-truckers.index', 'trucks.index', 'drivers.index', 'stores.index', 'rates.index', 'salary-rates.index', 'depots.index', 'gl-accounts.index', 'truck-types.index'],
            'access' => ['roles.index', 'users.index', 'approvals.index', 'settings.index', 'tax-codes.index', 'stop-file-types.index', 'audit-logs.index'],
        ];

        foreach ($expected as $group => $routes) {
            $html = $this->actingAs($admin)->get(route('overview.show', $group))->assertOk()->getContent();

            $this->assertSame(count($routes), substr_count($html, 'data-overview-card'), $group);

            foreach ($routes as $route) {
                $this->assertStringContainsString('href="' . route($route) . '"', $html, $route);
            }
        }
    }

    public function test_the_cards_hold_only_the_pages_this_person_may_open(): void
    {
        $html = $this->actingAs($this->userWith('view users'))->get(route('overview.show', 'access'))
            ->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-overview-card'));
        $this->assertStringContainsString('href="' . route('users.index') . '"', $html);
        $this->assertStringNotContainsString('href="' . route('roles.index') . '"', $html);
        $this->assertStringNotContainsString('href="' . route('audit-logs.index') . '"', $html);
    }

    public function test_a_group_with_nothing_for_this_person_is_not_found(): void
    {
        // Operations has pages, but not for someone who can only see users.
        $this->actingAs($this->userWith('view users'))->get(route('overview.show', 'operations'))->assertNotFound();
        $this->actingAs($this->userWith('view users'))->get(route('overview.show', 'master-data'))->assertNotFound();
        $this->actingAs($this->userWith())->get(route('overview.show', 'access'))->assertNotFound();
    }

    public function test_an_unknown_group_is_not_found(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get(route('overview.show', 'nothing'))->assertNotFound();
        // The Dashboard has no folding group, so it has no overview either.
        $this->actingAs($admin)->get('/overview/dashboard')->assertNotFound();
    }

    public function test_the_group_title_is_the_current_page_on_its_overview(): void
    {
        $html = $this->actingAs($this->superAdmin())->get(route('overview.show', 'master-data'))->assertOk()->getContent();
        $sidebar = substr($html, strpos($html, '<aside id="app-sidebar"'));
        $sidebar = substr($sidebar, 0, strpos($sidebar, '</aside>'));

        $this->assertSame(1, substr_count($sidebar, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('~href="' . preg_quote(route('overview.show', 'master-data'), '~') . '"[^>]*aria-current="page"~s', $sidebar);
        // Its group is the one that stays open.
        $this->assertMatchesRegularExpression('~data-nav-group="master-data"\s+data-has-active~', $sidebar);
    }

    // The figures of a card, by route: [label => value].
    private function figures(object $user, string $group, string $route): array
    {
        $links = Navigation::group($user, $group)['links'];

        return collect(OverviewMetrics::for($user, $links)['figures'][$route] ?? [])->pluck('value', 'label')->all();
    }

    public function test_the_operations_cards_count_trips_bills_and_incidents(): void
    {
        $this->trip(['status' => 'pending']);
        $this->trip(['status' => 'pending']);
        $this->trip(['status' => 'dispatched']);
        $this->trip(['status' => 'closed']);

        foreach (['for_check' => 'TST1', 'closed' => 'TST2', 'returned' => 'TST3', 'archived' => 'TST4'] as $status => $number) {
            DB::table('bills')->insert(['number' => $number, 'trucker_id' => $this->truckerId, 'status' => $status, 'total' => 100, 'period_start' => '2026-11-26', 'period_end' => '2026-11-29', 'created_at' => now(), 'updated_at' => now()]);
        }

        $admin = $this->superAdmin();

        $this->assertSame(['Pending' => 2, 'Confirmed' => 0, 'Dispatched' => 1], $this->figures($admin, 'operations', 'trips.index'));
        // Closed, returned and archived bills are not "in progress".
        $this->assertSame(['In progress' => 1, 'Returned' => 1], $this->figures($admin, 'operations', 'bills.index'));
        $this->assertSame(['Open' => 0], $this->figures($admin, 'operations', 'incidents.index'));

        $this->actingAs($admin)->get(route('overview.show', 'operations'))
            ->assertOk()->assertSee('data-metric', false)->assertSeeInOrder(['Pending', 'Confirmed', 'Dispatched']);
    }

    public function test_a_trucker_only_counts_their_own_company(): void
    {
        $this->trip(['status' => 'pending']);
        $other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking']);
        $this->trip(['status' => 'pending', 'trucker_id' => $other]);
        $this->trip(['status' => 'pending', 'trucker_id' => $other]);

        $user = $this->userWith('confirm trips', 'confirm bills');
        DB::table('users')->where('id', $user->id)->update(['trucker_id' => $this->truckerId]);

        $this->assertSame(1, $this->figures($user->fresh(), 'operations', 'trips.index')['Pending']);

        // An account linked to no company counts nothing.
        $this->assertSame(0, $this->figures($this->userWith('confirm trips'), 'operations', 'trips.index')['Pending']);
        // And someone who may view every company counts them all.
        $this->assertSame(3, $this->figures($this->userWith('view trips'), 'operations', 'trips.index')['Pending']);
    }

    public function test_master_data_counts_the_live_records_of_each_list(): void
    {
        DB::table('truckers')->insert(['code' => 'OWN', 'company_name' => 'Our Own', 'fleet' => 'Internal']);
        DB::table('truckers')->insert(['code' => 'GON', 'company_name' => 'Gone', 'deleted_at' => now()]);

        $admin = $this->superAdmin();
        $lists = $this->charts($admin, 'master-data')['Records by list'];

        // The two trucker pages share a table: the outside companies and our own are counted apart, a deleted one not at all.
        $this->assertSame(1, $lists['Truckers']);
        $this->assertSame(1, $lists['Internal truckers']);
        $this->assertSame(2, $lists['Stores']);
        $this->assertSame(1, $lists['Trucks']);

        // Two stat cards for the whole group, not ten identical ones.
        $summary = collect(OverviewMetrics::for($admin, Navigation::group($admin, 'master-data')['links'])['summary'])->pluck('value', 'label')->all();

        $this->assertSame(array_sum($lists), $summary['Records in all lists']);
        $this->assertSame(count(array_filter($lists, fn (int $value) => $value === 0)), $summary['Empty lists']);

        $this->actingAs($admin)->get(route('overview.show', 'master-data'))->assertOk()->assertSee('Empty lists');
    }

    public function test_the_access_cards_count_users_roles_codes_and_this_weeks_entries(): void
    {
        $admin = $this->superAdmin();
        User::factory()->create()->delete();

        DB::table('audit_logs')->insert([
            ['event' => 'action', 'action' => 'x', 'description' => 'new', 'outcome' => 'success', 'created_at' => now()->subDay()],
            ['event' => 'action', 'action' => 'x', 'description' => 'old', 'outcome' => 'success', 'created_at' => now()->subDays(30)],
        ]);

        $this->assertSame(['Accounts' => 1], $this->figures($admin, 'access', 'users.index'));
        $this->assertSame(['Defined' => DB::table('roles')->count()], $this->figures($admin, 'access', 'roles.index'));
        $this->assertSame(['Codes' => DB::table('tax_codes')->count()], $this->figures($admin, 'access', 'tax-codes.index'));
        $this->assertSame(['Last 7 days' => 1], $this->figures($admin, 'access', 'audit-logs.index'));
    }

    public function test_a_group_is_read_with_one_query_per_table_however_many_pages_it_has(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin);

        // Only the metrics are counted: the permission checks of the menu are not what is measured here.
        $queries = function (string $group) use ($admin) {
            $links = Navigation::group($admin, $group)['links'];

            DB::flushQueryLog();
            DB::enableQueryLog();
            OverviewMetrics::for($admin, $links);

            return count(DB::getQueryLog());
        };

        // Ten lists, one query. Access: users, roles and tax codes in one query, then the audit trail by day and the people by role. Operations: trips, bills, incidents.
        $this->assertSame(1, $queries('master-data'));
        $this->assertSame(3, $queries('access'));
        $this->assertSame(3, $queries('operations'));
    }

    // The charts of a group, by title: [title => [label => value]].
    private function charts(object $user, string $group): array
    {
        $charts = OverviewMetrics::for($user, Navigation::group($user, $group)['links'])['charts'];

        return collect($charts)->mapWithKeys(fn (array $chart) => [$chart['title'] => collect($chart['bars'])->pluck('value', 'label')->all()])->all();
    }

    public function test_every_number_is_its_own_card_that_leads_to_the_filtered_list(): void
    {
        $this->trip(['status' => 'pending']);

        $html = $this->actingAs($this->superAdmin())->get(route('overview.show', 'operations'))->assertOk()->getContent();

        // Trips (3) + Bills (2) + Incidents (1).
        $this->assertSame(6, substr_count($html, 'data-metric'));
        $this->assertStringContainsString('href="' . route('trips.index', ['status' => 'pending']) . '"', $html);
        $this->assertStringContainsString('href="' . route('bills.index', ['status' => 'returned']) . '"', $html);
    }

    public function test_the_operations_charts_show_trips_by_status_and_bills_by_stage_and_hide_when_empty(): void
    {
        $admin = $this->superAdmin();

        // Nothing yet: no chart of nothing.
        $this->assertSame([], $this->charts($admin, 'operations'));

        $this->trip(['status' => 'pending']);
        $this->trip(['status' => 'closed']);
        $this->trip(['status' => 'closed']);
        DB::table('bills')->insert(['number' => 'TST1', 'trucker_id' => $this->truckerId, 'status' => 'for_check', 'total' => 1, 'period_start' => '2026-11-26', 'period_end' => '2026-11-29', 'created_at' => now(), 'updated_at' => now()]);

        $charts = $this->charts($admin, 'operations');

        $this->assertSame(['Pending' => 1, 'Closed' => 2], array_filter($charts['Trips by status']));
        $this->assertSame(['For check' => 1], array_filter($charts['Bills by stage']));

        $this->actingAs($admin)->get(route('overview.show', 'operations'))
            ->assertOk()->assertSee('data-chart="rows"', false)->assertSee('Trips by status');
    }

    public function test_a_trucker_charts_only_their_own_company(): void
    {
        $other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Trucking']);
        $this->trip(['status' => 'pending']);
        $this->trip(['status' => 'closed', 'trucker_id' => $other]);

        $user = $this->userWith('confirm trips');
        DB::table('users')->where('id', $user->id)->update(['trucker_id' => $this->truckerId]);

        $this->assertSame(['Pending' => 1], array_filter($this->charts($user->fresh(), 'operations')['Trips by status']));
    }

    public function test_master_data_charts_the_lists_biggest_first(): void
    {
        $chart = OverviewMetrics::for($this->superAdmin(), Navigation::group($this->superAdmin(), 'master-data')['links'])['charts'][0];

        $this->assertSame('Records by list', $chart['title']);
        $this->assertCount(10, $chart['bars']);
        $values = array_column($chart['bars'], 'value');
        $sorted = $values;
        rsort($sorted);
        $this->assertSame($sorted, $values);
        $this->assertSame(100.0, (float) $chart['bars'][0]['share']);
    }

    public function test_the_access_charts_show_seven_days_of_activity_and_people_by_role(): void
    {
        $admin = $this->superAdmin();
        DB::table('audit_logs')->insert([
            ['event' => 'action', 'action' => 'x', 'description' => 'a', 'outcome' => 'success', 'created_at' => now()],
            ['event' => 'action', 'action' => 'x', 'description' => 'b', 'outcome' => 'success', 'created_at' => now()],
            ['event' => 'action', 'action' => 'x', 'description' => 'c', 'outcome' => 'success', 'created_at' => now()->subDays(2)],
            ['event' => 'action', 'action' => 'x', 'description' => 'old', 'outcome' => 'success', 'created_at' => now()->subDays(9)],
        ]);

        $charts = $this->charts($admin, 'access');
        $days = $charts['Activity, last 7 days'];

        // Seven bars, quiet days included; the last one is today.
        $this->assertCount(7, $days);
        $this->assertSame(3, array_sum($days));
        $this->assertSame(2, array_values($days)[6]);
        $this->assertSame(['Super Admin' => 1], $charts['People by role']);

        $this->actingAs($admin)->get(route('overview.show', 'access'))
            ->assertOk()->assertSee('data-chart="columns"', false)->assertSee('People by role');
    }

    public function test_charts_need_the_page_they_describe(): void
    {
        // Someone who may open only Users sees people by role, not the audit trail's activity.
        $viewer = $this->userWith('view users');
        // Someone with a role, or there are no people by role to show.
        User::factory()->create()->assignRole(\App\Models\Role::SUPER_ADMIN);

        $charts = $this->charts($viewer, 'access');

        $this->assertArrayHasKey('People by role', $charts);
        $this->assertArrayNotHasKey('Activity, last 7 days', $charts);
    }
}
