@props([
    // The view tabs on the left: any of 'table', 'card'. One (or none) hides them.
    'views' => ['table', 'card'],
    // The Sort dropdown: [[label, column index, 'asc'|'desc'], ...]. Empty hides it.
    'sorts' => [],
    // A heading before the tabs (for a table that sits inside a page, not a page of its own).
    'title' => null,
    // The name of the exported file and the heading of the PDF. Defaults to the page title.
    'exportTitle' => null,
    // What the search box looks through, as the placeholder: "Search name, email or role…".
    // Null keeps the plain "Search…". Name the fields the table really searches.
    'placeholder' => null,
])

{{--
    The toolbar above every table: the view tabs on the left, and one rounded bar on
    the right with search, a Sort dropdown and a Filter dropdown (the same bar the
    menu has). The slot is the Filter dropdown's fields; leave it empty for a table
    with nothing to filter and the Filter button is not drawn.

        <x-ui.table-toolbar :views="['table', 'card']" :sorts="[[__('Name'), 1, 'asc']]">
            <x-ui.filter-field :label="__('Status')"> <select id="x-status">...</select> </x-ui.filter-field>
        </x-ui.table-toolbar>

    The bar drives the page's DataTable through resources/js/ui/table-toolbar.js
    (initTableToolbar(table)): the table's own search box is switched off, the field
    here searches instead. The controls in the slot keep their own ids and listeners:
    the page script reads them as before, this only moves them into the dropdown.
--}}
@php
    $icons = [
        'table' => ['label' => __('Table'), 'path' => 'M4 5h16a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1ZM3 9.75h18M9.5 5v14'],
        'card' => ['label' => __('Card'), 'path' => 'M4 4h6.5v6.5H4V4Zm9.5 0H20v6.5h-6.5V4ZM4 13.5h6.5V20H4v-6.5Zm9.5 0H20V20h-6.5v-6.5Z'],
    ];

    $hasFilters = ! $slot->isEmpty();
    $hasSorts = count($sorts) > 0;

    // Slim on every screen (36px buttons in a 44px bar): the bar is a tool, not the page's headline.
    $barButton = 'inline-flex h-9 items-center justify-center gap-1.5 rounded-full px-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-gray-200 aria-expanded:bg-gray-100 sm:gap-1.5 sm:px-3.5 dark:text-gray-200 dark:hover:bg-gray-700 dark:focus:ring-gray-700 dark:aria-expanded:bg-gray-700';
    // A dropdown. On a phone it spans the WHOLE bar (the bar is its positioning parent), so it
    // can never run off the screen; from `sm` it hangs under its own button instead.
    $panel = 'absolute inset-x-0 top-full z-30 mt-2 hidden animate-pop rounded-2xl border border-gray-200 bg-white p-3 shadow-card-lift sm:inset-x-auto sm:right-0 sm:w-80 dark:border-gray-700 dark:bg-gray-800';
    // The cell around a bar button: a hairline before it, and (from `sm`) the anchor of its panel.
    $cell = 'border-l border-gray-200 pl-0.5 sm:relative sm:pl-1 dark:border-gray-700';
    $tab = 'inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-medium text-gray-500 transition hover:text-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-300 dark:text-gray-400 dark:hover:text-gray-200 dark:focus:ring-indigo-800 aria-pressed:bg-white aria-pressed:text-indigo-600 aria-pressed:shadow-sm dark:aria-pressed:bg-gray-900 dark:aria-pressed:text-indigo-400';
@endphp

