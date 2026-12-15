<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// The device tier (layouts/theme-script, resources/js/ui/perf.js, the "lite" block of app.css): a phone or a
// weak device gets lighter motion. PHPUnit cannot run the script, so it checks that every layout prints it and
// that the stylesheet still has what the tier switches off.
class DeviceTierTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_layout_decides_the_tier_before_the_first_paint(): void
    {
        // The signed-out layout (guest) and the public pages share the same <head> include as the app layout.
        foreach (['/login', '/support'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertStringContainsString("root.setAttribute('data-perf', tier)", $html, $path);
            $this->assertStringContainsString('truckrbill.perf.auto', $html, $path);
        }

        $this->assertStringContainsString("include('layouts.theme-script')", file_get_contents(resource_path('views/layouts/app.blade.php')));
    }

    public function test_the_signed_in_page_carries_the_tier_script_too(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get('/dashboard')->assertOk()->assertSee("root.setAttribute('data-perf', tier)", false);
    }

    public function test_the_stylesheet_keeps_what_the_lite_tier_switches_off(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        // The blur is what an iPhone paints slowest; the rule must hit the utility classes and the top bar.
        $this->assertStringContainsString("html[data-perf='lite'] [class*='backdrop-blur']", $css);
        $this->assertStringContainsString("html[data-perf='lite'] .shell-bar", $css);
        $this->assertStringContainsString("html[data-perf='lite'] .dt-container table.dataTable tbody tr", $css);
    }

    public function test_the_scripts_ask_the_one_tier_helper(): void
    {
        foreach (['soft-nav', 'sidebar', 'nav-indicator', 'notifications'] as $file) {
            $this->assertStringContainsString("from './perf'", file_get_contents(resource_path('js/ui/' . $file . '.js')), $file);
        }
    }
}
