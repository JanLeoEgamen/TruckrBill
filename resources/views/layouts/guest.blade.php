{{--
    Layout of the signed-out pages (log in, register, password reset ...).

    From `lg` it is a split screen: a light brand panel on the left that says what the app is for,
    the form on the right. On a phone only the form shows, under a small brand header.

        <x-guest-layout heading="Welcome back" subheading="Sign in to continue.">
            ...the form...
            <x-slot name="footer"> New here? <a ...>Create an account</a> </x-slot>
        </x-guest-layout>

    `heading` / `subheading` / the `footer` slot are all optional.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        {{-- Only drawn for a signed-in user on a guest-layout page (complete profile, verify email). --}}
        @auth
            <meta name="login-url" content="{{ route('login') }}">
        @endauth

        <title>{{ \App\Models\Setting::appName() }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        @include('layouts.theme-script')

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-gray-50 font-sans text-gray-900 antialiased dark:bg-gray-900">
        <div class="fixed right-4 top-4 z-10">
            <x-ui.theme-toggle />
        </div>

        <div class="min-h-screen lg:grid lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
            {{-- Brand panel (desktop): what the app does, on the same night highway as the landing page. --}}
            <aside class="relative isolate hidden flex-col justify-between gap-8 overflow-hidden bg-hero text-white lg:flex">
                <div class="hero-grid -z-10" aria-hidden="true"></div>
                <div class="hero-glow -right-40 -top-40 -z-10 h-[32rem] w-[32rem]" aria-hidden="true"></div>
                <div class="hero-glow -bottom-40 -left-40 -z-10 h-96 w-96" style="animation-delay: -5s" aria-hidden="true"></div>

                <a href="/" class="inline-flex items-center gap-3 self-start px-12 pt-12">
                    {{-- On white, so a coloured logo stays readable on the dark panel. --}}
                    <span class="flex rounded-xl bg-white p-1.5 text-gray-900">
                        <x-application-logo class="h-8 w-8 fill-current" />
                    </span>
                    <span class="text-xl font-semibold tracking-tight">{{ \App\Models\Setting::appName() }}</span>
                </a>

                <div class="max-w-lg px-12">
                    <h2 class="mb-10 animate-fade-up bg-gradient-to-r from-white via-white to-indigo-300 bg-clip-text pb-1 text-4xl font-bold leading-tight tracking-tight text-transparent xl:text-5xl">
                        {{ __('From delivery schedule to payment.') }}
                    </h2>

                    <x-process-steps />
                </div>

                <div>
                    <x-road />
                    <p class="px-12 py-4 text-xs text-white/50">&copy; {{ date('Y') }} {{ \App\Models\Setting::appName() }}</p>
                </div>
            </aside>

            {{-- Form --}}
            <main class="flex min-h-screen flex-col items-center justify-center px-5 py-12 sm:px-8">
                <a href="/" class="mb-8 inline-flex items-center gap-2.5 lg:hidden">
                    <x-application-logo class="h-9 w-9 fill-current text-gray-900 dark:text-mist" />
                    <span class="text-lg font-semibold tracking-tight text-gray-900 dark:text-white">{{ \App\Models\Setting::appName() }}</span>
                </a>

                <div class="w-full max-w-md animate-fade-up">
                    @if ($attributes->get('heading'))
                        <div class="mb-6">
                            <h1 class="text-2xl font-bold tracking-tight text-gray-900 dark:text-white">{{ $attributes->get('heading') }}</h1>
                            @if ($attributes->get('subheading'))
                                <p class="mt-1.5 text-sm text-gray-500 dark:text-gray-400">{{ $attributes->get('subheading') }}</p>
                            @endif
                        </div>
                    @endif

                    <div class="auth-card rounded-2xl bg-white p-6 shadow-card sm:p-8 dark:bg-gray-800">
                        {{ $slot }}
                    </div>

                    @isset($footer)
                        <p class="mt-6 text-center text-sm text-gray-500 dark:text-gray-400">{{ $footer }}</p>
                    @endisset

                    <p class="mt-4 text-center text-xs text-gray-400 dark:text-gray-500">
                        <a href="{{ route('support') }}" class="underline-offset-4 hover:text-gray-600 hover:underline dark:hover:text-gray-300">{{ __('Help and Support') }}</a>
                        <span aria-hidden="true">&middot;</span>
                        <a href="{{ route('privacy-policy') }}" class="underline-offset-4 hover:text-gray-600 hover:underline dark:hover:text-gray-300">{{ __('Privacy Policy') }}</a>
                        <span aria-hidden="true">&middot;</span>
                        <a href="{{ route('terms-of-service') }}" class="underline-offset-4 hover:text-gray-600 hover:underline dark:hover:text-gray-300">{{ __('Terms of Service') }}</a>
                    </p>
                </div>
            </main>
        </div>
        <x-install-banner />
    </body>
</html>
