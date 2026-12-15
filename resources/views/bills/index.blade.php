<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Bills') }}">
            @can('process bills')
                <x-work.button variant="secondary" :href="route('bills.bos-export')" data-soft-nav="off" class="max-sm:flex-1">{{ __('BOS Excel file') }}</x-work.button>
                <x-work.button variant="secondary" :href="route('bills.rfp')" class="max-sm:flex-1">{{ __('RFP numbers') }}{{ $noRfp ? ' (' . $noRfp . ')' : '' }}</x-work.button>
            @endcan
            @can('generate bills')
                <x-work.dialog name="make-bills" variant="primary" class="max-sm:flex-1" :title="__('Make bills now')" :submit="__('Make bills')" :action="route('bills.generate')"
                               :intro="__('One bill is made for each trucker with closed trips in these dates. The app also does this by itself every week.')">
                    {{-- No first date when older trips are included: the run takes everything up to the last one. --}}
                    @if ($from)
                        <x-work.field :label="__('Trips delivered from')">
                            <input type="date" name="from" value="{{ old('from', $from) }}" class="work-input">
                        </x-work.field>
                    @endif
                    <x-work.field :label="$from ? __('To') : __('Trips delivered up to')" :hint="$from ? null : __('Every closed trip up to this day that is not on a bill yet.')">
                        <input type="date" name="to" value="{{ old('_dialog') === 'make-bills' ? old('to') : $to }}" required class="work-input">
                    </x-work.field>
                </x-work.dialog>
            @endcan
        </x-page-header>
    </x-slot>

    @php
        // A stage chip keeps the search and the filters; a pill takes one filter off. The dates are
        // `since` / `until` in the address: `from` / `to` belong to the Make bills form.
        $kept = array_filter(['search' => $filters['search'], 'trucker' => $filters['trucker'], 'since' => $filters['from'], 'until' => $filters['to']]);
        $query = array_filter(['status' => $status]) + $kept;
        $short = fn (string $date) => \Illuminate\Support\Carbon::parse($date)->format('M j');
        $words = array_filter([
            'trucker' => $filters['trucker'] ? ($truckers[$filters['trucker']] ?? __('Trucker')) : null,
            'since' => $filters['from'] ? __('From :date', ['date' => $short($filters['from'])]) : null,
            'until' => $filters['to'] ? __('Until :date', ['date' => $short($filters['to'])]) : null,
        ]);
        $applied = [];

        foreach ($words as $key => $text) {
            $applied[] = [$text, route('bills.index', \Illuminate\Support\Arr::except($query, $key))];
        }
    @endphp

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.filters :action="route('bills.index')" :placeholder="__('Bill number or trucker')" :search="$filters['search']"
                        :keep="['status' => $status]" :applied="$applied"
                        :clear="route('bills.index', array_filter(['status' => $status]))">
            {{-- The pipeline, in order, only the stages that hold a bill: 11 mostly empty ones took two
                 rows and buried the list. --}}
            <x-slot:tabs>
                <nav data-chip-row aria-label="{{ __('Bill stages') }}" class="-m-1 flex gap-1 overflow-x-auto p-1 lg:flex-wrap">
                    <x-work.chip :href="route('bills.index', $kept)" :active="! $status" :count="(int) array_sum($counts)">{{ __('All') }}</x-work.chip>
                    @foreach (\App\Support\BillFlow::STATUSES as $value => $label)
                        <x-work.chip hide-empty :href="route('bills.index', $status === $value ? $kept : $kept + ['status' => $value])" :active="$status === $value" :count="(int) ($counts[$value] ?? 0)">{{ __($label) }}</x-work.chip>
                    @endforeach
                </nav>
            </x-slot:tabs>
            @if ($truckers)
                <x-work.field :label="__('Trucker')">
                    <select name="trucker" class="work-input pr-10">
                        <option value="">{{ __('All truckers') }}</option>
                        @foreach ($truckers as $id => $name)
                            <option value="{{ $id }}" @selected($filters['trucker'] === (int) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </x-work.field>
            @endif
            <x-work.field :label="__('Trips from')">
                <input type="date" name="since" value="{{ $filters['from'] }}" class="work-input">
            </x-work.field>
            <x-work.field :label="__('Trips until')">
                <input type="date" name="until" value="{{ $filters['to'] }}" class="work-input">
            </x-work.field>
        </x-work.filters>

        @if ($noCode)
            <p role="status" class="rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200">
                {{ __('No bill is made for :truckers: closed trips are waiting, but a VAT or withholding tax code is missing.', ['truckers' => implode(', ', $noCode)]) }}
                {{ __('Set it under Master Data, in Truckers.') }}
            </p>
        @endif

        @if ($older)
            <p role="status" class="rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200">
                {{ trans_choice(':count closed trip delivered before :date is not billed yet.|:count closed trips delivered before :date are not billed yet.', $older, ['date' => $olderFrom->format('M j')]) }}
                {{ __('To bill them, press Make bills now and pick an earlier first date.') }}
            </p>
        @endif

        @if ($bills->isEmpty())
            @if ($query)
                <x-work.empty icon="bills" :message="__('No bills match.')">
                    <x-work.button variant="secondary" :href="route('bills.index')">{{ __('Show all bills') }}</x-work.button>
                </x-work.empty>
            @elseif (! auth()->user()->can('view bills') && ! auth()->user()->trucker_id)
                <x-work.empty icon="bills" :message="__('Your account is not linked to a trucking company yet, so there is nothing to show. Ask your administrator to link it.')" />
            @else
                <x-work.empty icon="bills" :message="__('No bills yet. The app makes them every week from closed trips.')" />
            @endif
        @else
            {{-- From `xl` the rows line up in columns under a header band; below it they stack. --}}
            @php
                $columns = 'xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_12rem_10rem_1.25rem] xl:gap-4';
            @endphp

            <div class="space-y-2.5">
                <div aria-hidden="true" class="hidden rounded-xl bg-gray-100/80 px-5 py-2.5 text-xs font-semibold text-gray-500 xl:grid {{ $columns }} dark:bg-gray-700/40 dark:text-gray-400">
                    <span>{{ __('Bill') }}</span>
                    <span>{{ __('Delivery dates') }}</span>
                    <span>{{ __('Status') }}</span>
                    <span class="text-right">{{ __('Total') }}</span>
                </div>

                <ul data-stagger class="space-y-2.5">
                    @foreach ($bills as $bill)
                        @php
                            $first = \Illuminate\Support\Carbon::parse($bill->period_start);
                            $last = \Illuminate\Support\Carbon::parse($bill->period_end);
                            $dates = $first->isSameDay($last) ? $last->format('M j, Y') : $first->format('M j') . ' – ' . $last->format('M j, Y');
                            $trips = trans_choice(':count trip|:count trips', $bill->trips_count);
                        @endphp
                        <li>
                            <a href="{{ route('bills.show', $bill->id) }}" class="lift group flex items-center gap-3 rounded-2xl bg-white px-4 py-3.5 shadow-card hover:shadow-card-lift focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 sm:px-5 xl:grid {{ $columns }} dark:bg-gray-800">
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold text-gray-900 dark:text-white">{{ $bill->number }}</span>
                                    <span class="block truncate text-sm text-gray-600 dark:text-gray-300">{{ $bill->company_name }}</span>
                                    <span class="block truncate text-xs text-gray-500 xl:hidden dark:text-gray-400">{{ $trips }} · {{ $dates }}</span>
                                </span>
                                <span class="hidden min-w-0 xl:block">
                                    <span class="block truncate text-sm text-gray-700 dark:text-gray-300">{{ $dates }}</span>
                                    <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $trips }}</span>
                                </span>
                                {{-- A phone puts the total above the status; `contents` makes them two columns. --}}
                                <span class="flex shrink-0 flex-col-reverse items-end gap-1.5 sm:flex-row sm:items-center sm:gap-4 xl:contents">
                                    <x-work.status :status="$bill->status" :label="\App\Support\BillFlow::STATUSES[$bill->status]" class="xl:justify-self-start" />
                                    <span class="text-right font-semibold tabular-nums text-gray-900 sm:w-32 xl:w-auto dark:text-white">₱{{ number_format((float) $bill->total, 2) }}</span>
                                </span>
                                <svg class="hidden h-5 w-5 shrink-0 text-gray-400 transition duration-200 group-hover:translate-x-1 group-hover:text-indigo-600 sm:block dark:group-hover:text-indigo-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6" /></svg>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{ $bills->links('pagination.numbered') }}
    </div>
</x-app-layout>
