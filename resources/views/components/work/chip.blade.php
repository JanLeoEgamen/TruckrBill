@props(['href', 'active' => false, 'count' => null])

{{-- One filter of a list, inside a `data-chip-row`. A count of 0 is dimmed: nothing to see there. --}}
<a href="{{ $href }}" @if ($active) aria-current="true" @endif
   {{ $attributes->class([
       'inline-flex min-h-11 shrink-0 items-center gap-2 whitespace-nowrap rounded-full border px-4 text-sm font-medium transition focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:focus-visible:ring-gray-600',
       'border-accent bg-accent text-accent-on' => $active,
       'border-gray-200 bg-white text-gray-600 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700' => ! $active,
       'opacity-60' => ! $active && $count === 0,
   ]) }}>
    {{ $slot }}
    @if ($count !== null)
        <span class="min-w-6 rounded-full px-1.5 py-0.5 text-center text-xs font-bold tabular-nums {{ $active ? 'bg-white/25' : 'bg-white text-gray-900 dark:bg-gray-700 dark:text-white' }}">{{ $count }}</span>
    @endif
</a>
