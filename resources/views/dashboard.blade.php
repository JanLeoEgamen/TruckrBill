@php
    $user = auth()->user();
    $first = $user->first_name ?: $user->name;

    // The places this user may open, with a line on what each is for. Each is behind the same
    // permission its controller checks, so no tile 403s. A new module adds its page here.
    $tiles = collect([
        ['permission' => 'view users', 'route' => 'users.index', 'title' => __('Users'), 'text' => __('Accounts and the roles they hold.')],
        ['permission' => 'view roles', 'route' => 'roles.index', 'title' => __('Roles'), 'text' => __('Who may do what.')],
        ['permission' => 'view settings', 'route' => 'settings.index', 'title' => __('System Configuration'), 'text' => __('Name, logo, colour theme, notifications and the public pages.')],
        ['permission' => 'view audit-logs', 'route' => 'audit-logs.index', 'title' => __('Audit Trail'), 'text' => __('Who did what, and when.')],
    ])->filter(fn (array $tile) => $user->canAny((array) $tile['permission']))->values();
@endphp

<x-app-layout>
    <x-slot name="header">
        <div>
            <div class="flex items-center gap-2">
                <h2 class="text-2xl font-bold tracking-tight text-gray-900 dark:text-white">{{ __('Hello, :name', ['name' => $first]) }}</h2>
                <x-module-guide />
            </div>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ now()->translatedFormat('l, F j') }}</p>
        </div>
    </x-slot>

    {{-- From xl the "Jump to" links are a narrow column on the right; below that they follow the widgets. --}}
    <div class="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-6 sm:px-6 lg:px-8 xl:flex-row xl:items-start">
        <div class="min-w-0 space-y-6 xl:flex-1">
            {{-- Widgets (config/dashboard.php). $widgets holds only what this person may see AND that has
                 something to show, each with its data: App\Support\Dashboard is the gate, so this loop
                 needs no @can. Empty until a module registers one. --}}
            @forelse ($widgets as $widget)
                <section>
                    @include($widget['view'], $widget['data'])
                </section>
            @empty
                <section class="animate-fade-up rounded-2xl bg-hero p-6 text-white shadow-card dark:bg-gray-800 dark:ring-1 dark:ring-white/10">
                    <p class="text-xs font-semibold uppercase tracking-wider text-white/60">{{ \App\Models\Setting::appName() }}</p>
                    <p class="mt-3 text-2xl font-bold">{{ __('Welcome') }}</p>

                    @if ($tiles->isEmpty())
                        <p class="mt-2 text-sm text-white/70">{{ __('Your account has no pages yet. Ask an administrator to give you a role.') }}</p>
                    @else
                        <p class="mt-2 text-sm text-white/70">{{ __('Pick a page from the menu to get started.') }}</p>
                    @endif
                </section>
            @endforelse
        </div>

        {{-- Everywhere this user may go --}}
        @if ($tiles->isNotEmpty())
            <aside class="animate-fade-up rounded-2xl bg-white p-3 shadow-card dark:bg-gray-800 dark:ring-1 dark:ring-white/5 xl:sticky xl:top-20 xl:max-h-[calc(100vh-6rem)] xl:w-52 xl:flex-shrink-0 xl:overflow-y-auto">
                <h3 class="px-2 py-1 text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Jump to') }}</h3>

                <nav data-soft-nav aria-label="{{ __('Jump to') }}" class="mt-1 grid grid-cols-2 gap-x-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-1">
                    @foreach ($tiles as $tile)
                        <a href="{{ route($tile['route']) }}" title="{{ $tile['text'] }}"
                           class="group flex items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-sm font-medium text-gray-700 transition hover:bg-gray-100 hover:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-700 dark:hover:text-white">
                            <span class="min-w-0 truncate">{{ $tile['title'] }}</span>
                            <svg class="h-3.5 w-3.5 flex-shrink-0 text-gray-400 transition group-hover:text-gray-900 dark:group-hover:text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M8 7h9v9" /></svg>
                        </a>
                    @endforeach
                </nav>
            </aside>
        @endif
    </div>
</x-app-layout>
