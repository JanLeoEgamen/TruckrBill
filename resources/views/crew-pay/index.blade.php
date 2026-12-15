<x-app-layout>
    @php
        $money = fn ($amount) => '₱' . number_format((float) $amount, 2);
        $missing = $trips->filter(fn ($trip) => $trip->amounts === null);
        $th = 'px-3 py-2 text-left text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400';
    @endphp

    <x-slot name="header">
        <x-page-header title="{{ __('Crew Pay') }}">
            <x-work.button variant="secondary" :href="route('crew-pay.download', ['from' => $from, 'to' => $to])" data-soft-nav="off">{{ __('Download Excel') }}</x-work.button>
        </x-page-header>
    </x-slot>

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.card>
            <nav data-chip-row aria-label="{{ __('Pay period') }}" class="-m-1 mb-3 flex gap-1 overflow-x-auto p-1">
                @foreach (\App\Models\Setting::PAY_PERIODS as $value => $label)
                    <x-work.chip :href="route('crew-pay.index', ['period' => $value])" :active="$period === $value">{{ __($label) }}</x-work.chip>
                @endforeach
            </nav>

            <form method="GET" action="{{ route('crew-pay.index') }}" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="period" value="{{ $period }}">
                <label class="text-sm font-medium text-gray-700 dark:text-gray-300">
                    <span class="mb-1 block">{{ __('Delivered from') }}</span>
                    <input type="date" name="from" value="{{ $from }}" required class="work-input">
                </label>
                <label class="text-sm font-medium text-gray-700 dark:text-gray-300">
                    <span class="mb-1 block">{{ __('To') }}</span>
                    <input type="date" name="to" value="{{ $to }}" required class="work-input">
                </label>
                <x-work.button>{{ __('Show') }}</x-work.button>

                <div class="flex gap-2 sm:ml-auto">
                    <x-work.button variant="secondary" :href="route('crew-pay.index', ['period' => $period, 'from' => $previous[0], 'to' => $previous[1]])">{{ __('Previous') }}</x-work.button>
                    @if ($next)
                        <x-work.button variant="secondary" :href="route('crew-pay.index', ['period' => $period, 'from' => $next[0], 'to' => $next[1]])">{{ __('Next') }}</x-work.button>
                    @endif
                </div>
            </form>
        </x-work.card>

        @if ($missing->isNotEmpty())
            <x-work.hint :title="__('No pay set.')" :turn="true">
                {{ __('These trips are not counted:') }}
                @foreach ($missing as $trip)
                    <a href="{{ route('trips.show', $trip->id) }}" class="font-semibold underline">{{ $trip->plate_number }}, {{ substr($trip->delivery_date, 0, 10) }}</a>@if (! $loop->last); @endif
                @endforeach
            </x-work.hint>
        @endif

        <x-work.card :title="__('Per person')">
            @if ($people->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('No closed trips of our own trucks on these days.') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr>
                                <th scope="col" class="{{ $th }}">{{ __('Name') }}</th>
                                <th scope="col" class="{{ $th }}">{{ __('Role') }}</th>
                                <th scope="col" class="{{ $th }}">{{ __('Trips') }}</th>
                                <th scope="col" class="{{ $th }} !text-right">{{ __('Pay') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-gray-700 dark:divide-gray-700 dark:text-gray-200">
                            @foreach ($people as $person)
                                <tr>
                                    <td class="px-3 py-2 font-medium">{{ $person['name'] }}</td>
                                    <td class="px-3 py-2">{{ __($person['role']) }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ $person['trips'] }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right font-semibold tabular-nums">{{ $money($person['amount']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="border-t border-gray-200 font-bold text-gray-900 dark:border-gray-600 dark:text-white">
                                <td class="px-3 py-2" colspan="3">{{ __('Total') }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ $money($people->sum('amount')) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </x-work.card>

        @if ($trips->isNotEmpty())
            <x-work.card :title="__('Trips') . ' (' . $trips->count() . ')'">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr>
                                @foreach ([__('Date'), __('Plate'), __('Depot'), __('Driver'), __('Helpers')] as $heading)
                                    <th scope="col" class="{{ $th }}">{{ $heading }}</th>
                                @endforeach
                                <th scope="col" class="{{ $th }} !text-right">{{ __('Total') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-gray-700 dark:divide-gray-700 dark:text-gray-200">
                            @foreach ($trips as $trip)
                                <tr>
                                    <td class="whitespace-nowrap px-3 py-2">{{ substr($trip->delivery_date, 0, 10) }}</td>
                                    <td class="whitespace-nowrap px-3 py-2">
                                        @can('view trips')
                                            <a href="{{ route('trips.show', $trip->id) }}" class="font-semibold text-indigo-600 hover:underline dark:text-indigo-400">{{ $trip->plate_number }}</a>
                                        @else
                                            {{ $trip->plate_number }}
                                        @endcan
                                    </td>
                                    <td class="px-3 py-2">{{ $trip->depot_name }}</td>
                                    <td class="px-3 py-2">{{ $trip->driver_name ?? '—' }}</td>
                                    <td class="px-3 py-2">{{ $trip->helper ?: '—' }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ $trip->amounts === null ? __('Not set') : $money($trip->amounts['total']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-work.card>
        @endif
    </div>
</x-app-layout>
