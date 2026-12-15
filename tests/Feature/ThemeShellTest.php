<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemeShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_account_menu_shows_who_is_signed_in_once_without_calling_an_avatar_service(): void
    {
        $user = $this->superAdmin();
        $user->update(['first_name' => 'Alex', 'last_name' => 'Morgan']);

        $html = $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Alex Morgan')
            ->assertSee(Role::SUPER_ADMIN)
            // The initials in a circle replace the picture from an external avatar
            // service, so the user's name no longer leaves this server.
            ->assertSee('>AM</span>', false)
            ->assertDontSee('ui-avatars.com', false)
            ->getContent();

        // The identity card lives in the account menu only (one per top bar: the phone's
        // and the desktop's); the sidebar does not repeat it.
        $this->assertSame(2, substr_count($html, 'Alex Morgan</p>'));
        $this->assertStringNotContainsString('sidebar-user', $html);
    }

    public function test_a_user_without_a_role_gets_the_card_without_a_role_chip(): void
    {
        $user = User::factory()->create(['first_name' => 'Bea', 'last_name' => 'Cruz']);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Bea Cruz')
            ->assertDontSee(Role::SUPER_ADMIN);
    }

    public function test_the_dashboard_shows_only_the_places_the_user_may_open(): void
    {
        $this->actingAs($this->userWith('view users', 'view settings'))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('users.index'), false)
            ->assertSee(route('settings.index'), false)
            ->assertDontSee(route('roles.index'), false)
            ->assertDontSee(route('audit-logs.index'), false);

        $this->actingAs($this->userWith())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Your account has no pages yet');
    }

    public function test_the_app_has_a_dark_light_switch_in_the_top_right_of_both_bars(): void
    {
        $html = $this->actingAs($this->superAdmin())->get(route('dashboard'))->assertOk()->getContent();

        // Two round icons, one per top bar (the phone's and the desktop's; only one shows), hidden on a
        // phone, where the same switch is a row of each account menu instead (four in all). The sidebar
        // has no labelled row.
        $this->assertSame(4, substr_count($html, 'data-theme-toggle'));
        $this->assertStringContainsString('Switch between dark and light mode', $html);
        $this->assertStringNotContainsString('sidebar-link flex w-full items-center gap-3 rounded-lg border border-gray-200 px-3 py-2 text-left', $html);

        // The theme is set before first paint, from the saved choice or the OS.
        $this->assertStringContainsString("localStorage.getItem('truckrbill.theme')", $html);
        $this->assertStringContainsString("classList.toggle('dark', dark)", $html);
        $this->assertLessThan(strpos($html, '</head>'), strpos($html, "localStorage.getItem('truckrbill.theme')"));
    }

    public function test_the_login_page_has_the_switch_and_the_before_paint_script_too(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('data-theme-toggle', false)
            ->assertSee("localStorage.getItem('truckrbill.theme')", false);
    }

    public function test_every_add_button_floats_on_a_phone_and_sits_in_the_header_from_sm(): void
    {
        $admin = $this->superAdmin();

        // The modules with an "Add ..." action, and the id its page script wires.
        foreach ([
            'roles.index' => 'create-role',
            'users.index' => 'create-user',
        ] as $route => $id) {
            $html = $this->actingAs($admin)->get(route($route))->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, 'data-fab'), $route);
            $this->assertStringContainsString('id="' . $id . '"', $html);
            // Fixed in the corner (clear of a phone's home bar), a round plus that becomes a pill.
            $this->assertStringContainsString('fixed bottom-[calc(1.25rem+env(safe-area-inset-bottom))] right-5', $html);
            $this->assertStringContainsString('sm:static', $html);
        }

        // A page with nothing to add has no floating button.
        $this->actingAs($admin)->get(route('audit-logs.index'))->assertOk()->assertDontSee('data-fab', false);
    }

    public function test_the_sidebar_opens_with_its_names_and_can_be_collapsed(): void
    {
        $html = $this->actingAs($this->superAdmin())->get(route('dashboard'))->assertOk()->getContent();

        // Open unless this browser says otherwise, and that is read before first paint.
        $this->assertDoesNotMatchRegularExpression('/<html[^>]*truckrbill-sidebar-collapsed/', $html);
        $this->assertLessThan(strpos($html, '</head>'), strpos($html, "localStorage.getItem('truckrbill.sidebar.collapsed')"));
        $this->assertStringContainsString('aria-label="Collapse menu"', $this->sidebar($html));
    }

    public function test_the_sidebar_is_the_logo_and_the_pages_in_three_groups(): void
    {
        $html = $this->actingAs($this->superAdmin())->get(route('users.index'))->assertOk()->getContent();
        $sidebar = $this->sidebar($html);

        foreach (['dashboard', 'trips.index', 'schedule.create', 'bills.index', 'incidents.index', 'crew-pay.index', 'truckers.index', 'roles.index', 'users.index', 'settings.index', 'tax-codes.index', 'audit-logs.index'] as $route) {
            $this->assertStringContainsString('href="' . route($route) . '"', $sidebar);
        }

        // The logo that also leads home, Dashboard, 20 pages in three groups, and one link on each group's title.
        $this->assertSame(25, substr_count($sidebar, '<a '));
        foreach (['operations', 'master-data', 'access'] as $group) {
            $this->assertStringContainsString('href="' . route('overview.show', $group) . '"', $sidebar);
        }
        $this->assertStringContainsString('sidebar-brand', $sidebar);
        $this->assertStringContainsString(Setting::appName(), $sidebar);
        // The buttons: the circle that collapses the menu, the chevron of each of the three groups and the phone's "More".
        $this->assertSame(5, substr_count($sidebar, '<button'));
        $this->assertSame(1, substr_count($sidebar, 'data-nav-group="operations"'));
        $this->assertSame(1, substr_count($sidebar, 'data-nav-group="access"'));
        $this->assertSame(1, substr_count($sidebar, 'data-nav-group="master-data"'));
        // The one highlight that slides between the links.
        $this->assertSame(1, substr_count($sidebar, 'data-nav-indicator'));
        $this->assertSame(1, substr_count($sidebar, 'aria-current="page"'));
    }

    public function test_a_phone_keeps_four_pages_in_its_bar_and_the_rest_behind_more(): void
    {
        $sidebar = $this->sidebar($this->actingAs($this->superAdmin())->get(route('dashboard'))->assertOk()->getContent());

        // Twenty-one pages: four stay, seventeen are marked as extra (a group's title is no page of the bar).
        $this->assertSame(17, substr_count($sidebar, 'sidebar-link nav-extra'));
        $this->assertStringContainsString('data-nav-more', $sidebar);
        $this->assertStringContainsString('data-nav-sheet', $sidebar);
    }

    public function test_a_tablet_keeps_eight_pages_in_its_bar_and_the_rest_behind_more(): void
    {
        $sidebar = $this->sidebar($this->actingAs($this->superAdmin())->get(route('dashboard'))->assertOk()->getContent());

        // Twenty-one pages: eight stay on a tablet, thirteen are marked for its sheet, and its More button is shown.
        $this->assertSame(13, substr_count($sidebar, 'nav-extra-md'));
        $this->assertStringContainsString('data-tablet-more', $sidebar);
    }

    public function test_a_menu_that_fits_a_tablet_has_no_tablet_more_button(): void
    {
        // Dashboard, Roles, Users, System Configuration, Tax Codes and Audit Trail: too many for a phone's bar, all of them on a tablet.
        $user = $this->userWith('view users', 'view roles', 'view settings', 'view audit-logs');
        $sidebar = $this->sidebar($this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent());

        $this->assertStringContainsString('data-nav-more', $sidebar);
        $this->assertStringNotContainsString('data-tablet-more', $sidebar);
        $this->assertStringNotContainsString('nav-extra-md', $sidebar);
    }

    public function test_a_short_menu_has_no_more_button(): void
    {
        // Dashboard, Users, System Configuration, Tax Codes and Audit Trail: five still fit.
        $user = $this->userWith('view users', 'view settings', 'view audit-logs');
        $sidebar = $this->sidebar($this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent());

        $this->assertStringNotContainsString('data-nav-more', $sidebar);
        $this->assertStringNotContainsString('nav-extra', $sidebar);
    }

    public function test_the_sidebar_lists_only_the_pages_the_user_may_open(): void
    {
        $sidebar = $this->sidebar($this->actingAs($this->userWith('view users'))->get(route('dashboard'))->assertOk()->getContent());

        // The logo, Dashboard, the title of the Access group and Users.
        $this->assertSame(4, substr_count($sidebar, '<a '));
        $this->assertStringContainsString('href="' . route('users.index') . '"', $sidebar);
        $this->assertStringNotContainsString('href="' . route('roles.index') . '"', $sidebar);
    }

    private function sidebar(string $html): string
    {
        $start = strpos($html, '<aside id="app-sidebar"');

        return substr($html, $start, strpos($html, '</aside>', $start) - $start);
    }

    // The accent is the theme's colour (the Theme class in app/Support); app.css draws it as a border.
    public function test_the_active_link_is_the_accent_pill(): void
    {
        $this->actingAs($this->superAdmin())
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('bg-accent text-accent-on shadow-sm', false);
    }
}
