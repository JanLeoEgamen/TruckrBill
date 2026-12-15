{{--
    The page behind a sidebar group's title (App\Support\Navigation, OverviewController): one stat card for
    each number, a few charts, then a card for each page of the group this person may open. The numbers and
    charts are App\Support\OverviewMetrics (already limited to what this person may see).
--}}
<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ $group['label'] }}" />
    </x-slot>

    @php
        // The stat cards are named after their page, so a number is never "2" without saying what of.
        $stats = collect($metrics['summary'])->concat(collect($group['links'])->flatMap(fn (array $link) => collect($metrics['figures'][$link['route']] ?? [])->map(fn (array $figure) => $figure + ['page' => $link['label']])));
        $heading = 'mb-3 text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400';
    @endphp

    <div class="shell-width mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        <p class="mb-5 max-w-2xl text-sm text-gray-500 dark:text-gray-400">{{ $group['about'] }}</p>

        {{-- One card for each number; a zero is drawn pale so the eye finds what is not. --}}
        @php
            // A lone chart with only a few numbers would leave the right half of the page empty: put the numbers
            // in a column beside it, on the same 3-column grid as the page cards below (the chart takes two).
            $beside = count($metrics['charts']) === 1 && $stats->isNotEmpty() && $stats->count() <= 4;
        @endphp

        @if ($beside)
            <div class="mb-6 grid gap-4 xl:grid-cols-3">
                <div class="xl:col-span-2">
                    @include('overview.partials.chart', ['chart' => $metrics['charts'][0], 'fill' => true])
                </div>
                <div class="grid auto-rows-fr grid-cols-2 gap-3 xl:grid-cols-1">
                    @foreach ($stats as $figure)
                        @include('overview.partials.stat', ['figure' => $figure, 'fill' => true])
                    @endforeach
                </div>
            </div>
        @else
            @if ($stats->isNotEmpty())
                <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
                    @foreach ($stats as $figure)
                        @include('overview.partials.stat', ['figure' => $figure])
                    @endforeach
                </div>
            @endif

            @if ($metrics['charts'])
                <div class="mb-6 grid gap-4 {{ count($metrics['charts']) > 1 ? 'lg:grid-cols-2' : '' }}">
                    @foreach ($metrics['charts'] as $chart)
                        @include('overview.partials.chart', ['chart' => $chart])
                    @endforeach
                </div>
            @endif
        @endif

        <h3 class="{{ $heading }}">{{ __('Pages') }}</h3>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($group['links'] as $link)
                <a href="{{ route($link['route']) }}" data-overview-card
                   class="lift group flex items-start gap-4 rounded-2xl bg-white p-5 shadow-card hover:shadow-card-lift focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:bg-gray-800">
                    <span class="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-xl bg-accent text-accent-on">
                        <x-ui.nav-icon :name="$link['icon']" class="h-5 w-5" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-base font-semibold text-gray-900 dark:text-white">{{ $link['label'] }}</span>
                        @if ($link['about'])
                            <span class="mt-1 block text-sm text-gray-500 dark:text-gray-400">{{ $link['about'] }}</span>
                        @endif
                    </span>
                    <svg class="mt-1 h-4 w-4 flex-shrink-0 text-gray-300 transition group-hover:translate-x-0.5 group-hover:text-gray-500 dark:text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 5 7 7-7 7" /></svg>
                </a>
            @endforeach
        </div>
    </div>
</x-app-layout>
