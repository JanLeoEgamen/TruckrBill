<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Upload schedule') }}">
            <x-work.button variant="secondary" :href="route('trips.index')">{{ __('Back to trips') }}</x-work.button>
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
                <form method="POST" action="{{ route('schedule.preview') }}" enctype="multipart/form-data" data-needs-file class="flex flex-col gap-3 {{ $token ? 'sm:flex-row sm:items-stretch' : '' }}">
                    @csrf
                    <x-work.dropzone name="file" accept=".csv,text/csv" class="min-w-0 flex-1 {{ $token ? '' : '!py-12' }}"
                                     :label="__('Schedule CSV file')" :hint="__('Press, or drop the file here. One row per store.')" />
                    {{-- Nothing to check yet: ui/work.js shows the button once a file is picked. --}}
                    <x-work.button :variant="$token ? 'secondary' : 'primary'" data-when-file :data-nudge="$token ? null : 'true'" hidden class="sm:self-center">{{ $token ? __('Replace file') : __('Check the file') }}</x-work.button>
                </form>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('Nothing is submitted until you press Submit. Save as draft keeps the file to finish later.') }}</p>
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
                        <div>
                            <dt class="font-semibold text-gray-900 dark:text-white">{{ __('Dates') }}</dt>
                            <dd class="mt-1 text-xs">
                                {{ __('Month first: :format, like :example.', ['format' => \App\Support\FlexibleDate::HINT, 'example' => \App\Support\FlexibleDate::example()]) }}
                                {{ __('5/20/26, 2026-05-20 and May 20, 2026 work too. The preview shows the date it understood.') }}
                            </dd>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Plates, depots and store codes must already be in Master Data.') }}</p>
                    </dl>
                </x-work.card>
            @endunless
        </div>

        @if (! $token && $drafts)
            <x-work.card :title="__('Saved drafts')">
                <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                    @foreach ($drafts as $saved)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-gray-900 dark:text-white">{{ $saved->name }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    {{ trans_choice(':count row|:count rows', $saved->row_count) }} · {{ __('saved :when', ['when' => \Illuminate\Support\Carbon::parse($saved->updated_at)->diffForHumans()]) }}
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <x-work.button variant="secondary" :href="route('schedule.drafts.open', $saved->id)">{{ __('Open') }}</x-work.button>
                                <form method="POST" action="{{ route('schedule.drafts.destroy', $saved->id) }}"
                                      data-confirm="{{ __(':name is deleted. Nothing was submitted from it.', ['name' => $saved->name]) }}"
                                      data-confirm-title="{{ __('Delete this draft?') }}" data-confirm-yes="{{ __('Delete') }}" data-confirm-danger>
                                    @csrf
                                    @method('DELETE')
                                    <x-work.button variant="danger">{{ __('Delete') }}</x-work.button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-work.card>
        @endif

        @if ($token)
            <div data-stagger class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach ([[count($rows) - $problems, __('stops ready'), false], [$problems, __('rows to fix'), $problems > 0], [$trips, __('trips (trucks)'), false], [$noRate, __('trips with no rate'), $noRate > 0]] as [$number, $label, $warn])
                    <x-work.card>
                        <p class="text-3xl font-bold tabular-nums {{ $warn ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white' }}">{{ $number }}</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
                    </x-work.card>
                @endforeach
            </div>

            <x-work.card data-row-scope id="schedule-edit">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ $problems ? __('Fix the red rows right here, or tick rows to change or remove several at once.') : __('Everything checks out.') }}
                        @if ($noRate)
                            {{ __('A trip with no rate can be submitted; set its rate before billing.') }}
                        @endif
                        @if ($repeats)
                            {{ __(':count repeated rows were combined.', ['count' => $repeats]) }}
                        @endif
                    </p>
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

                {{-- Set the same thing on every ticked row, or take them out (pages/schedule-edit.js). --}}
                <div class="mb-3 flex flex-wrap items-end gap-2 rounded-xl border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-900/40">
                    <p class="mr-auto text-sm text-gray-600 dark:text-gray-300"><span id="edit-ticked" class="font-semibold tabular-nums">0</span> {{ __('ticked') }}</p>
                    @foreach (['delivery_date' => [__('delivery date'), '!w-36', \App\Support\FlexibleDate::example()], 'depot' => [__('depot'), '!w-32', ''], 'plate_number' => [__('plate'), '!w-28', ''], 'trip_number' => [__('trip no.'), '!w-24', '']] as $column => [$label, $width, $example])
                        <label class="block">
                            <span class="mb-1 block text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('Set :field', ['field' => $label]) }}</span>
                            <input type="text" data-bulk="{{ $column }}" autocomplete="off" placeholder="{{ $example }}" @if ($column === 'depot') list="schedule-depots" @endif
                                   class="work-input {{ $width }} !rounded-lg !px-2.5 !py-1.5">
                        </label>
                    @endforeach
                    <x-work.button type="button" variant="secondary" id="edit-apply" class="!min-h-9">{{ __('Apply to ticked') }}</x-work.button>
                    <x-work.button type="button" variant="danger" id="edit-remove" class="!min-h-9">{{ __('Remove ticked') }}</x-work.button>
                </div>
                <datalist id="schedule-depots">
                    @foreach ($depots as $name)
                        <option value="{{ $name }}"></option>
                    @endforeach
                </datalist>

                {{-- A POST form so that leaving with unsaved edits asks first (ui/unsaved-guard.js). Only the changed rows are sent. --}}
                <form id="schedule-edit-form" method="POST" action="{{ route('schedule.rows.update') }}" novalidate>
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    @if ($draft)
                        <input type="hidden" name="draft" value="{{ $draft }}">
                    @endif

                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="text-left text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                                    <th scope="col" class="w-8 px-3 py-2">
                                        <input type="checkbox" id="edit-tick-all" class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-500 dark:bg-gray-700" aria-label="{{ __('Tick all shown rows') }}">
                                    </th>
                                    @foreach ([__('Line'), __('Check'), __('Delivery date'), __('Depot'), __('Plate'), __('Trip no.'), __('Store code'), __('Store'), __('Area'), __('Driver'), __('Suggested rate')] as $heading)
                                        <th scope="col" class="px-3 py-2">{{ $heading }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 text-gray-700 dark:divide-gray-700 dark:text-gray-200">
                                {{-- Problem rows first: they are what has to be done. --}}
                                @foreach (collect($rows)->sortBy('ok')->take(500) as $row)
                                    @php
                                        $line = $row['line'];
                                        // The box a problem is about, when it is only one.
                                        $wrong = $row['ok'] ? null : match (true) {
                                            str_starts_with((string) $row['problem'], 'Delivery date') => 'delivery_date',
                                            $row['problem'] === 'Unknown depot' => 'depot',
                                            $row['problem'] === 'Plate not in masterlist' => 'plate_number',
                                            $row['problem'] === 'Unknown store code' => 'store_code',
                                            default => null,
                                        };
                                        // column => [label, width, suggestions]
                                        $inputs = [
                                            'delivery_date' => [__('Delivery date'), '!w-36', null],
                                            'depot' => [__('Depot'), '!w-32', 'schedule-depots'],
                                            'plate_number' => [__('Plate'), '!w-28', null],
                                            'trip_number' => [__('Trip no.'), '!w-20', null],
                                            'store_code' => [__('Store code'), '!w-28', null],
                                        ];
                                    @endphp
                                    <tr data-row data-row-kind="{{ $kind($row) }}"
                                        @class(['bg-red-50 dark:bg-red-900/20' => ! $row['ok'], 'data-[dirty=true]:bg-indigo-50 dark:data-[dirty=true]:bg-indigo-900/20 data-[removed=true]:bg-gray-100 data-[removed=true]:text-gray-400 dark:data-[removed=true]:bg-gray-700/40'])>
                                        <td class="px-3 py-2">
                                            <input type="checkbox" data-tick class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-500 dark:bg-gray-700" aria-label="{{ __('Tick line :n', ['n' => $line]) }}">
                                            <input type="checkbox" name="remove[]" value="{{ $line }}" data-remove hidden>
                                        </td>
                                        <td class="px-3 py-2 tabular-nums">{{ $line }}</td>
                                        <td class="whitespace-nowrap px-3 py-2">
                                            <span data-when-kept>
                                                <x-work.status :status="$row['ok'] ? ($row['rate'] === null ? 'pending' : 'ready') : 'declined'"
                                                               :label="$row['problem'] ?? ($row['rate'] === null ? 'No rate' : 'Ready')" />
                                            </span>
                                            {{-- The wrapper only carries `hidden`: a `flex` class on the same element would beat the attribute. --}}
                                            <span data-when-removed hidden>
                                                <span class="inline-flex items-center gap-2 text-sm font-medium">
                                                    {{ __('Will be removed') }}
                                                    <button type="button" data-undo class="rounded-full border border-gray-300 bg-white px-2.5 py-0.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200">{{ __('Undo') }}</button>
                                                </span>
                                            </span>
                                        </td>
                                        @foreach ($inputs as $column => [$label, $width, $list])
                                            <td class="px-3 py-2 align-top">
                                                <input type="text" name="rows[{{ $line }}][{{ $column }}]" data-field="{{ $column }}" value="{{ $row[$column] }}"
                                                       aria-label="{{ $label }}, {{ __('line :n', ['n' => $line]) }}" autocomplete="off" spellcheck="false" maxlength="100"
                                                       @if ($list) list="{{ $list }}" @endif
                                                       @if ($wrong === $column) aria-invalid="true" @endif
                                                       class="work-input {{ $width }} !rounded-lg !px-2.5 !py-1.5 aria-[invalid=true]:!border-red-400 aria-[invalid=true]:!bg-white dark:aria-[invalid=true]:!bg-gray-700">
                                                {{-- The day it understood: a day / month mix-up shows here. --}}
                                                @if ($column === 'delivery_date' && $row['date'])
                                                    <p class="mt-1 whitespace-nowrap text-xs text-gray-500 dark:text-gray-400">{{ \App\Support\FlexibleDate::show($row['date']) }}</p>
                                                @endif
                                            </td>
                                        @endforeach
                                        <td class="px-3 py-2">{{ $row['store_label'] ?? '—' }}</td>
                                        <td class="px-3 py-2">{{ $row['area'] ?? '—' }}</td>
                                        <td class="px-3 py-2">{{ $row['driver_name'] ?? '—' }}</td>
                                        <td class="whitespace-nowrap px-3 py-2 tabular-nums">{{ $row['rate'] === null ? '—' : '₱' . number_format($row['rate'], 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="sticky bottom-0 z-20 -mx-5 -mb-5 mt-3 flex flex-wrap items-center justify-end gap-3 rounded-b-2xl border-t border-gray-100 bg-white px-5 py-3 dark:border-gray-700 dark:bg-gray-800">
                        <p class="mr-auto text-sm text-gray-600 dark:text-gray-300"><span id="edit-changed" class="font-semibold tabular-nums">0</span> {{ __('rows changed') }}</p>
                        <x-work.button type="button" variant="secondary" id="edit-discard" disabled>{{ __('Discard changes') }}</x-work.button>
                        <x-work.button id="edit-save" disabled>{{ __('Save changes') }}</x-work.button>
                    </div>
                </form>
                @if (count($rows) > 500)
                    <p class="mt-2 text-xs text-gray-500">{{ __('Showing the first 500 rows.') }}</p>
                @endif
            </x-work.card>

            {{-- Floats at the bottom (<x-work.action-bar>), so the answer is in reach however long the file is. The forms
                 are found by schedule-edit.js through #page-root, not through the card. --}}
            <x-work.action-bar :title="$problems ? trans_choice(':count row to fix before you can submit.|:count rows to fix before you can submit.', $problems) : trans_choice(':count trip is ready to submit.|:count trips are ready to submit.', $trips)"
                               class="grid grid-cols-2 gap-2 sm:w-full sm:max-w-xl">
                    {{-- A draft keeps the file as it is, problems and all, to finish later. --}}
                    <form method="POST" action="{{ route('schedule.drafts.store') }}" data-after-edits>
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                        @if ($draft)
                            <input type="hidden" name="draft" value="{{ $draft }}">
                        @endif
                        <x-work.button variant="secondary" class="w-full">{{ $draft ? __('Update draft') : __('Save as draft') }}</x-work.button>
                    </form>
                    <form method="POST" action="{{ route('schedule.store') }}" data-after-edits
                          data-confirm="{{ trans_choice(':count trip is saved and its trucker is told.|:count trips are saved and the truckers are told.', $trips) }}"
                          data-confirm-title="{{ __('Submit the schedule?') }}" data-confirm-yes="{{ __('Submit') }}">
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                        @if ($draft)
                            <input type="hidden" name="draft" value="{{ $draft }}">
                        @endif
                        {{-- Nothing left to fix: this is what to press next (app.css, [data-nudge]). --}}
                        <x-work.button class="w-full" :disabled="$problems > 0" :data-nudge="$problems === 0 ? 'true' : null">{{ __('Submit and tell truckers') }}</x-work.button>
                    </form>
            </x-work.action-bar>

            @push('scripts')
                <x-page-module name="schedule-edit" />
            @endpush
        @endif
    </div>
</x-app-layout>
