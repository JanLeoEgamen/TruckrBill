@props(['title', 'head' => null, 'account' => true, 'card' => true])

{{--
    The shell of a public text page (no login): the privacy policy, the terms of service and the support
    page. The shared public nav, one white card holding the slot,
    and the footer with the other public pages.

        <x-public-page :title="$title"> ...the card's content... </x-public-page>

    An optional `head` slot adds tags to <head>; `:account="false"` leaves Log in and Sign up out of the nav;
    `:card="false"` gives the slot the bare page, for a page that draws its own cards.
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
        <x-public-nav :account="$account" />

        <main class="mx-auto max-w-3xl px-4 pb-16 pt-6 sm:px-6">
            @if ($card)
                <article class="animate-fade-up rounded-2xl bg-white p-6 shadow-card sm:p-10 dark:bg-gray-800">
                    {{ $slot }}
                </article>
            @else
                {{ $slot }}
            @endif
        </main>

        <footer class="border-t border-gray-200 py-6 text-center text-xs text-gray-400 dark:border-gray-800 dark:text-gray-500">
            &copy; {{ date('Y') }} {{ \App\Models\Setting::appName() }}
            @foreach (['support' => 'Help and Support', 'privacy-policy' => 'Privacy Policy', 'terms-of-service' => 'Terms of Service'] as $routeName => $label)
                <span aria-hidden="true">&middot;</span>
                <a href="{{ route($routeName) }}" class="underline-offset-4 hover:text-gray-600 hover:underline dark:hover:text-gray-300">{{ __($label) }}</a>
            @endforeach
        </footer>
    </body>
</html>
