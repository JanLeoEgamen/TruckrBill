@props(['sections' => [], 'account' => true])

{{--
    The sticky nav of the public pages (landing, support, privacy policy, terms). `sections` are the
    landing page's own [href, label] pairs, listed first (a landing page with sections of its own passes them).
    On a phone the links fold into a menu that floats over the page, so closing it moves nothing.
    `:account="false"` leaves out Log in and Sign up: a page read by people who need no account.
--}}
@php
    $signedIn = auth()->check();
    $links = array_merge($sections, [
        [route('support'), __('Help')],
        [route('privacy-policy'), __('Privacy')],
        [route('terms-of-service'), __('Terms')],
    ]);
    // One icon per known page; a landing section the page passes in gets the hash.
    $icons = [
        route('support') => 'M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5.25h.008v.008H12v-.008z',
        route('privacy-policy') => 'M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z',
        route('terms-of-service') => 'M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z',
    ];
    $hash = 'M5.25 8.25h15m-16.5 7.5h15m-1.8-13.5l-3.9 19.5m-2.1-19.5l-3.9 19.5';
    $primary = 'inline-flex items-center justify-center rounded-full bg-accent px-5 py-2.5 text-sm font-semibold text-accent-on shadow-sm transition hover:bg-accent-hover focus:outline-none focus:ring-4 focus:ring-gray-300 dark:focus:ring-gray-600';
    $outline = 'inline-flex items-center justify-center rounded-full border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-800 transition hover:bg-gray-100 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 dark:hover:bg-gray-700 dark:focus:ring-gray-700';
@endphp

<header x-data="{ open: false }" @keydown.escape.window="open = false" class="sticky top-0 z-30 border-b border-gray-200/70 bg-gray-50/90 backdrop-blur dark:border-gray-800 dark:bg-gray-900/90">
    <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3 max-[359px]:gap-2 max-[359px]:px-3 sm:px-6 lg:px-8">
        <a href="{{ route('welcome') }}" class="inline-flex min-w-0 items-center gap-2.5">
            <x-application-logo class="h-9 w-9 shrink-0 max-[359px]:h-8 max-[359px]:w-8 fill-current text-gray-900 dark:text-mist" />
            <span class="truncate text-lg font-semibold tracking-tight max-[359px]:text-base">{{ \App\Models\Setting::appName() }}</span>
        </a>

        <nav class="hidden items-center gap-1 lg:flex" aria-label="{{ __('Page sections') }}">
            @foreach ($links as [$href, $label])
                <a href="{{ $href }}" @if ($href === url()->current()) aria-current="page" @endif class="whitespace-nowrap aria-[current=page]:font-semibold aria-[current=page]:text-gray-900 dark:aria-[current=page]:text-white rounded-full px-2.5 py-2 text-sm xl:px-3.5 font-medium text-gray-600 transition hover:bg-gray-200/60 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-white">{{ $label }}</a>
            @endforeach
        </nav>

        <div class="flex shrink-0 items-center gap-2 sm:gap-3">
            <x-ui.theme-toggle />

            @if ($signedIn)
                {{-- A small phone has no room for the words beside the app's name: the same button as an icon. --}}
                <a href="{{ route('dashboard') }}" class="{{ $primary }} max-[399px]:h-10 max-[399px]:w-10 max-[399px]:!p-0">
                    <svg class="h-5 w-5 min-[400px]:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.25 12l8.954-8.955a1.125 1.125 0 011.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75" /></svg>
                    <span class="max-[399px]:sr-only">{{ __('Dashboard') }}</span>
                </a>
            @elseif ($account)
                <a href="{{ route('login') }}" class="{{ $outline }} max-[359px]:!px-3">{{ __('Log in') }}</a>
                @if (Route::has('register'))
                    <a href="{{ route('register') }}" class="{{ $primary }} !hidden sm:!inline-flex">{{ __('Sign up') }}</a>
                @endif
            @endif

            <button type="button" @click="open = ! open" :aria-expanded="open.toString()" aria-expanded="false" aria-controls="welcome-menu"
                    class="inline-flex h-10 w-10 items-center justify-center rounded-full border border-gray-200 text-gray-600 hover:bg-gray-100 focus:outline-none focus:ring-4 focus:ring-gray-200 lg:hidden dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700 dark:focus:ring-gray-700">
                <span class="sr-only">{{ __('Menu and links') }}</span>
                <svg x-show="! open" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16" /></svg>
                <svg x-show="open" x-cloak class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
            </button>
        </div>
    </div>

    {{-- A floating card, not a full-width strip: it sits inside the page margins with its own corners and shadow. --}}
    <nav id="welcome-menu" x-show="open" x-cloak @click="open = false" @click.outside="open = false" aria-label="{{ __('Page sections') }}"
         class="animate-fade-in absolute inset-x-3 top-full mt-2 rounded-2xl border border-gray-200 bg-white p-2 shadow-card sm:inset-x-6 lg:hidden dark:border-gray-700 dark:bg-gray-900">
        <ul class="space-y-0.5">
            @foreach ($links as [$href, $label])
                @php
                    $here = $href === url()->current();
                @endphp
                <li>
                    {{-- The current page uses the theme's real `bg-accent text-accent-on` (app.css draws it), not a variant of it. --}}
                    <a href="{{ $href }}" @if ($here) aria-current="page" @endif
                       class="flex items-center gap-3 rounded-xl px-3 py-3 text-[15px] transition {{ $here ? 'bg-accent font-semibold text-accent-on' : 'font-medium text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800' }}">
                        <svg class="h-5 w-5 shrink-0 {{ $here ? '' : 'opacity-70' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icons[$href] ?? $hash }}" /></svg>
                        <span class="flex-1">{{ $label }}</span>
                        <svg class="h-4 w-4 shrink-0 opacity-50" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8.25 4.5l7.5 7.5-7.5 7.5" /></svg>
                    </a>
                </li>
            @endforeach
        </ul>
        @if ($account && ! $signedIn && Route::has('register'))
            {{-- The header only has room for Sign up from the sm breakpoint, so on a phone it is the menu's action. --}}
            <div class="mt-2 border-t border-gray-100 p-1 pt-3 sm:hidden dark:border-gray-800">
                <a href="{{ route('register') }}" class="{{ $primary }} w-full gap-2 !py-3">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zM3 19.235v-.11a6.375 6.375 0 0112.75 0v.109A12.318 12.318 0 019.374 21c-2.331 0-4.512-.645-6.374-1.766z" /></svg>
                    {{ __('Sign up') }}
                </a>
            </div>
        @endif
    </nav>
</header>
