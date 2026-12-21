@props(['title', 'head' => null, 'signOut' => false])

{{--
    The shell of the driver's pages (driver/login, driver/trips, driver/closed): public, no account. It has a header
    of its own, not the public pages' nav: the logo and the whole app name (never cut short), the Sign out button when signed in, and the dark mode switch. No menu and no
    Help / Privacy / Terms links: a driver on a phone has one job here, and a menu floating over the keypad got in the way.

        <x-driver-page :title="$title"> ...the page... </x-driver-page>

    An optional `head` slot adds tags to <head> (robots, referrer, refresh). `:sign-out="true"` (the trips page, where
    the phone is signed in) puts a Sign out button in the header, beside the dark mode switch.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title }} &middot; {{ \App\Models\Setting::appName() }}</title>
        {{ $head }}

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        @include('layouts.theme-script')

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-gray-50 font-sans text-gray-900 antialiased dark:bg-gray-900 dark:text-gray-100">
        <header data-driver-header class="border-b border-gray-200/70 bg-gray-50 dark:border-gray-800 dark:bg-gray-900">
            <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
                {{-- Not a link: a driver has nowhere else to go (the public home page is for the company's own staff). --}}
                <div class="flex shrink-0 items-center gap-2.5">
                    <x-application-logo class="h-9 w-9 shrink-0 fill-current text-gray-900 dark:text-mist" />
                    <span class="whitespace-nowrap text-lg font-semibold tracking-tight">{{ \App\Models\Setting::appName() }}</span>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    @if ($signOut)
                        <form method="POST" action="{{ route('driver.sign-out') }}">
                            @csrf
                            <button type="submit" data-driver-sign-out
                                    class="inline-flex h-10 items-center justify-center gap-2 rounded-full border border-gray-300 bg-white px-4 text-sm font-semibold text-gray-800 transition hover:bg-gray-100 focus:outline-none focus-visible:ring-4 focus-visible:ring-gray-200 max-[339px]:w-10 max-[339px]:px-0 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 dark:hover:bg-gray-700 dark:focus-visible:ring-gray-700">
                                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75" /></svg>
                                <span class="max-[339px]:sr-only">{{ __('Sign out') }}</span>
                            </button>
                        </form>
                    @endif

                    <x-ui.theme-toggle />
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-3xl px-4 pb-12 pt-5 sm:px-6">
            {{ $slot }}
        </main>

        <footer class="py-6 text-center text-xs text-gray-400 dark:text-gray-500">
            &copy; {{ date('Y') }} {{ \App\Models\Setting::appName() }}
        </footer>
    </body>
</html>
