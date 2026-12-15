{{-- Unfinished bills by stage. Data: App\Support\Dashboard\BillPipeline. The bar compares the money held
     in each stage; every figure is also written out, so nothing depends on reading the bar. --}}
<x-work.card>
    <h3 class="mb-1 text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Where the bills are') }}</h3>
    <ul class="divide-y divide-gray-100 dark:divide-gray-700">
        @foreach ($lines as $line)
            <li>
                <a href="{{ $line['url'] }}" class="block rounded-xl px-2 py-3 transition hover:bg-gray-50 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:hover:bg-gray-700">
                    <span class="flex flex-wrap items-baseline justify-between gap-x-3">
                        <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ __($line['label']) }}</span>
                        <span class="text-sm font-semibold tabular-nums text-gray-900 dark:text-white">₱{{ number_format($line['amount'], 2) }}</span>
                    </span>
                    <span class="mt-1.5 block h-2 overflow-hidden rounded-r bg-gray-100 dark:bg-gray-700" aria-hidden="true">
                        <span class="grow-x block h-full rounded-r bg-indigo-500" style="width: {{ $line['share'] }}%"></span>
                    </span>
                    <span class="mt-1 block text-xs text-gray-500 dark:text-gray-400">
                        {{ trans_choice(':count bill|:count bills', $line['count']) }} ·
                        @if ($line['days'] === 0)
                            {{ __('arrived today') }}
                        @else
                            {{ trans_choice('oldest has waited :count day|oldest has waited :count days', $line['days']) }}
                        @endif
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</x-work.card>
