@php
    $user = auth()->user();
    $first = $user->first_name ?: $user->name;

    // The places this user may open. Each is behind the same permission its controller checks, so no
    // link 403s. A new module adds its page here.
    $tiles = collect([
        ['permission' => ['view trips', 'confirm trips'], 'route' => 'trips.index', 'title' => __('Trips')],
        ['permission' => 'upload trips', 'route' => 'schedule.create', 'title' => __('Upload Schedule')],
        ['permission' => ['view bills', 'confirm bills'], 'route' => 'bills.index', 'title' => __('Bills')],
        ['permission' => 'send announcements', 'route' => 'announcements.index', 'title' => __('Announcements')],
        ['permission' => 'view masterlists', 'route' => 'truckers.index', 'title' => __('Master Data')],
        ['permission' => 'view roles', 'route' => 'roles.index', 'title' => __('Roles')],
        ['permission' => 'view users', 'route' => 'users.index', 'title' => __('Users')],
        ['permission' => 'view settings', 'route' => 'settings.index', 'title' => __('System Configuration')],
        ['permission' => 'view settings', 'route' => 'tax-codes.index', 'title' => __('Tax Codes')],
        ['permission' => 'view audit-logs', 'route' => 'audit-logs.index', 'title' => __('Audit Trail')],
    ])->filter(fn (array $tile) => $user->canAny((array) $tile['permission']))->values();

    // The first two cards share the top row, the rest stack under them.
    $top = array_intersect_key($widgets, array_flip(['today', 'work-queue']));
    $below = array_diff_key($widgets, $top);
@endphp

<x-app-layout>
    <div class="shell-width mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:pt-1">
        <div class="animate-fade-up">
            <div class="flex items-center gap-2">
                <h2 class="text-2xl font-bold tracking-tight text-gray-900 sm:text-3xl dark:text-white">{{ __('Hello, :name', ['name' => $first]) }}</h2>
                <x-module-guide />
            </div>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ now()->translatedFormat('l, F j') }}</p>
        </div>

        @if ($tiles->isEmpty() && ! $widgets)
            <x-work.card class="mt-5">
                <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('Your account has no pages yet. Ask an administrator to give you a role.') }}</p>
            </x-work.card>
        @else
            <div class="mt-5 grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_16rem]">
                {{-- Widgets (config/dashboard.php). $widgets holds only what this person may see AND that
                     has something to show, each with its data: App\Support\Dashboard is the gate, so
                     this needs no @can. --}}
                @if ($widgets)
                    <div class="min-w-0 space-y-5">
                        @if ($top)
                            <div class="grid gap-5 lg:grid-cols-3">
                                @foreach ($top as $key => $widget)
                                    <section class="min-w-0 {{ count($top) === 1 ? 'lg:col-span-3' : ($key === 'today' ? 'lg:col-span-2' : '') }}">
                                        @include($widget['view'], $widget['data'])
                                    </section>
                                @endforeach
                            </div>
                        @endif

                        @foreach ($below as $widget)
                            <section>
                                @include($widget['view'], $widget['data'])
                            </section>
                        @endforeach
                    </div>
                @endif

                {{-- Everywhere this user may go. A phone has the same in its bottom bar, so there it is only
                     drawn when the page would otherwise be empty. --}}
                @if ($tiles->isNotEmpty())
                    <nav data-soft-nav aria-label="{{ __('Jump to') }}" class="rounded-2xl bg-white p-3 shadow-card dark:bg-gray-800 {{ $widgets ? 'hidden sm:block' : '' }}">
                        <h3 class="px-2 pb-1 pt-1 text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Jump to') }}</h3>
                        <ul>
                            @foreach ($tiles as $tile)
                                <li>
                                    <a href="{{ route($tile['route']) }}"
                                       class="group flex min-h-11 items-center justify-between gap-3 rounded-xl px-2 text-sm font-medium text-gray-700 transition hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:text-gray-200 dark:hover:bg-gray-700 dark:hover:text-white">
                                        <span class="min-w-0 truncate">{{ $tile['title'] }}</span>
                                        <svg class="h-4 w-4 shrink-0 text-gray-400 transition duration-200 group-hover:-translate-y-0.5 group-hover:translate-x-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M8 7h9v9" /></svg>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </nav>
                @endif
            </div>
        @endif
    </div>
</x-app-layout>
