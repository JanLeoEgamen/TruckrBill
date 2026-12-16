{{--
    The page the installed app shows when there is no network (public/sw.js keeps a copy of it). It has to work
    with nothing else: no sign in, no query, no script from /build, so its few styles are inline and take their
    colours from the theme variables that layouts/theme-script prints. Its button reloads the page the person
    was on (the service worker serves this page in its place, so the address is still theirs).
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">

        <title>{{ __('You are offline') }} · {{ \App\Models\Setting::appName() }}</title>

        @include('layouts.theme-script')

        <style>
            html { background: #f7f6f2; color: #1c1917; font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; }
            html.dark { background: #141413; color: #f5f5f4; }
            body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1.5rem; box-sizing: border-box; }
            main { max-width: 24rem; text-align: center; }
            img { width: 5rem; height: 5rem; }
            h1 { margin: 1rem 0 .5rem; font-size: 1.5rem; }
            p { margin: 0 0 1.5rem; line-height: 1.5; color: #57534e; }
            html.dark p { color: #a8a29e; }
            button { border: 0; border-radius: .5rem; padding: .7rem 1.4rem; font: inherit; font-weight: 600; cursor: pointer;
                background: rgb(var(--accent, 4 120 87)); color: rgb(var(--accent-on, 255 255 255)); }
            button:focus-visible { outline: 3px solid rgb(var(--accent, 4 120 87) / .45); outline-offset: 2px; }
        </style>
    </head>
    <body>
        <main>
            <img src="{{ \App\Models\Setting::appLogoUrl() ?? asset('images/logo.svg') }}" alt="">
            <h1>{{ __('You are offline') }}</h1>
            <p>{{ __('There is no connection right now, so this page cannot open. Nothing you did is lost. Check your signal or Wi-Fi and try again.') }}</p>
            <button type="button" onclick="location.reload()">{{ __('Try again') }}</button>
        </main>
    </body>
</html>
