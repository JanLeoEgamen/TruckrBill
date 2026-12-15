<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Support\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// The installable app: the manifest, the offline page, the head tags every page prints, the install row of the
// account menu, and the files a browser needs (service worker, icons).
class PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_manifest_is_public_and_follows_the_branding_settings(): void
    {
        Setting::setAppName('Casa Verde Logistics');

        $response = $this->get('/manifest.webmanifest')->assertOk();

        $this->assertStringStartsWith('application/manifest+json', $response->headers->get('Content-Type'));

        $manifest = $response->json();

        $this->assertSame('Casa Verde Logistics', $manifest['name']);
        $this->assertSame('Casa Verde L', $manifest['short_name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/', $manifest['scope']);
        $this->assertSame('/dashboard', $manifest['start_url']);
        $this->assertSame(Theme::accentColor(), $manifest['theme_color']);
    }

    public function test_the_manifest_offers_the_icons_a_browser_needs_to_install(): void
    {
        $icons = collect($this->get('/manifest.webmanifest')->json('icons'));

        $this->assertTrue($icons->contains(fn ($icon) => $icon['sizes'] === '192x192' && $icon['type'] === 'image/png' && $icon['purpose'] === 'any'));
        $this->assertTrue($icons->contains(fn ($icon) => $icon['sizes'] === '512x512' && $icon['purpose'] === 'any'));
        $this->assertTrue($icons->contains(fn ($icon) => $icon['purpose'] === 'maskable'));

        // Every icon it names is a real file.
        foreach (['icon-192.png', 'icon-512.png', 'icon-maskable-512.png', 'apple-touch-icon.png'] as $file) {
            $this->assertFileExists(public_path('images/pwa/' . $file));
        }
    }

    public function test_the_theme_colour_follows_the_saved_theme(): void
    {
        config(['themes.default' => 'emerald']);

        $other = collect(array_keys(Theme::all()))->first(fn ($slug) => $slug !== 'emerald');
        Setting::set(Setting::THEME_ACCENT, $other);

        $this->assertSame(Theme::accentColor(), $this->get('/manifest.webmanifest')->json('theme_color'));
        $this->assertNotSame(Theme::all()['emerald']['accent'], Theme::accentColor());
    }

    public function test_a_big_enough_square_logo_becomes_the_app_icon_and_a_small_one_does_not(): void
    {
        Storage::fake('public');

        Storage::disk('public')->put('branding/big.png', $this->png(256, 256));
        Setting::set(Setting::APP_LOGO, 'branding/big.png');
        request()->attributes->remove('brand');

        $icons = collect($this->get('/manifest.webmanifest')->json('icons'));
        $this->assertTrue($icons->contains(fn ($icon) => $icon['sizes'] === '256x256' && $icon['type'] === 'image/png'));

        // Too small to look good on a home screen: the built-in set is used instead.
        Storage::disk('public')->put('branding/small.png', $this->png(64, 64));
        Setting::set(Setting::APP_LOGO, 'branding/small.png');

        $icons = collect($this->get('/manifest.webmanifest')->json('icons'));
        $this->assertFalse($icons->contains(fn ($icon) => str_contains($icon['sizes'], '64')));
        $this->assertTrue($icons->contains(fn ($icon) => $icon['sizes'] === '192x192'));
    }

    public function test_the_offline_page_is_public_and_needs_no_script(): void
    {
        Setting::setAppName('Casa Verde');

        $this->get('/offline')
            ->assertOk()
            ->assertSee('You are offline')
            ->assertSee('Casa Verde')
            ->assertDontSee('/build/', false);
    }

    public function test_every_head_links_the_manifest(): void
    {
        foreach (['/', '/login', '/support', '/offline'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)
                ->assertSee('<meta name="theme-color" content="' . Theme::accentColor() . '">', false)
                ->assertSee('images/pwa/apple-touch-icon.png', false);
        }

        $this->actingAs($this->superAdmin())->get('/dashboard')
            ->assertOk()
            ->assertSee('<link rel="manifest"', false);
    }

    public function test_the_install_row_is_in_the_account_menu_and_hidden_until_the_browser_offers_it(): void
    {
        $this->actingAs($this->superAdmin())->get('/dashboard')
            ->assertOk()
            ->assertSee('data-pwa-install', false)
            ->assertSee('Install app');
    }

    public function test_the_landing_and_sign_in_pages_carry_the_floating_install_banner(): void
    {
        Setting::setAppName('Casa Verde');

        foreach (['/', '/login'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('data-pwa-banner', false)
                ->assertSee('Install Casa Verde')
                ->assertSee('data-pwa-dismiss', false);
        }

        // Signed in, the account menu row is the way to install: no floating card over the work.
        $this->actingAs($this->superAdmin())->get('/dashboard')->assertDontSee('data-pwa-banner', false);
    }

    public function test_the_service_worker_is_a_plain_file_that_never_stores_a_page(): void
    {
        $worker = file_get_contents(public_path('sw.js'));

        // Only the offline page and the hashed build files are ever kept...
        $this->assertStringContainsString("'/offline'", $worker);
        $this->assertStringContainsString("'/build/'", $worker);
        $this->assertSame(2, substr_count($worker, 'cache.put(') + substr_count($worker, 'cache.add('));
        // ...and only a GET is ever handled.
        $this->assertStringContainsString("request.method !== 'GET'", $worker);
    }

    private function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
