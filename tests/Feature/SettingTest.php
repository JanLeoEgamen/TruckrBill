<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// System configuration: the page of settings (branding, notifications, public pages), who may open
// it, who may change it, and how it saves. The values of each card have their own tests
// (BrandingTest, ThemeTest, NotificationTest, LegalPagesTest, SupportPageTest).
class SettingTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return $overrides + ['app_name' => 'TruckrBill'];
    }

    public function test_the_defaults_apply_until_something_is_saved(): void
    {
        $this->assertSame('TruckrBill', Setting::appName());
        $this->assertNull(Setting::get('no.such.key'));
    }

    public function test_the_page_shows_the_saved_name_to_those_who_may_view_it(): void
    {
        Setting::setAppName('Haul Desk');

        $this->actingAs($this->userWith('view settings'))->get(route('settings.index'))
            ->assertOk()
            ->assertSee('System Configuration')
            ->assertSee('value="Haul Desk"', false)
            // Read only without edit settings: no Save button.
            ->assertDontSee('id="settings-submit"', false);

        $this->actingAs($this->userWith('view settings', 'edit settings'))->get(route('settings.index'))
            ->assertOk()->assertSee('id="settings-submit"', false);

        $this->actingAs($this->userWith('view users'))->get(route('settings.index'))->assertForbidden();
    }

    // The page is tabs inside ONE form: every panel must be in the HTML (a hidden panel is still posted by Save),
    // and the form must not let the browser refuse a submit over a field in a hidden tab.
    public function test_the_page_is_tabs_in_one_form_and_every_panel_is_in_it(): void
    {
        $tabs = ['branding', 'billing', 'maps', 'notifications', 'public-pages'];

        foreach ([$this->userWith('view settings'), $this->userWith('view settings', 'edit settings')] as $user) {
            $html = $this->actingAs($user)->get(route('settings.index'))->assertOk()->getContent();

            foreach ($tabs as $tab) {
                $this->assertStringContainsString('data-settings-tab="' . $tab . '"', $html);
                $this->assertStringContainsString('data-settings-panel="' . $tab . '"', $html);
            }

            // Only the first tab starts selected; the other panels start hidden.
            $this->assertSame(1, substr_count($html, 'aria-selected="true"'));
            $this->assertSame(count($tabs) - 1, preg_match_all('/role="tabpanel"[^>]*class="[^"]*\bhidden\b/', $html));
            $this->assertStringContainsString('novalidate', $html);
        }

        // Fields from every tab live in the same form, so one Save sends them all.
        $html = $this->actingAs($this->superAdmin())->get(route('settings.index'))->getContent();
        $start = strpos($html, '<form id="settings-form"');
        $form = substr($html, $start, strpos($html, '</form>', $start) - $start);

        foreach (['app_name', 'bill_run_day', 'bill_from_day', 'bill_to_day', 'bill_include_older', 'incident_contest_days', 'incident_gl_account_id', 'email_notifications', 'notification_watchers[]', 'support_content', 'privacy_policy_content', 'terms_of_service_content'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $form);
        }
    }

    // The search box, the "Jump to" anchors, the units and the settings that need a switch are markup that
    // settings.js reads (tests/Browser/settings-find.spec.js drives them): keep the hooks, and keep the search
    // box out of what is saved.
    public function test_the_page_has_what_the_search_the_jump_chips_and_the_dimming_read(): void
    {
        $html = $this->actingAs($this->userWith('view settings', 'edit settings'))->get(route('settings.index'))->assertOk()->getContent();

        // A search box with no name and no id: it is not a setting and must never be posted or tracked as an edit.
        $this->assertMatchesRegularExpression('/<input type="search" data-settings-search(?![^>]*\b(?:name|id)=)[^>]*>/', $html);
        $this->assertStringContainsString('data-settings-empty', $html);
        $this->assertStringContainsString('id="settings-discard"', $html);

        // Each titled group is its own container with an anchor the chips scroll to.
        foreach (['weekly-billing', 'incident-reports', 'old-trips', 'trucker-accounts', 'own-trucks', 'stop-files', 'taxes', 'show-maps', 'live-position'] as $anchor) {
            $this->assertStringContainsString('id="section-' . $anchor . '"', $html);
        }

        // A number says what it counts, and a setting that needs a switch names the switches it needs.
        $this->assertStringContainsString('data-unit', $html);
        $this->assertStringContainsString('data-depends-on="maps-enabled maps-live"', $html);
        $this->assertStringContainsString('data-depends-on="maps-enabled maps-routing"', $html);
    }

    public function test_the_billing_days_default_to_a_wednesday_run_of_thursday_to_sunday_and_can_be_changed(): void
    {
        $this->actingAs($this->userWith('view settings', 'edit settings'));
        $days = fn () => [Setting::billingRunDay(), Setting::billingFromDay(), Setting::billingToDay(), Setting::billingIncludesOlder()];

        $this->assertSame([3, 4, 7, true], $days());

        $this->putJson(route('settings.update'), $this->payload(['bill_run_day' => '1', 'bill_from_day' => '1', 'bill_to_day' => '6', 'bill_include_older' => '0']))->assertOk();
        $this->assertSame([1, 1, 6, false], $days());

        $this->putJson(route('settings.update'), $this->payload(['bill_run_day' => '8', 'bill_from_day' => '0']))
            ->assertUnprocessable()->assertJsonValidationErrors(['bill_run_day', 'bill_from_day']);
        $this->assertSame([1, 1, 6, false], $days());
    }

    public function test_the_time_to_contest_incident_reports_is_five_days_and_can_be_changed(): void
    {
        $this->actingAs($this->userWith('view settings', 'edit settings'));

        $this->assertSame(5, Setting::incidentContestDays());

        $this->putJson(route('settings.update'), $this->payload(['incident_contest_days' => '0']))->assertOk();
        $this->assertSame(0, Setting::incidentContestDays());

        $this->putJson(route('settings.update'), $this->payload(['incident_contest_days' => '31']))->assertUnprocessable()->assertJsonValidationErrors('incident_contest_days');
        $this->putJson(route('settings.update'), $this->payload(['incident_contest_days' => '-1']))->assertUnprocessable();
        $this->assertSame(0, Setting::incidentContestDays());
    }

    public function test_the_gl_account_of_incident_charges_is_picked_from_the_list_and_can_be_cleared(): void
    {
        $this->actingAs($this->userWith('view settings', 'edit settings'));
        $account = (int) DB::table('gl_accounts')->insertGetId(['account_number' => '5102', 'name' => 'Towing', 'created_at' => now(), 'updated_at' => now()]);
        $gone = (int) DB::table('gl_accounts')->insertGetId(['account_number' => '5103', 'name' => 'Old', 'deleted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $this->assertNull(Setting::incidentGlAccount());
        $this->get(route('settings.index'))->assertOk()->assertSee('GL account for incident charges')->assertSee('5102 - Towing');

        $this->putJson(route('settings.update'), $this->payload(['incident_gl_account_id' => $account]))->assertOk();
        $this->assertSame(['5102', 'Towing'], [Setting::incidentGlAccount()->account_number, Setting::incidentGlAccount()->name]);

        // Not a number from the list, a deleted account, not a number at all: nothing changes.
        foreach ([999999, $gone, 'abc'] as $bad) {
            $this->putJson(route('settings.update'), $this->payload(['incident_gl_account_id' => $bad]))->assertUnprocessable()->assertJsonValidationErrors('incident_gl_account_id');
        }
        $this->assertSame($account, (int) Setting::incidentGlAccount()->id);

        $this->putJson(route('settings.update'), $this->payload(['incident_gl_account_id' => '']))->assertOk();
        $this->assertNull(Setting::incidentGlAccount());
    }

    public function test_saving_replaces_the_name_and_needs_edit_settings(): void
    {
        $this->actingAs($this->userWith('view settings'))
            ->putJson(route('settings.update'), $this->payload(['app_name' => 'Nope']))->assertForbidden();

        $this->assertSame('TruckrBill', Setting::appName());

        $this->actingAs($this->userWith('edit settings'))
            ->putJson(route('settings.update'), $this->payload(['app_name' => 'Haul Desk']))
            ->assertOk()->assertJsonPath('status', 'success');

        $this->assertSame('Haul Desk', Setting::appName());

        // Saving again replaces the row: still one row per key.
        $this->actingAs($this->superAdmin())->putJson(route('settings.update'), $this->payload(['app_name' => 'Haul Desk 2']))->assertOk();

        $this->assertSame('Haul Desk 2', Setting::appName());
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('settings')->where('key', Setting::APP_NAME)->count());
    }

    public function test_a_save_that_leaves_a_field_out_changes_nothing_there(): void
    {
        Setting::setAppName('Haul Desk');

        $this->actingAs($this->superAdmin())->putJson(route('settings.update'), [])->assertOk();

        $this->assertSame('Haul Desk', Setting::appName());
    }
    public function test_an_editor_gets_the_unsaved_change_indicator_and_a_viewer_does_not(): void
    {
        // The wording the script shows for "Edited" / "Was" / "Undo" and the counter.
        $this->actingAs($this->userWith('view settings', 'edit settings'))->get(route('settings.index'))
            ->assertOk()
            ->assertSee('id="settings-changes"', false)
            ->assertSee('data-label-edited="Edited"', false)
            ->assertSee('data-label-was="Was"', false)
            ->assertSee('data-label-undo="Undo"', false)
            ->assertSee('data-label-changes=":n unsaved changes"', false);

        $this->actingAs($this->userWith('view settings'))->get(route('settings.index'))
            ->assertOk()->assertDontSee('id="settings-changes"', false);
    }

    public function test_the_sidebar_and_dashboard_link_to_the_page_only_with_the_permission(): void
    {
        $this->actingAs($this->userWith('view settings'))->get(route('dashboard'))
            ->assertOk()->assertSee(route('settings.index'), false);

        $this->actingAs($this->userWith('view users'))->get(route('dashboard'))
            ->assertOk()->assertDontSee(route('settings.index'), false);
    }
}
