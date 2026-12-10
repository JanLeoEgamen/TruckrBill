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
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />

        @include('layouts.theme-script')

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-gray-50 font-sans text-gray-900 antialiased dark:bg-gray-900">
        <div class="fixed right-4 top-4 z-10">
            <x-ui.theme-toggle />
        </div>

        <div class="min-h-screen lg:grid lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
            {{-- Brand panel (desktop): the name, and a soft ring so it is not a flat block. --}}
            <aside class="relative hidden flex-col justify-between overflow-hidden border-r-[1.5px] border-accent bg-gradient-to-br from-indigo-100 via-white to-white p-12 text-gray-900 lg:flex dark:from-gray-700 dark:via-gray-800 dark:to-gray-800 dark:text-white">
                <a href="/" class="relative z-10 inline-flex items-center gap-3 self-start">
                    <x-application-logo class="h-10 w-10 fill-current" />
                    <span class="text-xl font-semibold tracking-tight">{{ \App\Models\Setting::appName() }}</span>
                </a>

                <div class="relative z-10 max-w-md">
                    <h2 class="animate-fade-up text-4xl font-bold leading-tight tracking-tight">
                        {{ \App\Models\Setting::appName() }}
                    </h2>
                </div>

                <p class="relative z-10 text-xs text-gray-400">&copy; {{ date('Y') }} {{ \App\Models\Setting::appName() }}</p>

                {{-- A soft ring behind the text, so the panel is not a flat block. --}}
                <span class="pointer-events-none absolute -bottom-40 -right-40 h-96 w-96 rounded-full border border-indigo-200 dark:border-gray-700" aria-hidden="true"></span>
                <span class="pointer-events-none absolute -bottom-24 -right-24 h-72 w-72 rounded-full border border-indigo-200 dark:border-gray-700" aria-hidden="true"></span>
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

                    <div class="rounded-2xl bg-white p-6 shadow-card sm:p-8 dark:bg-gray-800">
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
    </body>
</html>
