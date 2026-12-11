<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Upload schedule') }}">
            <x-work.button variant="secondary" :href="route('schedule.template')">{{ __('CSV template') }}</x-work.button>
        </x-page-header>
    </x-slot>

    @php
        // A store listed on several rows is one stop: the extra rows are not shown.
        $repeats = collect($rows)->where('repeat', true)->count();
        $rows = collect($rows)->where('repeat', false)->values()->all();
        $problems = collect($rows)->where('ok', false)->count();
        $trips = collect($rows)->where('ok', true)->unique('key')->count();
        $noRate = collect($rows)->where('ok', true)->groupBy('key')->filter(fn ($stops) => $stops->max('rate') === null)->count();
    @endphp

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.card>
            <form method="POST" action="{{ route('schedule.preview') }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
                @csrf
                <input type="file" name="file" accept=".csv,text/csv" required aria-label="{{ __('Schedule CSV file') }}"
                       class="block min-w-0 flex-1 text-sm text-gray-600 file:mr-3 file:cursor-pointer file:rounded-full file:border-0 file:bg-accent file:px-4 file:py-2 file:text-sm file:font-semibold file:text-accent-on dark:text-gray-300">
                <x-work.button :variant="$token ? 'secondary' : 'primary'">{{ $token ? __('Replace file') : __('Upload') }}</x-work.button>
            </form>
            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('One row per store. Nothing is saved until you press Submit.') }}</p>
        </x-work.card>

        @if ($token)
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach ([[count($rows) - $problems, __('stops ready')], [$problems, __('rows to fix')], [$trips, __('trips (trucks)')], [$noRate, __('trips with no rate')]] as [$number, $label])
                    <x-work.card>
                        <p class="text-2xl font-bold tabular-nums text-gray-900 dark:text-white">{{ $number }}</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
                    </x-work.card>
                @endforeach
            </div>

            <x-work.card>
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ $problems ? __('Fix the red rows in your file, then upload it again.') : __('Everything checks out.') }}
                        @if ($repeats)
                            {{ __(':count repeated rows were combined.', ['count' => $repeats]) }}
                        @endif
                    </p>
                    <form method="POST" action="{{ route('schedule.store') }}">
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                        <x-work.button :disabled="$problems > 0">{{ __('Submit and tell truckers') }}</x-work.button>
                    </form>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                                @foreach ([__('Line'), __('Check'), __('Plate'), __('Store code'), __('Store'), __('Area'), __('Driver'), __('Suggested rate')] as $heading)
                                    <th scope="col" class="px-3 py-2">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-gray-700 dark:divide-gray-700 dark:text-gray-200">
                            {{-- Problem rows first: they are what has to be done. --}}
                            @foreach (collect($rows)->sortBy('ok')->take(500) as $row)
                                <tr @class(['bg-red-50 dark:bg-red-900/20' => ! $row['ok']])>
                                    <td class="px-3 py-2 tabular-nums">{{ $row['line'] }}</td>
                                    <td class="whitespace-nowrap px-3 py-2">
                                        <x-work.status :status="$row['ok'] ? ($row['rate'] === null ? 'pending' : 'ready') : 'declined'"
                                                       :label="$row['problem'] ?? ($row['rate'] === null ? 'No rate' : 'Ready')" />
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-2 font-semibold">{{ $row['plate_number'] }}</td>
                                    <td class="px-3 py-2 tabular-nums">{{ $row['store_code'] }}</td>
                                    <td class="px-3 py-2">{{ $row['store_label'] ?? '—' }}</td>
                                    <td class="px-3 py-2">{{ $row['area'] ?? '—' }}</td>
                                    <td class="px-3 py-2">{{ $row['driver_name'] ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 tabular-nums">{{ $row['rate'] === null ? '—' : '₱' . number_format($row['rate'], 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if (count($rows) > 500)
                    <p class="mt-2 text-xs text-gray-500">{{ __('Showing the first 500 rows.') }}</p>
                @endif
            </x-work.card>
        @endif
    </div>
</x-app-layout>