<div data-table-toolbar data-export-title="{{ $exportTitle }}"
     data-confirm-title="{{ __('Export this list?') }}"
     data-confirm-text="{{ __('This downloads :count record(s) as :format.') }}"
     data-confirm-yes="{{ __('Export') }}"
     data-confirm-no="{{ __('Cancel') }}"
     class="relative z-20 flex flex-col gap-2 border-b border-gray-100 px-4 py-2.5 lg:flex-row lg:items-center lg:justify-between dark:border-gray-700">
    {{-- Left: the view tabs --}}
    <div class="flex flex-wrap items-center gap-3">
        @if ($title)
            <h3 class="text-sm font-semibold text-gray-900 dark:text-white">{{ $title }}</h3>
        @endif

        @if (count($views) > 1)
            {{-- Not on a phone: rows are always cards there. --}}
            <div class="hidden rounded-full border border-gray-200 bg-gray-50 p-1 sm:inline-flex dark:border-gray-600 dark:bg-gray-700" role="group" aria-label="{{ __('View mode') }}">
                @foreach ($views as $view)
                    <button type="button" data-view-mode="{{ $view }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" class="{{ $tab }}">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icons[$view]['path'] }}" /></svg>
                        {{ $icons[$view]['label'] }}
                    </button>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Right: one bar - search | Sort | Filter --}}
    <div class="toolbar-pill relative flex min-w-0 items-center rounded-full border border-gray-200 bg-white p-1 shadow-sm dark:border-gray-700 dark:bg-gray-800">
        {{-- min-w keeps the field usable on a phone: the bar buttons are icon only there. --}}
        {{-- From `lg` the field rests at 11rem and widens to 18rem while it has focus (the bar grows
             to the left, the buttons stay put); below `lg` it already fills the bar. --}}
        <label class="relative flex min-w-[7rem] flex-1 items-center lg:w-44 lg:flex-none lg:transition-[width] lg:duration-200 lg:ease-out lg:focus-within:w-72 motion-reduce:transition-none">
            <span class="sr-only">{{ $placeholder ?? __('Search') }}</span>
            <svg class="pointer-events-none absolute left-3.5 h-4 w-4 text-gray-400 dark:text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
            </svg>
            {{-- The box is narrow at rest, so a long hint is cut with an ellipsis (text-ellipsis) and
                 shown whole in the tooltip and once the box widens on focus. --}}
            <input type="search" data-table-search autocomplete="off" placeholder="{{ $placeholder ?? __('Search') . '…' }}" title="{{ $placeholder ?? __('Search') }}"
                   class="h-9 w-full min-w-0 text-ellipsis rounded-full border-0 bg-transparent pl-10 pr-2 text-base text-gray-900 placeholder:text-gray-400 focus:outline-none focus:ring-0 sm:pr-4 sm:text-sm dark:text-white dark:placeholder:text-gray-400">
        </label>

        @if ($hasSorts || $hasFilters)
            <div class="flex flex-shrink-0 items-center">
                @if ($hasSorts)
                    <div class="{{ $cell }}">
                        <button type="button" data-table-sort-toggle aria-haspopup="true" aria-expanded="false" aria-controls="table-sort-panel" aria-label="{{ __('Sort') }}" title="{{ __('Sort') }}" class="{{ $barButton }}">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7.5 7.5 3m0 0L12 7.5M7.5 3v13.5m13.5 0L16.5 21m0 0L12 16.5m4.5 4.5V7.5" /></svg>
                            <span data-table-sort-label class="hidden max-w-[6.5rem] truncate sm:inline sm:max-w-none">{{ __('Sort') }}</span>
                        </button>

                        <div id="table-sort-panel" data-popover role="menu" aria-label="{{ __('Sort by') }}" class="{{ $panel }}">
                            <p class="px-2 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Sort by') }}</p>

                            @foreach ($sorts as [$sortName, $sortColumn, $sortDirection])
                                <button type="button" role="menuitemradio" data-table-sort data-col="{{ $sortColumn }}" data-dir="{{ $sortDirection }}" aria-checked="false"
                                        class="group flex w-full items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-left text-sm text-gray-700 transition hover:bg-gray-50 aria-checked:bg-gray-100 aria-checked:font-semibold aria-checked:text-gray-900 dark:text-gray-200 dark:hover:bg-gray-700 dark:aria-checked:bg-gray-700 dark:aria-checked:text-white">
                                    {{ $sortName }}
                                    <svg class="hidden h-4 w-4 group-aria-checked:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 13 4 4L19 7" /></svg>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($hasFilters)
                    <div class="{{ $cell }}">
                        <button type="button" data-table-filter-toggle aria-haspopup="true" aria-expanded="false" aria-controls="table-filter-panel" aria-label="{{ __('Filter') }}" title="{{ __('Filter') }}" class="{{ $barButton }}">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M6 12h12M10 18h4" /></svg>
                            <span class="hidden sm:inline">{{ __('Filter') }}</span>
                            <span data-table-filter-count class="hidden min-w-[1.25rem] rounded-full bg-indigo-600 px-1.5 py-0.5 text-center text-xs font-semibold tabular-nums text-white">0</span>
                        </button>

                        <div id="table-filter-panel" data-popover aria-label="{{ __('Filter') }}" class="{{ $panel }}">
                            <div class="space-y-3">
                                {{ $slot }}
                            </div>

                            <div class="mt-3 flex items-center justify-between gap-2 border-t border-gray-100 pt-3 dark:border-gray-700">
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Narrows the list instantly.') }}</p>
                                <button type="button" data-table-clear
                                        class="rounded-full border border-gray-200 px-3.5 py-1.5 text-sm font-medium text-indigo-600 transition hover:bg-indigo-50 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:text-indigo-400 dark:hover:bg-indigo-900/30">
                                    {{ __('Clear filters') }}
                                </button>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        @endif

        {{-- Export: what the table shows now (search, filters, sort; all pages) as Excel or PDF.
             The files are built in the browser by resources/js/ui/table-export.js. --}}
        <div class="flex flex-shrink-0 items-center">
            <div class="{{ $cell }}">
                <button type="button" data-table-export-toggle aria-haspopup="true" aria-expanded="false" aria-controls="table-export-panel" aria-label="{{ __('Export') }}" title="{{ __('Export') }}" class="{{ $barButton }}">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2M12 4v11m0 0 4-4m-4 4-4-4" /></svg>
                    <span class="hidden sm:inline">{{ __('Export') }}</span>
                </button>

                <div id="table-export-panel" data-popover role="menu" aria-label="{{ __('Export') }}" class="{{ $panel }} sm:!w-56">
                    <p class="px-2 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Export the list as') }}</p>

                    @foreach ([['xlsx', __('Excel (.xlsx)'), 'M9 17v-6m3 6V8m3 9v-4M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z'], ['pdf', __('PDF'), 'M7 3h7l5 5v11a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm7 0v5h5M9 13h6m-6 4h4']] as [$format, $formatLabel, $formatIcon])
                        <button type="button" role="menuitem" data-table-export="{{ $format }}" data-loading-label="{{ __('Preparing...') }}"
                                class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-sm text-gray-700 transition hover:bg-gray-50 disabled:opacity-60 dark:text-gray-200 dark:hover:bg-gray-700/50">
                            <svg class="h-4 w-4 flex-shrink-0 text-gray-500 dark:text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $formatIcon }}" /></svg>
                            <span data-export-label>{{ $formatLabel }}</span>
                        </button>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
