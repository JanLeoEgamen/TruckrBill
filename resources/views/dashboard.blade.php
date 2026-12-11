@php
    $user = auth()->user();
    $first = $user->first_name ?: $user->name;

    // The places this user may open, with a line on what each is for. Each is behind the same
    // permission its controller checks, so no tile 403s. A new module adds its page here.
    $tiles = collect([
        ['permission' => ['view trips', 'confirm trips'], 'route' => 'trips.index', 'icon' => 'trips', 'title' => __('Trips'), 'text' => __('Schedules, dispatch and delivery.')],
        ['permission' => 'upload trips', 'route' => 'schedule.create', 'icon' => 'upload', 'title' => __('Upload Schedule'), 'text' => __('Add the next deliveries.')],
        ['permission' => ['view bills', 'confirm bills'], 'route' => 'bills.index', 'icon' => 'bills', 'title' => __('Bills'), 'text' => __('Approvals, invoices and payment.')],
        ['permission' => 'view masterlists', 'route' => 'truckers.index', 'icon' => 'masterlists', 'title' => __('Master Data'), 'text' => __('Truckers, trucks, stores and rates.')],
        ['permission' => 'view roles', 'route' => 'roles.index', 'icon' => 'roles', 'title' => __('Roles'), 'text' => __('Who may do what.')],
        ['permission' => 'view users', 'route' => 'users.index', 'icon' => 'users', 'title' => __('Users'), 'text' => __('Accounts and their roles.')],
        ['permission' => 'view settings', 'route' => 'settings.index', 'icon' => 'settings', 'title' => __('System Configuration'), 'text' => __('Name, logo and notifications.')],
        ['permission' => 'view audit-logs', 'route' => 'audit-logs.index', 'icon' => 'audit-logs', 'title' => __('Audit Trail'), 'text' => __('Who did what, and when.')],
    ])->filter(fn (array $tile) => $user->canAny((array) $tile['permission']))->values();
@endphp

<x-app-layout>
    {{-- One centred column, in the middle of the window on desktop (level with the sidebar dock). No header
         slot: the greeting is part of the column, so everything shares one axis. --}}
    <div class="mx-auto flex w-full max-w-4xl flex-col justify-center gap-5 px-4 py-6 sm:px-6 lg:min-h-[calc(100vh-5rem)] lg:px-8 lg:pb-24">
        <section class="accent-frame rounded-3xl px-6 py-10 text-center sm:py-12">
            <p class="text-xs font-semibold uppercase tracking-wider text-indigo-700 dark:text-indigo-300">{{ now()->translatedFormat('l, F j') }}</p>

            <div class="mt-3 flex items-center justify-center gap-2">
                <h2 class="text-3xl font-bold tracking-tight text-gray-900 sm:text-4xl dark:text-white">{{ __('Hello, :name', ['name' => $first]) }}</h2>
                <x-module-guide />
            </div>

            <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                @if ($tiles->isEmpty())
                    {{ __('Your account has no pages yet. Ask an administrator to give you a role.') }}
                @else
                    {{ __('Pick a page to get started.') }}
                @endif
            </p>
        </section>

        {{-- Widgets (config/dashboard.php). $widgets holds only what this person may see AND that has
             something to show, each with its data: App\Support\Dashboard is the gate, so this loop
             needs no @can. Empty until a module registers one. --}}
        @foreach ($widgets as $widget)
            <section>
                @include($widget['view'], $widget['data'])
            </section>
        @endforeach

        {{-- Everywhere this user may go: two to a row, and an odd last one sits in the middle. --}}
        @if ($tiles->isNotEmpty())
            <nav data-soft-nav aria-label="{{ __('Jump to') }}" class="flex flex-wrap justify-center gap-5">
                @foreach ($tiles as $tile)
                    <a href="{{ route($tile['route']) }}"
                       class="group flex w-full items-center gap-4 rounded-2xl bg-white p-5 shadow-card transition duration-200 hover:-translate-y-0.5 hover:shadow-card-lift focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 sm:w-[calc(50%-0.625rem)] dark:bg-gray-800 dark:focus-visible:ring-gray-600">
                        <span class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-2xl border-[1.5px] border-accent bg-indigo-100 text-indigo-700 dark:bg-indigo-400/10 dark:text-indigo-300">
                            <x-ui.nav-icon :name="$tile['icon']" class="h-6 w-6" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold text-gray-900 dark:text-white">{{ $tile['title'] }}</span>
                            <span class="mt-0.5 block text-sm text-gray-500 dark:text-gray-400">{{ $tile['text'] }}</span>
                        </span>
                        <svg class="h-4 w-4 flex-shrink-0 text-gray-400 transition group-hover:translate-x-0.5 group-hover:text-gray-900 dark:group-hover:text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" /></svg>
                    </a>
                @endforeach
            </nav>
        @endif
    </div>
</x-app-layout>
