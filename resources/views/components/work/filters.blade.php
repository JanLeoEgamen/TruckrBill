@props([
    'action',             // the list's own URL: a plain GET form, so a filtered list can be bookmarked
    'placeholder',
    'search' => null,
    'keep' => [],         // name => value the form must not lose (the chosen status chip)
    'applied' => [],      // the filters on now: [[words, URL without it], ...]
    'clear' => null,      // URL with every filter and the search off
])

{{--
    The one filter bar of the work lists (trips, bills, waiting stops): a search box, a Filters button
    that opens the slot's fields, and a pill for every filter that is on, pressed to take it off.
    Sent without a page reload, like every form of a page (ui/soft-nav.js).
--}}
@php($hasFields = ! $slot->isEmpty())

<div x-data="{ open: false }" {{ $attributes->class('space-y-2') }}>
    <form method="GET" action="{{ $action }}" role="search" class="space-y-2" x-on:keydown.escape="open = false">
        @foreach ($keep as $name => $value)
            @if ($value !== null && $value !== '')
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endif
        @endforeach

        <div class="flex flex-wrap items-center gap-2">
            <label class="relative min-w-0 flex-1 basis-36 sm:max-w-sm sm:basis-48">
                <span class="sr-only">{{ $placeholder }}</span>
                <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                <input type="search" name="search" value="{{ $search }}" maxlength="60" placeholder="{{ $placeholder }}" class="work-input min-h-11 !pl-10">
            </label>

            @if ($hasFields)
                <x-work.button type="button" variant="secondary" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-expanded="false">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18M6 12h12M10 18h4" /></svg>
                    {{ __('Filters') }}
                    @if ($applied)
                        <span class="min-w-5 rounded-full bg-indigo-600 px-1.5 py-0.5 text-center text-xs font-bold tabular-nums text-white">{{ count($applied) }}</span>
                    @endif
                </x-work.button>
            @endif

            {{-- A phone shows an arrow, so the bar stays on one line. --}}
            <x-work.button variant="secondary" class="max-sm:!w-11 max-sm:!px-0" aria-label="{{ __('Search') }}">
                <svg class="h-4 w-4 sm:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" /></svg>
                <span class="hidden sm:inline">{{ __('Search') }}</span>
            </x-work.button>
        </div>

        @if ($hasFields)
            <div x-show="open" x-cloak x-transition.origin.top.duration.200ms class="rounded-2xl bg-white p-4 shadow-card dark:bg-gray-800">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {{ $slot }}
                </div>
                <div class="mt-4 flex justify-end">
                    <x-work.button class="w-full sm:w-auto">{{ __('Apply filters') }}</x-work.button>
                </div>
            </div>
        @endif
    </form>

    @if ($applied || ($search !== null && $search !== ''))
        <div class="flex flex-wrap items-center gap-2">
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
