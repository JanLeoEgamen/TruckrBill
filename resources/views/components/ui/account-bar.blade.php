@props(['id' => 'account'])

{{--
    The signed-in person's corner: the dark / light switch, the notification bell and the
    account menu (Profile, Log Out). It sits in the TOP RIGHT of every page: a bar of its own
    from lg up (layouts/app.blade.php), and the right end of the phone's top bar below that
    (layouts/navigation.blade.php). The sidebar no longer carries these links.

    The bell is the point of the corner: its badge is always in sight, and opening it shows
    the latest few notifications right there. resources/js/ui/notifications.js fills the badge
    (`data-notif-badge`, a small poll), the list (`data-notif-list`, loaded when the panel
    opens and again when something new arrives) and rings the bell for a new one.

    The panels carry `data-menu-panel` + `data-open` (flipped by Alpine from `open`, nothing else) and app.css animates
    them IN and OUT with plain CSS (opacity + a small slide, `display` switched at the end of the exit via
    transition-behavior: allow-discrete). Do not use x-show / x-transition here: an interrupted JS transition left an
    open menu stuck at its invisible start frame (chevron up, no panel). A browser without allow-discrete just opens
    and closes instantly.

    The component is rendered twice per page (phone bar + desktop bar, only one of them
    visible), so every id carries the `id` prop; the script paints all badges and lists.

    On a phone the panels span the screen's width (`inset-x-4`, anchored to the fixed top bar);
    from sm up they hang under their button.
--}}
@php
    $user = Auth::user();
    $initials = mb_strtoupper(mb_substr($user->first_name, 0, 1)) . mb_strtoupper(mb_substr($user->last_name, 0, 1));
    $role = $user->getRoleNames()->first();
    // Trucker accounts only (one query, once a request): the company in use, and the others to switch to.
    $companies = $user->companies();
    $activeCompany = $companies->firstWhere('id', (int) $user->trucker_id);
    $combined = $companies->count() > 1 && \App\Models\Setting::companyMode() === 'combined';
    $roundButton = 'relative inline-flex h-10 w-10 items-center justify-center rounded-full border border-gray-200 bg-white text-gray-500 shadow-sm transition hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white dark:focus:ring-gray-700';
    $panel = 'absolute z-50 mt-2 overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-card-lift dark:border-gray-700 dark:bg-gray-800';
    $menuItem = 'flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left text-sm font-medium text-gray-700 transition hover:bg-gray-100 hover:text-gray-900 focus:bg-gray-100 focus:outline-none dark:text-gray-200 dark:hover:bg-gray-700 dark:hover:text-white dark:focus:bg-gray-700';
@endphp

