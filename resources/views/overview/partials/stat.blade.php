{{-- One stat card of a group overview. $fill = the card grows to the height of its row and centres its text (the stat column beside a lone chart). --}}
<a href="{{ $figure['url'] }}" data-metric
   class="lift block rounded-2xl bg-white px-4 py-3.5 shadow-card hover:shadow-card-lift focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:bg-gray-800 {{ ! empty($fill) ? 'flex flex-col justify-center' : '' }}">
    <span class="block truncate text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ $figure['page'] }}</span>
    <span class="mt-1 block text-2xl font-semibold tabular-nums leading-tight {{ $figure['value'] ? 'text-gray-900 dark:text-white' : 'text-gray-300 dark:text-gray-600' }}">{{ number_format($figure['value']) }}</span>
    <span class="block truncate text-xs text-gray-500 dark:text-gray-400">{{ $figure['label'] }}</span>
</a>
