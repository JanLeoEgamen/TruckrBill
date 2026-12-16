{{--
    One chart of a group overview (App\Support\OverviewMetrics::chart()). One series, so one hue (the theme's);
    every value is written out, so nothing depends on reading a bar.
      rows     horizontal bars, one per line, each a link when it has a url
      columns  vertical bars along a baseline (the days of a week), values above, names below
--}}
<x-work.card data-chart="{{ $chart['type'] }}" class="h-full">
    <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ $chart['title'] }}</h3>
    @if ($chart['note'])
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $chart['note'] }}</p>
    @endif

    @if ($chart['type'] === 'rows')
        <ul class="mt-3 space-y-0.5">
            @foreach ($chart['bars'] as $bar)
                @php $tag = isset($bar['url']) ? 'a' : 'div'; @endphp
                <li>
                    <{{ $tag }} @if (isset($bar['url'])) href="{{ $bar['url'] }}" @endif title="{{ $bar['label'] }}: {{ number_format($bar['value']) }}"
                        class="block rounded-lg px-2 py-1.5 {{ isset($bar['url']) ? 'transition hover:bg-gray-50 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:hover:bg-gray-700' : '' }}">
                        <span class="flex items-baseline justify-between gap-3 text-sm">
                            <span class="min-w-0 truncate text-gray-700 dark:text-gray-200">{{ $bar['label'] }}</span>
                            <span class="font-semibold tabular-nums {{ $bar['value'] ? 'text-gray-900 dark:text-white' : 'text-gray-400 dark:text-gray-500' }}">{{ number_format($bar['value']) }}</span>
                        </span>
                        <span class="mt-1 block h-2 overflow-hidden rounded-r bg-gray-100 dark:bg-gray-700" aria-hidden="true">
                            <span class="grow-x block h-full rounded-r bg-indigo-500" style="width: {{ $bar['share'] }}%"></span>
                        </span>
                    </{{ $tag }}>
                </li>
            @endforeach
        </ul>
    @else
        <ul class="mt-4 flex h-36 gap-2 border-b border-gray-200 dark:border-gray-700">
            @foreach ($chart['bars'] as $bar)
                <li tabindex="0" title="{{ $bar['full'] ?? $bar['label'] }}: {{ number_format($bar['value']) }}" aria-label="{{ $bar['full'] ?? $bar['label'] }}: {{ number_format($bar['value']) }}"
                    class="flex h-full min-w-0 flex-1 flex-col items-center justify-end rounded-t focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300">
                    <span class="mb-1 text-xs font-semibold tabular-nums {{ $bar['value'] ? 'text-gray-900 dark:text-white' : 'text-gray-400 dark:text-gray-500' }}" aria-hidden="true">{{ number_format($bar['value']) }}</span>
                    {{-- The height is a share of the box under the value; 100% would push the number out of the card. --}}
                    <span class="grow-y block w-full max-w-8 shrink-0 rounded-t bg-indigo-500" style="height: {{ round($bar['share'] * 0.8, 1) }}%" aria-hidden="true"></span>
                </li>
            @endforeach
        </ul>
        <div class="mt-1 flex gap-2" aria-hidden="true">
            @foreach ($chart['bars'] as $bar)
                <span class="min-w-0 flex-1 text-center text-[11px] text-gray-500 dark:text-gray-400">{{ $bar['label'] }}</span>
            @endforeach
        </div>
    @endif
</x-work.card>
