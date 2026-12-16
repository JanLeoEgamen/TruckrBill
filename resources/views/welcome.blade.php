{{--
    The public landing page (WelcomeController). Nothing private is on it. A visitor learns the
    app's name and how to get in; someone signed in gets their way back to the dashboard. A module
    that has something public to show (a price list, a tracking box) adds its own section below.
--}}
@php
    $signedIn = auth()->check();
    // The two buttons on the dark hero: a solid white one, and a quiet one.
    $heroPrimary = 'group inline-flex items-center justify-center gap-2 rounded-full bg-white px-7 py-3 text-sm font-semibold text-gray-900 shadow-lg transition hover:-translate-y-0.5 hover:shadow-xl focus:outline-none focus:ring-4 focus:ring-white/40';
    $heroOutline = 'inline-flex items-center justify-center gap-2 rounded-full border border-white/30 px-7 py-3 text-sm font-semibold text-white transition hover:-translate-y-0.5 hover:bg-white/10 focus:outline-none focus:ring-4 focus:ring-white/20';
    // The floating cards: [icon, title, line under it, where it sits, where in its float it starts].
    $moments = [
        ['trips', __('Trip confirmed'), __('The trucker said yes'), 'mr-16', '0s'],
        ['bills', __('Bill approved'), __('Checked and signed off online'), 'ml-16', '-2s'],
        ['roles', __('Payment released'), __('The trucker confirms it arrived'), 'mr-8', '-4s'],
    ];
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
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        @include('layouts.theme-script')

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-gray-50 font-sans text-gray-900 antialiased dark:bg-gray-900 dark:text-gray-100">
        <x-public-nav />

        <main class="mx-auto max-w-6xl space-y-6 px-4 pb-16 pt-4 sm:px-6 lg:px-8">
            {{-- Hero --}}
            <section class="relative isolate overflow-hidden rounded-3xl bg-hero text-white shadow-xl">
                <div class="hero-grid -z-10" aria-hidden="true"></div>
                <div class="hero-glow -right-24 -top-40 -z-10 h-[34rem] w-[34rem]" aria-hidden="true"></div>
                <div class="hero-glow -bottom-48 -left-32 -z-10 h-96 w-96" style="animation-delay: -5s" aria-hidden="true"></div>

                <div class="flex items-center justify-between gap-10 px-7 pt-10 sm:px-12 sm:pt-14 lg:px-14 lg:pt-16">
                    <div class="min-w-0 max-w-2xl">
                        <h1 class="animate-fade-up bg-gradient-to-r from-white via-white to-indigo-300 bg-clip-text pb-1 text-5xl font-bold leading-[1.1] tracking-tight text-transparent sm:text-7xl lg:text-8xl">
                            {{ \App\Models\Setting::appName() }}
                        </h1>
                        <p class="mt-4 animate-fade-up text-lg text-white/75 sm:text-2xl" style="animation-delay: 60ms">
                            {{ __('From delivery schedule to payment, in one place.') }}
                        </p>

                        <div class="mt-8 flex animate-fade-up flex-wrap gap-3" style="animation-delay: 120ms">
                            @if ($signedIn)
                                <a href="{{ route('dashboard') }}" class="{{ $heroPrimary }}">
                                    {{ __('Open dashboard') }}
                                    <svg class="h-4 w-4 transition-transform group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" /></svg>
                                </a>
                            @else
                                <a href="{{ route('login') }}" class="{{ $heroPrimary }}">
                                    {{ __('Log in') }}
                                    <svg class="h-4 w-4 transition-transform group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" /></svg>
                                </a>
                                @if (Route::has('register'))
                                    <a href="{{ route('register') }}" class="{{ $heroOutline }}">{{ __('Create an account') }}</a>
                                @endif
                            @endif
                        </div>
                    </div>

                    <ul class="hidden w-80 shrink-0 space-y-3 lg:block" aria-hidden="true">
                        @foreach ($moments as [$icon, $title, $text, $place, $start])
                            <li class="animate-fade-up {{ $place }}" style="animation-delay: {{ 200 + $loop->index * 150 }}ms">
                                <div class="hero-float flex items-center gap-3 rounded-2xl border border-white/15 bg-white/10 p-3 shadow-lg backdrop-blur" style="animation-delay: {{ $start }}">
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white text-indigo-700">
                                        <x-ui.nav-icon :name="$icon" class="h-5 w-5" />
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block text-sm font-semibold">{{ $title }}</span>
                                        <span class="block text-xs text-white/70">{{ $text }}</span>
                                    </span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <x-road class="mt-4" />
            </section>

            <h2 class="sr-only">{{ __('How it works') }}</h2>
            <x-process-steps layout="cards" />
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
        <x-install-banner />
    </body>
</html>
