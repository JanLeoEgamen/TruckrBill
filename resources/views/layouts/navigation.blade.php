{{--
    Application navigation: the logo and name, then one flat list of pages with no groups.

    Desktop (lg+): against the left edge, the height of the window: the logo at the top, level with the top
    bar, and the pages under it, each icon with its name; the circle collapses it to icons only. Below lg the SAME <aside> is a floating bar
    at the bottom of the screen, icons only and no logo (the phone's top bar has it). Both looks are in
    resources/css/app.css, with a notch at the current page and its icon in a circle (resources/js/ui/nav-indicator.js).

    A new module adds one line to $links.
--}}
@php
    $links = [
        ['route' => 'dashboard', 'active' => 'dashboard', 'permission' => null, 'icon' => 'dashboard', 'label' => __('Dashboard')],
        ['route' => 'trips.index', 'active' => 'trips.*', 'permission' => ['view trips', 'confirm trips'], 'icon' => 'trips', 'label' => __('Trips')],
        ['route' => 'schedule.create', 'active' => 'schedule.*', 'permission' => 'upload trips', 'icon' => 'upload', 'label' => __('Upload Schedule')],
        ['route' => 'bills.index', 'active' => 'bills.*', 'permission' => ['view bills', 'confirm bills'], 'icon' => 'bills', 'label' => __('Bills')],
        ['route' => 'truckers.index', 'active' => ['truckers.*', 'trucks.*', 'drivers.*', 'stores.*', 'rates.*', 'depots.*'], 'permission' => 'view masterlists', 'icon' => 'masterlists', 'label' => __('Master Data')],
        ['route' => 'roles.index', 'active' => 'roles.*', 'permission' => 'view roles', 'icon' => 'roles', 'label' => __('Roles')],
        ['route' => 'users.index', 'active' => 'users.*', 'permission' => 'view users', 'icon' => 'users', 'label' => __('Users')],
        ['route' => 'settings.index', 'active' => 'settings.*', 'permission' => 'view settings', 'icon' => 'settings', 'label' => __('System Configuration')],
        ['route' => 'audit-logs.index', 'active' => 'audit-logs.*', 'permission' => 'view audit-logs', 'icon' => 'audit-logs', 'label' => __('Audit Trail')],
    ];
@endphp

<header class="shell-bar fixed inset-x-0 top-0 z-30 flex h-16 items-center gap-3 px-4 lg:hidden">
    <a href="{{ route('dashboard') }}" data-soft-nav class="flex items-center gap-2">
        <x-application-logo class="block h-8 w-auto fill-current text-gray-800 dark:text-white" />
        <span class="font-semibold tracking-tight text-gray-900 dark:text-white">{{ \App\Models\Setting::appName() }}</span>
    </a>
    {{-- Theme switch, notification bell and account menu: one component, also used by the
         desktop bar in layouts/app.blade.php (only one of the two is visible). --}}
    <div class="ml-auto">
        <x-ui.account-bar id="phone" />
    </div>
</header>

{{-- Who is signed in is NOT shown here: the account menu in the top right corner
     (components/ui/account-bar) carries the name, email and role, once. --}}
<aside id="app-sidebar"
       aria-label="{{ __('Main navigation') }}"
       class="fixed z-50">
    {{-- The bar itself, with a notch at the current page, and the circle that floats in the notch with
         that page's icon. Both are drawn and moved by ui/nav-indicator.js. From lg the circle is also the
         button that collapses and expands the menu. --}}
    <svg data-nav-shape class="nav-shape" aria-hidden="true"><path /></svg>
    <button type="button" data-nav-indicator class="nav-orb"
            data-label-collapse="{{ __('Collapse menu') }}"
            data-label-expand="{{ __('Expand menu') }}"
            aria-label="{{ __('Collapse menu') }}"
            aria-expanded="true">
        <span data-nav-orb-icon class="nav-orb-icon" aria-hidden="true"></span>
        <svg class="nav-orb-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
        </svg>
    </button>

    <a href="{{ route('dashboard') }}" data-soft-nav aria-label="{{ \App\Models\Setting::appName() }}"
       class="sidebar-brand rounded-2xl focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200">
        <span class="accent-frame flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-2xl">
            <x-application-logo class="h-7 w-7 fill-current text-gray-900 dark:text-white" />
        </span>
        <span class="sidebar-brand-name truncate text-lg font-semibold tracking-tight text-gray-900 dark:text-white">{{ \App\Models\Setting::appName() }}</span>
    </a>

    <nav data-soft-nav class="relative" aria-label="{{ __('Main navigation') }}">
        @foreach ($links as $link)
            @if ($link['permission'] === null || auth()->user()->canAny((array) $link['permission']))
                <a href="{{ route($link['route']) }}"
                   data-label="{{ $link['label'] }}"
                   aria-label="{{ $link['label'] }}"
                   @if (request()->routeIs(...(array) $link['active'])) aria-current="page" @endif
                   class="sidebar-link flex items-center gap-3 rounded-2xl text-sm font-medium transition {{ request()->routeIs(...(array) $link['active']) ? 'bg-accent text-accent-on shadow-sm' : 'text-gray-500 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white' }}">
                    <x-ui.nav-icon :name="$link['icon']" />
                    <span class="sidebar-label">{{ $link['label'] }}</span>
                </a>
            @endif
        @endforeach
    </nav>
</aside>
