{{-- Eight weeks of closed trips and their cost: two charts, because the two have different scales.
     Data: App\Support\Dashboard\WeeklyTrend. --}}
<x-work.card>
    <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Weekly trend') }}</h3>
    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
        {{ __('Closed trips by week, starting Monday. The last bar is this week, so far.') }}
        @if ($noRate)
            {{ trans_choice(':count trip has no rate, so it adds nothing to the cost.|:count trips have no rate, so they add nothing to the cost.', $noRate) }}
        @endif
    </p>

    <div class="mt-4 grid gap-6 md:grid-cols-2">
        @foreach ($charts as $chart)
            <figure class="min-w-0">
                <figcaption class="text-sm font-semibold text-gray-900 dark:text-white">{{ $chart['title'] }}</figcaption>
                <ul class="mt-6 flex h-32 gap-0.5 border-b border-gray-200 dark:border-gray-700">
                    @foreach ($chart['bars'] as $bar)
                        <li tabindex="0" aria-label="{{ $bar['label'] }}: {{ $bar['text'] }}"
                            class="group relative flex h-full min-w-0 flex-1 flex-col items-center justify-end rounded-t focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300">
                            @if ($bar['peak'])
                                <span class="mb-1 whitespace-nowrap text-xs font-semibold text-gray-900 dark:text-white" aria-hidden="true">{{ $bar['peak'] }}</span>
                            @endif
                            <span class="grow-y block w-full max-w-6 shrink-0 rounded-t bg-indigo-500 transition-opacity group-hover:opacity-75" style="height: {{ $bar['height'] }}%" aria-hidden="true"></span>
                            {{-- The first bars open their note to the right and the last to the left, so it stays on the card. --}}
                            <span class="pointer-events-none absolute bottom-full z-10 mb-1 hidden whitespace-nowrap rounded-lg bg-gray-900 px-2 py-1 text-xs text-white group-hover:block group-focus:block dark:bg-white dark:text-gray-900 {{ $loop->index < 2 ? 'left-0' : ($loop->remaining < 2 ? 'right-0' : 'left-1/2 -translate-x-1/2') }}" aria-hidden="true">{{ $bar['label'] }}: {{ $bar['text'] }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-1 flex gap-0.5" aria-hidden="true">
                    @foreach ($chart['bars'] as $bar)
                        <span class="min-w-0 flex-1 whitespace-nowrap text-center text-[10px] text-gray-500 dark:text-gray-400">{{ $bar['label'] }}</span>
                    @endforeach
                </div>
            </figure>
        @endforeach
    </div>

    <details class="mt-4">
        <summary class="cursor-pointer text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Show as a table') }}</summary>
        <table class="mt-2 w-full text-sm text-gray-700 dark:text-gray-200">
            <thead>
                <tr class="text-left text-xs text-gray-500 dark:text-gray-400">
                    <th class="py-1 font-medium">{{ __('Week starting') }}</th>
                    <th class="py-1 text-right font-medium">{{ __('Trips') }}</th>
                    <th class="py-1 text-right font-medium">{{ __('Cost') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 tabular-nums dark:divide-gray-700">
                @foreach ($weeks as $week)
                    <tr>
                        <td class="py-1.5">{{ $week['label'] }}</td>
                        <td class="py-1.5 text-right">{{ $week['trips'] }}</td>
                        <td class="py-1.5 text-right">₱{{ number_format($week['cost'], 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </details>
</x-work.card>
