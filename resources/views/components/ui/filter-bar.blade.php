@props([
    'action',               // the page's own URL: a plain GET form, so a filtered list can be bookmarked
    'prefix',               // id prefix: "orders" -> #orders-search, #orders-q, #orders-filters
    'label',                // what the bar is called for a screen reader ("Search and filter my orders")
    'placeholder',
    'q' => '',              // the search text now applied
    'filters' => 0,         // how many of the popover's fields are applied (the badge on the filter icon)
    'hidden' => [],         // name => value, kept in the form (a filter the bar has no field for)
])

{{--
    The collapsible search + filter bar of My Orders, shared (the Audit Trail uses it too).
    Collapsed it is one round search icon (its badge counts what is applied); a click opens the slim bar
    (search + a filter icon + Search + close). The slot holds the fields of the filter popover, laid out
    by the page. The bar starts open while anything is applied.

    A page that reloads its list with AJAX (resources/js/pages/audit-logs.js) finds its parts by
    attribute: [data-filter-form], [data-badge="applied|filters"] and [data-clear] (always drawn, only
    hidden when nothing is applied), and rewrites the badges / the Clear link after every request.
--}}
@php
    $applied = $filters + (($q ?? '') !== '' ? 1 : 0);
    $on = $applied > 0 || count(array_filter($hidden, fn ($value) => $value !== null && $value !== '')) > 0;
    $badge = 'absolute -right-1 -top-1 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-indigo-600 px-1 text-xs font-semibold text-white';
@endphp

