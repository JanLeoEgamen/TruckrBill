{{--
    Application navigation.

    Desktop (lg+): the logo and name, and under them a white panel with the pages in groups that fold.
    The round handle beside the logo collapses it to icons (ui/sidebar.js, which also folds the
    groups and remembers both). The page you are on is filled with the theme colour.

    Below lg the SAME <aside> is a floating bar at the bottom of the screen: no groups and no logo (the
    phone's top bar has it), with a notch and a circle at the current page (ui/nav-indicator.js). Every
    page in it is an icon with a short name, and "More" opens the rest (ui/sidebar.js): a phone (below sm)
    keeps the first four (five pages or fewer all stay), a tablet the first eight (nine or fewer all stay).
    All of these looks are in resources/css/app.css.

    A new module adds one line in App\Support\Navigation. Their order is the order of importance on a phone.
--}}
@php
    // The groups and their pages, only what this person may open (App\Support\Navigation; the group
    // overview pages draw their cards from the same list).
    $groups = \App\Support\Navigation::for(auth()->user());

    // The group whose overview page is open, if one is.
    $overview = request()->routeIs('overview.show') ? request()->route('group') : null;

    // The pages a phone keeps behind "More", and the (fewer) ones a tablet does: its bar is wider, but
    // twenty icons in it were still about 20 px each, with the circle sitting on its neighbours.
    $routes = collect($groups)->flatMap(fn (array $group) => $group['links'])->pluck('route');
    $extra = $routes->count() > 5 ? $routes->slice(4)->all() : [];
    $extraTablet = $routes->count() > 9 ? $routes->slice(8)->all() : [];
@endphp

<header class="shell-bar fixed inset-x-0 top-0 z-30 flex h-16 items-center gap-3 px-4 lg:hidden">
    <a href="{{ route('dashboard') }}" data-soft-nav aria-label="{{ \App\Models\Setting::appName() }}" class="flex min-w-0 items-center gap-2">
        <x-application-logo class="block h-8 w-auto flex-shrink-0 fill-current text-gray-800 dark:text-white" />
        {{-- A very narrow phone has room for the logo only. --}}
        <span class="truncate font-semibold tracking-tight text-gray-900 max-[359px]:hidden dark:text-white">{{ \App\Models\Setting::appName() }}</span>
    </a>
    {{-- Page search (a round icon that opens a layer over this bar), then the "?" guide, notification
         bell and account menu (the dark / light switch is in that menu on a phone). The account bar is one
         component, also used by the desktop bar in layouts/app.blade.php (only one of the two is visible). --}}
    <div class="ml-auto flex items-center gap-2">
        @can('view quick-links')
            <x-ui.quick-links id="phone" />
        @endcan
        <x-ui.account-bar id="phone" />
    </div>
</header>

{{-- Who is signed in is NOT shown here: the account menu in the top right corner
     (components/ui/account-bar) carries the name, email and role, once. --}}
<aside id="app-sidebar"
       aria-label="{{ __('Main navigation') }}"
       class="fixed z-50">
    {{-- The phone's bar, with a notch at the current page, and the circle that floats in the notch with
         that page's icon. Both are drawn and moved by ui/nav-indicator.js. --}}
    <svg data-nav-shape class="nav-shape" aria-hidden="true"><path /></svg>
    <span data-nav-indicator class="nav-orb" aria-hidden="true">
        <span data-nav-orb-icon class="nav-orb-icon"></span>
    </span>

    <a href="{{ route('dashboard') }}" data-soft-nav aria-label="{{ \App\Models\Setting::appName() }}"
       class="sidebar-brand rounded-2xl focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200">
        <x-application-logo class="h-8 w-8 flex-shrink-0 fill-current text-gray-900 dark:text-white" />
        <span class="sidebar-brand-name truncate text-lg font-semibold tracking-tight text-gray-900 dark:text-white">{{ \App\Models\Setting::appName() }}</span>
    </a>

    <button type="button" data-sidebar-toggle class="sidebar-handle"
            data-label-collapse="{{ __('Collapse menu') }}"
            data-label-expand="{{ __('Expand menu') }}"
            aria-label="{{ __('Collapse menu') }}"
            aria-expanded="true">
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M15 19l-7-7 7-7" />
        </svg>
    </button>

    <div class="sidebar-panel">
        <nav data-soft-nav class="sidebar-scroll relative" aria-label="{{ __('Main navigation') }}">
            @foreach ($groups as $group)
                @php
                    $links = $group['links'];
                    $holdsPage = $overview === $group['key'] || collect($links)->contains(fn (array $link) => request()->routeIs(...(array) $link['active']));
                @endphp

                @continue(! $links)

                @if ($group['key'])
                    <div class="nav-group" data-nav-group="{{ $group['key'] }}" @if ($holdsPage) data-has-active @endif>
                        {{-- The title is two controls: the name leads to the group's overview page, the chevron folds the group. --}}
                        <div class="nav-group-title">
                            <a href="{{ route('overview.show', $group['key']) }}" class="nav-group-link"
                               data-label="{{ $group['label'] }}" aria-label="{{ $group['label'] }}" title="{{ $group['label'] }}"
                               @if ($overview === $group['key']) aria-current="page" @endif>
                                <x-ui.nav-icon :name="$group['icon']" />
                                <span class="nav-group-name">{{ $group['label'] }}</span>
                            </a>
                            <button type="button" class="nav-group-fold" aria-expanded="true" aria-controls="nav-group-{{ $group['key'] }}"
                                    aria-label="{{ __('Show or hide :group', ['group' => $group['label']]) }}">
                                <svg class="nav-chevron h-4 w-4 flex-shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m19 9-7 7-7-7" /></svg>
                            </button>
                        </div>
                        <div id="nav-group-{{ $group['key'] }}" class="nav-group-items">
                            <div class="nav-group-inner" data-title="{{ $group['label'] }}">
                @endif

                @foreach ($links as $link)
                    <a href="{{ route($link['route']) }}"
                       data-label="{{ $link['label'] }}"
                       aria-label="{{ $link['label'] }}"
                       title="{{ $link['label'] }}"
                       @if (request()->routeIs(...(array) $link['active'])) aria-current="page" @endif
                       class="sidebar-link {{ in_array($link['route'], $extra, true) ? 'nav-extra' : '' }} {{ in_array($link['route'], $extraTablet, true) ? 'nav-extra-md' : '' }} flex items-center gap-3 rounded-xl text-sm font-medium transition {{ request()->routeIs(...(array) $link['active']) ? 'bg-accent text-accent-on shadow-sm' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white' }}">
                        <x-ui.nav-icon :name="$link['icon']" />
                        <span class="sidebar-label">{{ $link['label'] }}</span>
                        <span class="nav-short" aria-hidden="true">{{ $link['short'] }}</span>
                    </a>
                @endforeach

                @if ($group['key'])
                            </div>
                        </div>
                    </div>
                @endif
            @endforeach

            @if ($extra)
                <button type="button" data-nav-more @if ($extraTablet) data-tablet-more @endif class="nav-more" aria-expanded="false" aria-controls="nav-sheet" aria-label="{{ __('More pages') }}">
                    <x-ui.nav-icon name="more" />
                    <span class="nav-short" aria-hidden="true">{{ __('More') }}</span>
                </button>
            @endif
        </nav>
    </div>

    {{-- Filled by ui/sidebar.js with copies of the links "More" stands for. Outside the <nav>, so the
         soft navigation still sees one copy of every link there. --}}
    @if ($extra)
        <div id="nav-sheet" data-nav-sheet data-soft-nav class="nav-sheet" hidden></div>
    @endif

    {{-- Runs before the first paint: the folded groups stay folded, except the one that holds this page. --}}
    <script>
        (function () {
            var closed = [];

            try {
                closed = JSON.parse(localStorage.getItem('truckrbill.nav.closed') || '[]');
            } catch (error) {
                // Every group simply starts open.
            }

            document.querySelectorAll('#app-sidebar [data-nav-group]').forEach(function (group) {
                if (closed.indexOf(group.getAttribute('data-nav-group')) !== -1 && !group.hasAttribute('data-has-active')) {
                    group.setAttribute('data-closed', '');
                    group.querySelector('.nav-group-fold').setAttribute('aria-expanded', 'false');
                }
            });
        })();
    </script>
</aside>
