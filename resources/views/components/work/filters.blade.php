@props([
    'action',             // the list's own URL: a plain GET form, so a filtered list can be bookmarked
    'placeholder',
    'search' => null,
    'keep' => [],         // name => value the form must not lose (the chosen status tab)
    'applied' => [],      // the filters on now: [[words, URL without it], ...]
    'clear' => null,      // URL with every filter and the search off
    'tabs' => null,       // slot: the list's `<nav data-chip-row>`, at the left of the row
    'actions' => null,    // slot: more buttons after Filters (`type="button"`: they sit inside the form)
])

{{--
    The one toolbar of the work lists (trips, bills, incidents, waiting stops): one slim card with the
    status tabs, a search box and a Filters button (opening the slot's fields) on one row from `lg`,
    stacked below it, and a pill for every filter that is on, pressed to take it off. Sent without a
    page reload, like every form of a page (ui/soft-nav.js). `data-in-place`: the list is updated where
    it is (no fade, the scroll stays) and, with a mouse, the box searches while you type.
--}}
@php($hasFields = ! $slot->isEmpty())

<div x-data="{ open: false }" data-in-place {{ $attributes->class('rounded-2xl bg-white shadow-card dark:bg-gray-800') }}>
    <form method="GET" action="{{ $action }}" role="search" x-on:keydown.escape="open = false">
        @foreach ($keep as $name => $value)
            @if ($value !== null && $value !== '')
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endif
        @endforeach

        <div class="flex flex-col gap-2 p-2 lg:flex-row lg:items-center">
            @if ($tabs)
                <div class="min-w-0 flex-1">{{ $tabs }}</div>
            @endif

            <div class="flex shrink-0 items-center gap-2 lg:ml-auto">
                {{-- Widens while it has focus, like the search of a table (ui/table-toolbar). --}}
                <label class="relative min-w-0 flex-1 lg:w-52 lg:flex-none lg:transition-[width] lg:duration-200 lg:ease-out lg:focus-within:w-72 motion-reduce:transition-none">
                    <span class="sr-only">{{ $placeholder }}</span>
                    <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                    <input type="search" name="search" autocomplete="off" value="{{ $search }}" maxlength="60" placeholder="{{ $placeholder }}" title="{{ $placeholder }}" class="work-input text-ellipsis min-h-11 !rounded-full !pl-10 max-lg:!pr-2 lg:min-h-9 lg:!py-1.5">
                </label>

                {{-- Enter (a phone's Search key) sends the box; the button only shows to someone tabbing
                     to it. It stays first, so it is the form's default button. --}}
                <button type="submit" class="sr-only focus:not-sr-only focus:rounded-full focus:px-3 focus:py-1.5 focus:text-sm focus:font-semibold focus:ring-4 focus:ring-indigo-200">{{ __('Search') }}</button>

                @if ($hasFields)
                    <x-work.button type="button" variant="secondary" class="shrink-0 max-lg:!px-3.5 lg:!min-h-9 lg:!px-4" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-expanded="false">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M6 12h12M10 18h4" /></svg>
                        {{-- A small phone: the icon alone, so the search box keeps room for its words. --}}
                        <span class="max-[399px]:sr-only">{{ __('Filters') }}</span>
                        @if ($applied)
                            <span class="min-w-5 rounded-full bg-indigo-600 px-1.5 py-0.5 text-center text-xs font-bold tabular-nums text-white">{{ count($applied) }}</span>
                        @endif
                    </x-work.button>
                @endif
                {{ $actions }}
            </div>
        </div>

        @if ($hasFields)
            {{-- Unfolds, so the list below slides down instead of jumping: the row of this grid goes
                 from no height to the fields' own. `invisible` keeps folded fields out of the tab order. --}}
            <div class="invisible grid grid-rows-[0fr] opacity-0 transition-[grid-template-rows,opacity,visibility] duration-300 ease-out"
                 x-bind:class="{ 'invisible grid-rows-[0fr] opacity-0': ! open, 'grid-rows-[1fr]': open }">
                <div class="min-h-0 overflow-hidden">
                    <div class="border-t border-gray-100 p-4 dark:border-gray-700">
                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[repeat(auto-fit,minmax(10rem,1fr))]">
                            {{ $slot }}
                        </div>
                        <div class="mt-4 flex justify-end">
                            <x-work.button class="w-full sm:w-auto">{{ __('Apply filters') }}</x-work.button>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </form>

    @if ($applied || ($search !== null && $search !== ''))
        <div class="flex flex-wrap items-center gap-2 px-2 pb-2">
            @foreach ($applied as [$words, $without])
                <a href="{{ $without }}" class="inline-flex min-h-9 items-center gap-2 rounded-full border border-indigo-300 bg-indigo-50 py-1 pl-3.5 pr-2.5 text-xs font-semibold text-indigo-800 transition hover:bg-indigo-100 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:border-indigo-400/40 dark:bg-indigo-400/10 dark:text-indigo-200">
                    <span class="sr-only">{{ __('Remove filter') }}:</span>
                    {{ $words }}
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" /></svg>
                </a>
            @endforeach
            @if ($clear)
                <a href="{{ $clear }}" class="inline-flex min-h-9 items-center px-2 text-sm font-medium text-indigo-700 underline dark:text-indigo-300">{{ __('Clear all') }}</a>
            @endif
        </div>
    @endif
</div>
