{{--
    The public landing page (WelcomeController). Nothing private is on it. A visitor learns the
    app's name and how to get in; someone signed in gets their way back to the dashboard. A module
    that has something public to show (a price list, a tracking box) adds its own section below.
--}}
@php
    $signedIn = auth()->check();
    // The two buttons on the hero: the one with the theme's border, and a quiet one.
    $heroPrimary = 'inline-flex items-center justify-center gap-2 rounded-full bg-accent px-6 py-3 text-sm font-semibold text-accent-on shadow-sm transition focus:outline-none focus:ring-4 focus:ring-indigo-200';
    $heroOutline = 'inline-flex items-center justify-center gap-2 rounded-full border border-gray-300 px-6 py-3 text-sm font-semibold text-gray-700 transition hover:bg-gray-100 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="motion-safe:scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ \App\Models\Setting::appName() }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />

        @include('layouts.theme-script')

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-gray-50 font-sans text-gray-900 antialiased dark:bg-gray-900 dark:text-gray-100">
        <x-public-nav />

        <main class="mx-auto max-w-6xl space-y-6 px-4 pb-16 pt-4 sm:px-6 lg:px-8">
            {{-- Hero --}}
            <section class="accent-frame relative overflow-hidden rounded-3xl p-7 sm:p-12 lg:p-14">
                <div class="relative z-10 max-w-2xl">
                    <h1 class="animate-fade-up text-4xl font-bold leading-[1.1] tracking-tight sm:text-6xl lg:text-7xl">
                        {{ \App\Models\Setting::appName() }}
                    </h1>

                    <div class="mt-8 flex animate-fade-up flex-wrap gap-3" style="animation-delay: 120ms">
                        @if ($signedIn)
                            <a href="{{ route('dashboard') }}" class="{{ $heroPrimary }}">
                                {{ __('Open dashboard') }}
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" /></svg>
                            </a>
                        @else
                            <a href="{{ route('login') }}" class="{{ $heroPrimary }}">
                                {{ __('Log in') }}
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" /></svg>
                            </a>
                            @if (Route::has('register'))
                                <a href="{{ route('register') }}" class="{{ $heroOutline }}">{{ __('Create an account') }}</a>
                            @endif
                        @endif
                    </div>
                </div>

                {{-- Soft rings behind the content, so the hero is not a flat block. --}}
                <div class="pointer-events-none absolute -right-24 -top-24 h-96 w-96 rounded-full border border-indigo-200 dark:border-gray-700" aria-hidden="true"></div>
                <div class="pointer-events-none absolute -bottom-32 right-16 h-80 w-80 rounded-full border border-indigo-200 dark:border-gray-700" aria-hidden="true"></div>
            </section>
        </main>

        <footer class="border-t border-gray-200 py-6 text-center text-xs text-gray-400 dark:border-gray-800 dark:text-gray-500">
            &copy; {{ date('Y') }} {{ \App\Models\Setting::appName() }}
            <span aria-hidden="true">&middot;</span>
            <a href="{{ route('support') }}" class="underline-offset-4 hover:text-gray-600 hover:underline dark:hover:text-gray-300">{{ __('Help and Support') }}</a>
            <span aria-hidden="true">&middot;</span>
            <a href="{{ route('privacy-policy') }}" class="underline-offset-4 hover:text-gray-600 hover:underline dark:hover:text-gray-300">{{ __('Privacy Policy') }}</a>
            <span aria-hidden="true">&middot;</span>
            <a href="{{ route('terms-of-service') }}" class="underline-offset-4 hover:text-gray-600 hover:underline dark:hover:text-gray-300">{{ __('Terms of Service') }}</a>
        </footer>
    </body>
</html>
