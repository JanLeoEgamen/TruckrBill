<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\Theme;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Throwable;

// What makes the app installable on a phone or a desktop (docs/frontend.md, "Installable app"): the web app
// manifest, and the page the service worker (public/sw.js) shows when there is no network. Both are public:
// the browser asks for them before anybody is signed in, and neither holds anything private.
class PwaController extends Controller
{
    // A home screen icon is a square picture; anything smaller than this blurs, so the built-in set is used.
    private const MIN_LOGO_SIZE = 192;

    // GET /manifest.webmanifest: the name and the colours are the settings (System Configuration -> Branding),
    // never typed here.
    public function manifest(): JsonResponse
    {
        $name = Setting::appName();
        $accent = Theme::accentColor();

        return response()->json([
            'id' => '/',
            'name' => $name,
            'short_name' => mb_strimwidth($name, 0, 12, ''),
            'description' => 'Trucking from delivery schedule to payment.',
            'lang' => str_replace('_', '-', app()->getLocale()),
            // A signed-in person lands on the dashboard; anybody else is sent to sign in first.
            'start_url' => route('dashboard', [], false),
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => '#f7f6f2',
            'theme_color' => $accent,
            'icons' => $this->icons(),
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
    }

    // GET /offline: drawn by the service worker when a page cannot be reached. Static on purpose (no sign in,
    // no query on the page): the worker keeps a copy from when it was installed.
    public function offline()
    {
        return response()->view('offline')->header('Cache-Control', 'no-cache');
    }

    // The uploaded logo when it is a big enough square picture, else the built-in set (public/images/pwa,
    // drawn from logo.svg by scripts/make-pwa-icons.mjs). The maskable icon is the built-in one only: a
    // logo someone uploaded has not been drawn with the safe zone a phone's icon mask cuts into.
    private function icons(): array
    {
        $icons = [];
        $logo = Setting::brand()['logo'] ?? null;

        if ($logo) {
            try {
                $path = Storage::disk('public')->path($logo);
                $size = is_file($path) ? @getimagesize($path) : false;

                if ($size && $size[0] === $size[1] && $size[0] >= self::MIN_LOGO_SIZE) {
                    $icons[] = ['src' => Setting::appLogoUrl(), 'sizes' => $size[0] . 'x' . $size[1], 'type' => $size['mime'], 'purpose' => 'any'];
                }
            } catch (Throwable $error) {
                // The built-in icons below stand.
            }
        }

        if ($icons === []) {
            $icons[] = ['src' => asset('images/pwa/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'];
            $icons[] = ['src' => asset('images/pwa/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'];
        }

        $icons[] = ['src' => asset('images/pwa/icon-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'];

        return $icons;
    }
}
