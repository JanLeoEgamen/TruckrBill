<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Upload schedule') }}">
            <x-work.button variant="secondary" :href="route('schedule.template')" data-soft-nav="off">{{ __('CSV template') }}</x-work.button>
        </x-page-header>
    </x-slot>

    @php
        // A store listed on several rows is one stop: the extra rows are not shown.
        $repeats = collect($rows)->where('repeat', true)->count();
        $rows = collect($rows)->where('repeat', false)->values()->all();
        $problems = collect($rows)->where('ok', false)->count();
        $trips = collect($rows)->where('ok', true)->unique('key')->count();
        $noRate = collect($rows)->where('ok', true)->groupBy('key')->filter(fn ($stops) => $stops->max('rate') === null)->count();
        // What a row is, for the buttons that show only one kind.
        $kind = fn (array $row) => ! $row['ok'] ? 'fix' : ($row['rate'] === null ? 'norate' : 'ready');
        $kinds = collect($rows)->countBy($kind);
    @endphp

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.card>
            <x-work.progress :steps="['Choose the file', 'Check the rows', 'Submit']" :current="! $token ? 0 : ($problems ? 1 : 2)" />
        </x-work.card>

        <div class="grid grid-cols-1 gap-4 {{ $token ? '' : 'lg:grid-cols-5' }}">
            <x-work.card class="{{ $token ? '' : 'lg:col-span-3' }}">
                <form method="POST" action="{{ route('schedule.preview') }}" enctype="multipart/form-data" class="flex flex-col gap-3 {{ $token ? 'sm:flex-row sm:items-stretch' : '' }}">
                    @csrf
                    <x-work.dropzone name="file" accept=".csv,text/csv" class="min-w-0 flex-1 {{ $token ? '' : '!py-12' }}"
                                     :label="__('Schedule CSV file')" :hint="__('Press, or drop the file here. One row per store.')" />
                    <x-work.button :variant="$token ? 'secondary' : 'primary'" class="sm:self-center">{{ $token ? __('Replace file') : __('Check the file') }}</x-work.button>
                </form>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('Nothing is saved until you press Submit.') }}</p>
            </x-work.card>

            @unless ($token)
                <x-work.card :title="__('How to prepare the file')" class="lg:col-span-2">
                    <x-work.steps :items="[
                        __('Press CSV template and open it in Excel.'),
                        __('Write one row per store. Rows with the same date, depot and truck become one trip.'),
                        __('Save it as CSV and add it here.'),
                        __('Check the rows, then submit. Each trucker is told to confirm.'),
                    ]" />
                    <dl class="mt-4 space-y-2 border-t border-gray-100 pt-4 text-sm text-gray-600 dark:border-gray-700 dark:text-gray-300">
                        <div>
                            <dt class="font-semibold text-gray-900 dark:text-white">{{ __('Columns you must fill') }}</dt>
                            <dd class="mt-1 break-words font-mono text-xs">delivery_date, depot, plate_number, store_code</dd>
                        </div>
                        <div>
                            <dt class="font-semibold text-gray-900 dark:text-white">{{ __('Optional') }}</dt>
                            <dd class="mt-1 break-words font-mono text-xs">{{ implode(', ', array_diff(\App\Support\ScheduleImport::COLUMNS, ['delivery_date', 'depot', 'plate_number', 'store_code'])) }}</dd>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Dates look like 5/20/2026 or 2026-05-20. Plates, depots and store codes must already be in Master Data.') }}</p>
                    </dl>
                </x-work.card>
            @endunless
        </div>

        @if ($token)
            <div data-stagger class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach ([[count($rows) - $problems, __('stops ready'), false], [$problems, __('rows to fix'), $problems > 0], [$trips, __('trips (trucks)'), false], [$noRate, __('trips with no rate'), $noRate > 0]] as [$number, $label, $warn])
                    <x-work.card>
                        <p class="text-3xl font-bold tabular-nums {{ $warn ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white' }}">{{ $number }}</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
                    </x-work.card>
                @endforeach
            </div>

            <x-work.card data-row-scope>
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ $problems ? __('Fix the red rows in your file, then upload it again.') : __('Everything checks out.') }}
                        @if ($noRate)
                            {{ __('A trip with no rate can be submitted; set its rate before billing.') }}
                        @endif
                        @if ($repeats)
                            {{ __(':count repeated rows were combined.', ['count' => $repeats]) }}
                        @endif
                    </p>
                    <form method="POST" action="{{ route('schedule.store') }}"
                          data-confirm="{{ trans_choice(':count trip is saved and its trucker is told.|:count trips are saved and the truckers are told.', $trips) }}"
                          data-confirm-title="{{ __('Submit the schedule?') }}" data-confirm-yes="{{ __('Submit') }}">
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                        <x-work.button :disabled="$problems > 0">{{ __('Submit and tell truckers') }}</x-work.button>
                    </form>
                </div>

                <div role="group" aria-label="{{ __('Rows to show') }}" class="mb-3 flex flex-wrap gap-2">
                    @foreach (['' => [__('All'), count($rows)], 'fix' => [__('To fix'), $kinds['fix'] ?? 0], 'norate' => [__('No rate'), $kinds['norate'] ?? 0], 'ready' => [__('Ready'), $kinds['ready'] ?? 0]] as $value => [$label, $number])
                        @if ($value === '' || $number)
                            <button type="button" data-row-filter="{{ $value }}" data-neutral aria-pressed="{{ $value === '' ? 'true' : 'false' }}"
                                    class="inline-flex min-h-9 items-center gap-2 rounded-full border border-gray-200 px-3.5 text-sm font-medium text-gray-600 transition hover:bg-gray-100 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 aria-pressed:border-accent aria-pressed:bg-accent aria-pressed:text-accent-on dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-700">
                                {{ $label }} <span class="text-xs font-bold tabular-nums">{{ $number }}</span>
                            </button>
                        @endif
                    @endforeach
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
                                <tr data-row-kind="{{ $kind($row) }}" @class(['bg-red-50 dark:bg-red-900/20' => ! $row['ok']])>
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
