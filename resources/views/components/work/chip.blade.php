@props(['href', 'active' => false, 'count' => null, 'hideEmpty' => false])

{{-- One tab of a list, inside a `data-chip-row`. Only the chosen one has a shape, so a row of many
     stays quiet. A count of 0 is faded: nothing to see there. With `hide-empty` (a list with many
     statuses) it is left out instead, unless it is the chosen one. --}}
@if (! $hideEmpty || $active || $count !== 0)
    <a href="{{ $href }}" @if ($active) aria-current="true" @endif
       {{ $attributes->class([
           'inline-flex min-h-11 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border px-3 text-sm transition focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 lg:min-h-9 dark:focus-visible:ring-gray-600',
           'border-indigo-300 bg-indigo-50 font-semibold text-indigo-800 dark:border-indigo-400/40 dark:bg-indigo-400/10 dark:text-indigo-200' => $active,
           'border-transparent font-medium hover:bg-indigo-50/70 dark:hover:bg-indigo-400/10' => ! $active,
           'text-gray-700 dark:text-gray-200' => ! $active && $count !== 0,
           'text-gray-400 dark:text-gray-500' => ! $active && $count === 0,
       ]) }}>
        {{ $slot }}
        @if ($count !== null)
            <span @class([
                'text-xs tabular-nums',
                'font-bold' => $active,
                'text-gray-500 dark:text-gray-400' => ! $active && $count !== 0,
            ])>{{ $count }}</span>
        @endif
    </a>
@endif
