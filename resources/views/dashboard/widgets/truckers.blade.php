{{-- One line per trucking company. Data: App\Support\Dashboard\TruckerComparison. From md it reads as a
     table; on a phone each company is its own block and every number carries its label. --}}
@php
    $columns = 'md:grid-cols-[minmax(0,1fr)_4rem_8rem_7rem_5rem]';
@endphp
<x-work.card>
    <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Trucker comparison') }}</h3>
    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Closed trips and declines in the last 8 weeks. Most trips first.') }}</p>

    {{-- A long list scrolls inside the card, but not on a phone, where a box that scrolls is awkward. --}}
    <div class="mt-3 md:max-h-96 md:overflow-y-auto">
        <div class="hidden gap-3 border-b border-gray-200 px-2 pb-2 text-xs font-medium text-gray-500 md:grid {{ $columns }} dark:border-gray-700 dark:text-gray-400" aria-hidden="true">
            <span>{{ __('Company') }}</span>
            <span class="text-right">{{ __('Trips') }}</span>
            <span class="text-right">{{ __('Cost, before VAT') }}</span>
            <span class="text-right">{{ __('Backloads') }}</span>
            <span class="text-right">{{ __('Declines') }}</span>
        </div>
        <ul class="divide-y divide-gray-100 dark:divide-gray-700">
            @foreach ($rows as $row)
                <li class="grid grid-cols-2 gap-x-3 gap-y-2 px-2 py-3 text-sm text-gray-900 md:items-center {{ $columns }} dark:text-white">
                    <span class="col-span-2 min-w-0 break-words font-semibold md:col-span-1">
                        @if ($row['url'])
                            <a href="{{ $row['url'] }}" class="rounded underline decoration-gray-300 underline-offset-4 hover:decoration-current focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:decoration-gray-600">{{ $row['name'] }}</a>
                        @else
                            {{ $row['name'] }}
                        @endif
                    </span>
                    <span class="tabular-nums md:text-right">
                        <span class="block text-xs text-gray-500 md:sr-only dark:text-gray-400">{{ __('Trips') }}</span>{{ $row['trips'] }}
                    </span>
                    <span class="tabular-nums md:text-right">
                        <span class="block text-xs text-gray-500 md:sr-only dark:text-gray-400">{{ __('Cost, before VAT') }}</span>₱{{ number_format($row['cost'], 2) }}
                    </span>
                    <span class="tabular-nums md:text-right">
                        <span class="block text-xs text-gray-500 md:sr-only dark:text-gray-400">{{ __('Backloads') }}</span>{{ $row['stops'] ? __(':count of :total', ['count' => $row['backloads'], 'total' => $row['stops']]) : '–' }}
                    </span>
                    <span class="tabular-nums md:text-right">
                        <span class="block text-xs text-gray-500 md:sr-only dark:text-gray-400">{{ __('Declines') }}</span>{{ $row['declines'] }}
                    </span>
                </li>
            @endforeach
        </ul>
    </div>
</x-work.card>
