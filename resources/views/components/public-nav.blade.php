@props(['sections' => []])

{{--
    The sticky nav of the public pages (landing, support, privacy policy, terms). `sections` are the
    landing page's own [href, label] pairs, listed first (a landing page with sections of its own passes them).
    On a phone the links fold into a menu that floats over the page, so closing it moves nothing.
--}}
@php
    $signedIn = auth()->check();
    $links = array_merge($sections, [
        [route('support'), __('Help')],
        [route('privacy-policy'), __('Privacy')],
        [route('terms-of-service'), __('Terms')],
    ]);
    $primary = 'inline-flex items-center justify-center rounded-full bg-accent px-5 py-2.5 text-sm font-semibold text-accent-on shadow-sm transition hover:bg-accent-hover focus:outline-none focus:ring-4 focus:ring-gray-300 dark:focus:ring-gray-600';
    $outline = 'inline-flex items-center justify-center rounded-full border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-800 transition hover:bg-gray-100 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 dark:hover:bg-gray-700 dark:focus:ring-gray-700';
@endphp

<header x-data="{ open: false }" @keydown.escape.window="open = false" class="sticky top-0 z-30 border-b border-gray-200/70 bg-gray-50/90 backdrop-blur dark:border-gray-800 dark:bg-gray-900/90">
    <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3 sm:px-6 lg:px-8">
        <a href="{{ route('welcome') }}" class="inline-flex min-w-0 items-center gap-2.5">
            <x-application-logo class="h-9 w-9 shrink-0 fill-current text-gray-900 dark:text-mist" />
            <span class="truncate text-lg font-semibold tracking-tight">{{ \App\Models\Setting::appName() }}</span>
        </a>

        <nav class="hidden items-center gap-1 lg:flex" aria-label="{{ __('Page sections') }}">
            @foreach ($links as [$href, $label])
                <a href="{{ $href }}" @if ($href === url()->current()) aria-current="page" @endif class="whitespace-nowrap aria-[current=page]:font-semibold aria-[current=page]:text-gray-900 dark:aria-[current=page]:text-white rounded-full px-2.5 py-2 text-sm xl:px-3.5 font-medium text-gray-600 transition hover:bg-gray-200/60 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-white">{{ $label }}</a>
            @endforeach
        </nav>

        <div class="flex shrink-0 items-center gap-2 sm:gap-3">
            <x-ui.theme-toggle />

            @if ($signedIn)
                <a href="{{ route('dashboard') }}" class="{{ $primary }}">{{ __('Dashboard') }}</a>
            @else
                <a href="{{ route('login') }}" class="{{ $outline }}">{{ __('Log in') }}</a>
                @if (Route::has('register'))
                    <a href="{{ route('register') }}" class="{{ $primary }} !hidden sm:!inline-flex">{{ __('Sign up') }}</a>
                @endif
            @endif

            <button type="button" @click="open = ! open" :aria-expanded="open.toString()" aria-expanded="false" aria-controls="welcome-menu"
                    class="inline-flex h-10 w-10 items-center justify-center rounded-full border border-gray-200 text-gray-600 hover:bg-gray-100 focus:outline-none focus:ring-4 focus:ring-gray-200 lg:hidden dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700 dark:focus:ring-gray-700">
                <span class="sr-only">{{ __('Menu and links') }}</span>
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16" /></svg>
            </button>
        </div>
    </div>

    <nav id="welcome-menu" x-show="open" x-cloak @click="open = false" @click.outside="open = false" aria-label="{{ __('Page sections') }}"
         class="animate-fade-in absolute inset-x-0 top-full border-b border-gray-200 bg-white px-4 py-2 shadow-card lg:hidden dark:border-gray-800 dark:bg-gray-900">
        @foreach ($links as [$href, $label])
            <a href="{{ $href }}" @if ($href === url()->current()) aria-current="page" @endif class="block aria-[current=page]:font-bold rounded-lg px-3 py-2.5 text-sm font-medium hover:bg-gray-100 dark:hover:bg-gray-800">{{ $label }}</a>
        @endforeach
        @if (! $signedIn && Route::has('register'))
            <a href="{{ route('register') }}" class="block rounded-lg px-3 py-2.5 text-sm font-semibold hover:bg-gray-100 sm:hidden dark:hover:bg-gray-800">{{ __('Sign up') }}</a>
        @endif
    </nav>
</header>