<div x-data="{ bar: {{ $on ? 'true' : 'false' }}, open: false }" @keydown.escape="open = false" class="mb-4 grid">
    {{-- The icon and the bar share ONE grid cell and swap with the same pop in / pop out as the table
         toolbar's Sort / Filter dropdowns (resources/js/ui/panel.js; keep them in step): the one leaving
         fades while the other arrives, so nothing slides and the list is never pushed twice. The closed
         one starts with display:none from the server (x-show takes it off), so there is no flash.
         Reduced motion zeroes the durations (app.css). --}}
    <div class="col-start-1 row-start-1 self-start justify-self-end" x-show="! bar" x-transition:enter="transition-[opacity,transform] duration-[250ms] ease-[cubic-bezier(0.22,1,0.36,1)]" x-transition:enter-start="scale-[0.94] opacity-0" x-transition:enter-end="scale-100 opacity-100" x-transition:leave="transition-[opacity,transform] duration-150 ease-in" x-transition:leave-start="scale-100 opacity-100" x-transition:leave-end="scale-[0.94] opacity-0" :inert="bar" style="{{ $on ? 'display:none' : '' }}">
        <button type="button" @click="bar = true; $nextTick(() => $refs.q.focus())" :aria-expanded="bar.toString()" aria-controls="{{ $prefix }}-search"
                aria-label="{{ $label }}" title="{{ $label }}"
                class="relative inline-flex h-10 w-10 items-center justify-center rounded-full border border-gray-300 bg-white text-gray-700 shadow-sm transition hover:bg-gray-100 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 dark:hover:bg-gray-600">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" />
            </svg>
            <span data-badge="applied" class="{{ $badge }} {{ $applied > 0 ? '' : 'hidden' }}">{{ $applied }}</span>
        </button>
    </div>

    <form id="{{ $prefix }}-search" data-filter-form method="GET" action="{{ $action }}" role="search" aria-label="{{ $label }}"
          @click.outside="open = false" x-show="bar" x-transition:enter="transition-[opacity,transform] duration-[250ms] ease-[cubic-bezier(0.22,1,0.36,1)]" x-transition:enter-start="scale-[0.94] opacity-0" x-transition:enter-end="scale-100 opacity-100" x-transition:leave="transition-[opacity,transform] duration-150 ease-in" x-transition:leave-start="scale-100 opacity-100" x-transition:leave-end="scale-[0.94] opacity-0" :inert="! bar" style="{{ $on ? '' : 'display:none' }}"
          class="relative col-start-1 row-start-1 origin-top-right rounded-xl border border-gray-200 bg-white p-3 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                @foreach ($hidden as $name => $value)
                    @if ($value !== null && $value !== '')
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-filter-hidden>
                    @endif
                @endforeach

                <div class="flex flex-wrap items-center gap-2 sm:flex-nowrap">
                    <div class="relative min-w-0 flex-1 basis-full sm:basis-auto">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400 dark:text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" />
                        </svg>
                        <label for="{{ $prefix }}-q" class="sr-only">{{ $label }}</label>
                        <input type="search" id="{{ $prefix }}-q" name="q" x-ref="q" value="{{ $q }}" maxlength="100"
                               placeholder="{{ $placeholder }}"
                               class="block w-full truncate rounded-full border border-gray-300 bg-white py-2 pl-9 pr-3 text-base text-gray-900 placeholder-gray-400 transition focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-100 sm:text-sm dark:border-gray-600 dark:bg-gray-700 dark:text-white dark:placeholder-gray-400 dark:focus:border-indigo-400 dark:focus:ring-indigo-400/30">
                    </div>

                    {{-- Icon only: the badge says how many filters are on. --}}
                    <button type="button" @click="open = !open" :aria-expanded="open.toString()" aria-controls="{{ $prefix }}-filters"
                            aria-label="{{ __('Filters') }}" title="{{ __('Filters') }}"
                            class="relative inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-gray-300 bg-white text-gray-700 transition hover:bg-gray-100 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 dark:hover:bg-gray-600">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M6 12h12M10 18h4" />
                        </svg>
                        <span data-badge="filters" class="{{ $badge }} {{ $filters > 0 ? '' : 'hidden' }}">{{ $filters }}</span>
                    </button>

                    <button type="submit"
                            class="inline-flex h-10 flex-1 items-center justify-center rounded-full bg-indigo-600 px-5 text-sm sm:flex-none font-medium text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-300 dark:focus:ring-indigo-800">
                        {{ __('Search') }}
                    </button>

                    <button type="button" @click="bar = false; open = false" aria-label="{{ __('Close search') }}" title="{{ __('Close search') }}"
                            class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-gray-500 transition hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6 6 18" />
                        </svg>
                    </button>
                </div>

                {{-- The filters pop open under the bar (over the list, nothing is pushed down) with the same pop in /
         pop out as the table toolbar's dropdowns (resources/js/ui/panel.js): keep the two in step. --}}
                <div id="{{ $prefix }}-filters" x-show="open" x-cloak
                         x-transition:enter="transition-[opacity,transform] duration-[250ms] ease-[cubic-bezier(0.22,1,0.36,1)]" x-transition:enter-start="scale-[0.94] opacity-0" x-transition:enter-end="scale-100 opacity-100"
                         x-transition:leave="transition-[opacity,transform] duration-150 ease-in" x-transition:leave-start="scale-100 opacity-100" x-transition:leave-end="scale-[0.94] opacity-0"
                     class="absolute inset-x-0 top-full z-20 mt-2 origin-top-right rounded-xl border border-gray-200 bg-white p-4 shadow-lg sm:left-auto sm:w-96 dark:border-gray-700 dark:bg-gray-800">
                    <div class="grid grid-cols-2 gap-3">
                        {{ $slot }}
                    </div>

                    <button type="submit"
                            class="mt-4 inline-flex w-full items-center justify-center rounded-full bg-indigo-600 px-5 py-2 text-sm font-medium text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-300 dark:focus:ring-indigo-800">
                        {{ __('Apply filters') }}
                    </button>
                </div>

                <div data-clear class="mt-2 text-right {{ $on ? '' : 'hidden' }}">
                    <a href="{{ $action }}"
                       class="text-xs font-medium text-gray-500 underline-offset-2 transition hover:text-gray-900 hover:underline focus:outline-none focus:ring-4 focus:ring-gray-200 dark:text-gray-400 dark:hover:text-white">
                        {{ __('Clear filters') }}
                    </a>
                </div>
            </form>
</div>