<div class="flex items-center gap-2">
    {{-- Opens the page's guide (components/module-guide). Hidden by app.css unless the page has one. --}}
    <button type="button" data-guide-open x-on:click="$dispatch('open-modal', 'module-guide')"
            title="{{ __('How this page works') }}" aria-label="{{ __('How this page works') }}" aria-haspopup="dialog"
            class="{{ $roundButton }} text-base font-semibold">?</button>

    {{-- On a phone this switch is a row of the account menu below: five round buttons would crowd the bar. --}}
    <x-ui.theme-toggle class="bg-white shadow-sm max-sm:hidden dark:bg-gray-800" />

    {{-- The bell + its latest notifications. `sm:relative`: on a phone the panel anchors to the bar. --}}
    <div class="sm:relative" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
        <button type="button"
                data-notif-bell
                @click="open = ! open; if (open) $dispatch('notif-open')"
                :aria-expanded="open ? 'true' : 'false'"
                aria-haspopup="true"
                aria-controls="{{ $id }}-notifications"
                title="{{ __('Notifications') }}"
                class="{{ $roundButton }}">
            <span class="sr-only">{{ __('Notifications') }}</span>
            <svg data-notif-icon class="h-5 w-5 origin-top" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" /></svg>
            <span data-notif-badge data-feed-url="{{ route('notifications.feed') }}" aria-live="polite"
                  class="absolute -right-1 -top-1 hidden min-w-[1.25rem] rounded-full bg-accent px-1 text-center text-[11px] font-semibold leading-5 text-accent-on ring-2 ring-gray-50 dark:ring-gray-900">0</span>
        </button>

        {{-- A new arrival, announced here (notifications.js). In the page from the start, so a screen reader hears it. --}}
        <div data-notif-popup role="status" class="absolute inset-x-4 top-full z-50 mt-2 origin-top-right sm:inset-x-auto sm:right-0 sm:top-auto sm:w-80"></div>

        <div id="{{ $id }}-notifications" data-notif-panel
             data-menu-panel data-open="false" :data-open="open ? 'true' : 'false'" :aria-hidden="open ? 'false' : 'true'"
             class="{{ $panel }} inset-x-4 top-full origin-top-right sm:inset-x-auto sm:right-0 sm:top-auto sm:w-[24rem]">
            <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-4 py-3 dark:border-gray-700">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white">{{ __('Notifications') }}</h3>
                <button type="button" data-notif-read-all data-read-all-url="{{ route('notifications.read-all') }}"
                        class="hidden rounded-full px-2.5 py-1 text-xs font-medium text-gray-600 transition hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-gray-300 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white">
                    {{ __('Mark all as read') }}
                </button>
            </div>

            <ul data-notif-list role="list" data-soft-nav x-on:click="if ($event.target.closest('a')) open = false" class="max-h-[min(24rem,60vh)] divide-y divide-gray-100 overflow-y-auto dark:divide-gray-700/70"></ul>

            <p data-notif-empty class="hidden px-4 py-8 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('You are all caught up.') }}</p>
            <p data-notif-loading data-failed-text="{{ __('Could not load. Close and open again to retry.') }}" class="px-4 py-8 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('Loading...') }}</p>

            <a href="{{ route('notifications.index') }}" data-soft-nav x-on:click="open = false"
               class="block border-t border-gray-100 bg-gray-50/70 px-4 py-3 text-center text-sm font-medium text-gray-700 transition hover:bg-gray-100 hover:text-gray-900 dark:border-gray-700 dark:bg-gray-900/40 dark:text-gray-200 dark:hover:bg-gray-700">
                {{ __('View all notifications') }}
            </a>
        </div>
    </div>

    {{-- The account menu. --}}
    <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
        <button type="button"
                @click="open = ! open"
                :aria-expanded="open ? 'true' : 'false'"
                aria-haspopup="true"
                aria-controls="{{ $id }}-account"
                title="{{ $user->name }}"
                class="flex h-10 items-center gap-2 rounded-full border border-gray-200 bg-white py-1 pl-1 pr-3 text-sm shadow-sm transition hover:bg-gray-100 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-800 dark:hover:bg-gray-700 dark:focus:ring-gray-700 max-sm:pr-1">
            <span class="flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-full bg-accent text-xs font-bold text-accent-on" aria-hidden="true">{{ $initials }}</span>
            <span class="hidden max-w-[9rem] truncate font-medium text-gray-800 dark:text-gray-100 xl:block">{{ $user->first_name }}</span>
            <svg class="hidden h-4 w-4 flex-shrink-0 text-gray-400 transition-transform duration-200 sm:block" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7" /></svg>
            <span class="sr-only">{{ __('Account menu') }}</span>
        </button>

        <div id="{{ $id }}-account"
             data-menu-panel data-open="false" :data-open="open ? 'true' : 'false'" :aria-hidden="open ? 'false' : 'true'"
             class="{{ $panel }} right-0 w-72 origin-top-right">
            {{-- Who is signed in. --}}
            <div class="flex items-center gap-3 border-b border-indigo-200 p-4 text-gray-900 dark:border-gray-700 dark:text-white">
                <span class="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-full border-[1.5px] border-accent text-sm font-bold" aria-hidden="true">{{ $initials }}</span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold">{{ $user->name }}</p>
                    <p class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $user->email }}</p>
                    @if ($role)
                        <span class="mt-1 inline-flex rounded-full border border-accent px-2 py-0.5 text-[11px] font-medium">{{ $role }}</span>
                    @endif
                </div>
            </div>

            @if ($activeCompany)
                {{-- The company every page is about. With more than one, each other one is a button (a whole page reload: it is a different set of trips and bills). --}}
                <div class="border-b border-gray-100 px-4 py-3 dark:border-gray-700">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ $combined ? __('Trips and bills of') : __('Working for') }}</p>
                    <p class="mt-0.5 truncate text-sm font-medium text-gray-900 dark:text-white">{{ $combined ? __('All your companies (:count)', ['count' => $companies->count()]) : $activeCompany->company_name }}</p>
                    @if ($combined)
                        <p class="mt-2 text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Drivers and crew for') }}</p>
                        <p class="mt-0.5 truncate text-sm font-medium text-gray-900 dark:text-white">{{ $activeCompany->company_name }}</p>
                    @endif

                    @if ($companies->count() > 1)
                        <form method="POST" action="{{ route('company.switch') }}" class="mt-2 space-y-1">
                            @csrf
                            @foreach ($companies->reject(fn ($company) => (int) $company->id === (int) $activeCompany->id) as $company)
                                <button type="submit" name="trucker_id" value="{{ $company->id }}" class="flex w-full items-center justify-between gap-2 rounded-lg border border-gray-200 px-3 py-1.5 text-left text-xs font-medium text-indigo-700 transition hover:bg-indigo-50 focus:outline-none focus:ring-2 focus:ring-indigo-300 dark:border-gray-600 dark:text-indigo-300 dark:hover:bg-indigo-900/30">
                                    <span class="truncate">{{ $company->company_name }}</span>
                                    <span class="shrink-0 text-gray-500 dark:text-gray-400">{{ __('Switch') }}</span>
                                </button>
                            @endforeach
                        </form>
                    @endif
                </div>
            @endif

            <div class="space-y-0.5 p-2">
                <a href="{{ route('profile.edit') }}" data-soft-nav x-on:click="open = false" class="{{ $menuItem }}">
                    <svg class="h-5 w-5 flex-shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                    {{ __('Profile') }}
                </a>

                {{-- Phone only (from sm the round switch is in the bar). The icon shows where a click goes, as the round one does. --}}
                <button type="button" data-theme-toggle aria-pressed="false" class="{{ $menuItem }} sm:hidden">
                    <svg class="h-5 w-5 flex-shrink-0 text-gray-400 dark:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" /></svg>
                    <svg class="hidden h-5 w-5 flex-shrink-0 text-gray-400 dark:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" /></svg>
                    <span class="dark:hidden">{{ __('Dark mode') }}</span>
                    <span class="hidden dark:inline">{{ __('Light mode') }}</span>
                </button>

                {{-- Hidden until the browser says the app can be installed (resources/js/ui/pwa.js; never inside the installed app). --}}
                <button type="button" data-pwa-install class="{{ $menuItem }} hidden">
                    <svg class="h-5 w-5 flex-shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0 4-4m-4 4-4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" /></svg>
                    {{ __('Install app') }}
                </button>

                <a href="{{ route('support') }}" class="{{ $menuItem }}">
                    <svg class="h-5 w-5 flex-shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    {{ __('Help and Support') }}
                </a>

                <a href="{{ route('privacy-policy') }}" class="{{ $menuItem }}">
                    <svg class="h-5 w-5 flex-shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" /></svg>
                    {{ __('Privacy Policy') }}
                </a>

                <a href="{{ route('terms-of-service') }}" class="{{ $menuItem }}">
                    <svg class="h-5 w-5 flex-shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                    {{ __('Terms of Service') }}
                </a>

                <form method="POST" action="{{ route('logout') }}" data-logout-form data-confirm="{{ __('You will need to sign in again to use the app.') }}" data-confirm-title="{{ __('Log out?') }}" data-confirm-yes="{{ __('Log Out') }}">
                    @csrf
                    <button type="submit" class="{{ $menuItem }}">
                        <svg class="h-5 w-5 flex-shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" /></svg>
                        {{ __('Log Out') }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
