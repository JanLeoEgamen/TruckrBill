{{--
    Sets the theme BEFORE first paint, so a dark page never flashes light. The choice
    is `truckrbill.theme` in localStorage ('dark' or 'light'), written by the switch
    (resources/js/ui/theme.js); until there is one, the OS setting decides.
    Included in the <head> of both layouts.

    It also prints the COLOUR theme an admin picked (System Configuration -> Branding) as CSS variables
    (the Theme class in app/Support, Theme::css(): brand scale, accent, hero). The string is built only from config/themes.php
    colours turned into "r g b" numbers, never from a request value, so printing it raw is safe. The id lets
    the settings page find the block it previews against.

    The browser tab's icon is here too, because every <head> includes this file: the uploaded logo,
    else the built-in one.
--}}
<link rel="icon" href="{{ \App\Models\Setting::appLogoUrl() ?? asset('images/logo.svg') }}">
{{-- Installing the app (PwaController, public/sw.js, resources/js/ui/pwa.js): the manifest, the colour of the browser's
     bar and of the installed window, and the iOS home screen icon (iOS ignores the manifest's icons). --}}
<link rel="manifest" href="{{ route('pwa.manifest', [], false) }}">
<meta name="theme-color" content="{{ \App\Support\Theme::accentColor() }}">
<link rel="apple-touch-icon" href="{{ asset('images/pwa/apple-touch-icon.png') }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ \App\Models\Setting::appName() }}">
<style id="theme-vars">{!! \App\Support\Theme::css() !!}</style>
<script>
    (function () {
        var dark = false;

        try {
            var stored = localStorage.getItem('truckrbill.theme');

            dark = stored ? stored === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
        } catch (error) {
            // localStorage can throw (private mode): fall back to the OS setting.
            dark = !!(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
        }

        document.documentElement.classList.toggle('dark', dark);
    })();
</script>
{{-- The device tier, also BEFORE first paint: <html data-perf="lite"> on a phone, a tablet or a weak / data saving
     device, "full" on a computer. app.css (the "lite" block at the end) and ui/perf.js read it: lite drops the blur
     behind bars, the layout animations and the per-row entrances, which a phone paints slowly. A person can force
     it: open any page with ?perf=lite, ?perf=full or ?perf=auto (the choice is remembered in this browser). --}}
<script>
    (function () {
        var root = document.documentElement;
        var tier = 'full';

        try {
            var asked = new URLSearchParams(window.location.search).get('perf');

            if (asked === 'lite' || asked === 'full') {
                localStorage.setItem('truckrbill.perf', asked);
            } else if (asked === 'auto') {
                localStorage.removeItem('truckrbill.perf');
                localStorage.removeItem('truckrbill.perf.auto');
            }

            var forced = localStorage.getItem('truckrbill.perf');
            var nav = navigator;
            var match = function (query) { return !!window.matchMedia && window.matchMedia(query).matches; };
            var touch = match('(hover: none) and (pointer: coarse)') || nav.maxTouchPoints > 1;
            var ios = /iP(hone|ad|od)/.test(nav.userAgent) || (nav.platform === 'MacIntel' && nav.maxTouchPoints > 1);
            var weak = (nav.deviceMemory && nav.deviceMemory <= 2) || (nav.hardwareConcurrency && nav.hardwareConcurrency <= 2);
            var saver = !!(nav.connection && nav.connection.saveData) || match('(prefers-reduced-data: reduce)');

            // 'truckrbill.perf.auto' is written by ui/perf.js after this device showed choppy page changes.
            if (forced === 'lite' || forced === 'full') {
                tier = forced;
            } else if (touch || ios || weak || saver || localStorage.getItem('truckrbill.perf.auto') === 'lite') {
                tier = 'lite';
            }
        } catch (error) {
            // Without storage or matchMedia it stays on the full tier.
        }

        root.setAttribute('data-perf', tier);
    })();
</script>
