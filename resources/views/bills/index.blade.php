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

    <x-approvals-empty flow="Bills" />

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

        <x-work.filters :action="route('bills.index')" :placeholder="__('Search bill number or trucker…')" :search="$filters['search']"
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
                // The row is a card holding the link and, beside it, one quiet icon that opens the Print /
                // Download menu (3.5rem). The header band keeps that room on its right (xl:pr-16 = the icon's
                // 3.5rem + the link's 0.5rem), so its columns sit exactly over the row's.
                $columns = 'xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_12rem_13rem] xl:gap-4';
                $icon = 'h-5 w-5 shrink-0';
                $user = auth()->user();
            @endphp

            <div class="space-y-2.5">
                <div aria-hidden="true" class="hidden rounded-xl bg-gray-100/80 py-2.5 pl-5 pr-5 text-xs font-semibold text-gray-500 xl:grid xl:pr-16 {{ $columns }} dark:bg-gray-700/40 dark:text-gray-400">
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
                        {{-- A button cannot live inside a link, so the link and the menu button sit side by side in the card.
                             An open menu lifts its card above the next ones. --}}
                        <li x-data="{ open: false }" x-on:keydown.escape="open = false" x-bind:class="open ? 'z-20' : ''" class="lift group relative flex items-center rounded-2xl bg-white shadow-card hover:shadow-card-lift dark:bg-gray-800">
                            <a href="{{ route('bills.show', $bill->id) }}" class="flex min-w-0 flex-1 items-center gap-3 rounded-2xl py-3.5 pl-4 pr-2 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 sm:pl-5 xl:grid {{ $columns }}">
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold text-gray-900 dark:text-white">{{ $bill->number }}</span>
                                    <span class="block truncate text-sm text-gray-600 dark:text-gray-300">{{ $bill->company_name }}@if ($bill->charging_company) · {{ $bill->charging_company }}@endif</span>
                                    <span class="block truncate text-xs text-gray-500 xl:hidden dark:text-gray-400">{{ $trips }} · {{ $dates }}</span>
                                </span>
                                <span class="hidden min-w-0 xl:block">
                                    <span class="block truncate text-sm text-gray-700 dark:text-gray-300">{{ $dates }}</span>
                                    <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $trips }}</span>
                                </span>
                                {{-- A phone puts the total above the status; `contents` makes them two columns. --}}
                                <span class="flex shrink-0 flex-col-reverse items-end gap-1.5 sm:flex-row sm:items-center sm:gap-4 xl:contents">
                                    <x-work.status :status="$bill->status" :label="\App\Support\BillFlow::STATUSES[$bill->status]" class="xl:justify-self-start" />
                                    <span class="text-right sm:w-32 xl:w-auto">
                                        <span class="block font-semibold tabular-nums text-gray-900 dark:text-white">₱{{ number_format((float) $bill->total, 2) }}</span>
                                        {{-- On a wide screen the right side also says whose move it is: a pill when it is this person's. --}}
                                        @if (\App\Support\BillFlow::isTurnOf($bill->status, $user) && ! (isset(\App\Support\Approvals::BILL_LEVEL_BY_STATUS[$bill->status]) && in_array((int) $bill->id, $changedByMe, true)))
                                            <span class="mt-1 hidden rounded-full bg-accent px-2.5 py-0.5 text-xs font-semibold text-accent-on xl:inline-block">{{ __('Your turn') }}</span>
                                        @elseif (isset(\App\Support\BillFlow::WAITING_ON[$bill->status]))
                                            <span class="mt-1 hidden text-xs text-gray-500 xl:block dark:text-gray-400">{{ __('Waiting on :who', ['who' => __(\App\Support\BillFlow::WAITING_ON[$bill->status])]) }}</span>
                                        @endif
                                    </span>
                                </span>
                            </a>
                            {{-- Print opens a new tab, the files download: none of them is fetched by the soft navigation. --}}
                            <div class="shrink-0 pr-2 sm:pr-3 xl:w-14">
                                <button type="button" x-on:click="open = ! open" x-on:click.outside="open = false" x-bind:aria-expanded="open.toString()" aria-controls="bill-menu-{{ $bill->id }}" aria-label="{{ __('Print or download') }} {{ $bill->number }}" title="{{ __('Print or download') }}"
                                        class="flex h-10 w-10 items-center justify-center rounded-full text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:hover:bg-gray-700 dark:hover:text-gray-200">
                                    <svg class="{{ $icon }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11"/><path d="m7 10 5 5 5-5"/><path d="M5 20h14"/></svg>
                                </button>
                                <div id="bill-menu-{{ $bill->id }}" x-show="open" x-cloak x-transition.opacity.duration.150ms class="absolute right-3 top-full z-30 -mt-1 w-48 rounded-xl bg-white p-1 shadow-card-lift ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                                    <a href="{{ route('bills.print', $bill->id) }}" target="_blank" rel="noopener" data-soft-nav="off" data-confirm="{{ __(':number, :total. The bill opens in a new tab, ready to print.', ['number' => $bill->number, 'total' => '₱' . number_format((float) $bill->total, 2)]) }}" data-confirm-title="{{ __('Print this bill?') }}" data-confirm-yes="{{ __('Print') }}" x-on:click="open = false" class="flex min-h-11 items-center gap-3 rounded-lg px-3 text-sm font-medium text-gray-700 hover:bg-gray-100 focus:outline-none focus-visible:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700 dark:focus-visible:bg-gray-700"><svg class="{{ $icon }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 9V4h10v5"/><path d="M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2"/><path d="M7 14h10v6H7z"/></svg>{{ __('Print') }}</a>
                                    <a href="{{ route('bills.pdf', $bill->id) }}" data-soft-nav="off" data-confirm="{{ __(':number, :total. It is saved on your device as a PDF file.', ['number' => $bill->number, 'total' => '₱' . number_format((float) $bill->total, 2)]) }}" data-confirm-title="{{ __('Download this bill?') }}" data-confirm-yes="{{ __('Download') }}" x-on:click="open = false" class="flex min-h-11 items-center gap-3 rounded-lg px-3 text-sm font-medium text-gray-700 hover:bg-gray-100 focus:outline-none focus-visible:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700 dark:focus-visible:bg-gray-700"><svg class="{{ $icon }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 15h6M9 18h4"/></svg>{{ __('Download PDF') }}</a>
                                    <a href="{{ route('bills.excel', $bill->id) }}" data-soft-nav="off" data-confirm="{{ __(':number, :total. It is saved on your device as an Excel file.', ['number' => $bill->number, 'total' => '₱' . number_format((float) $bill->total, 2)]) }}" data-confirm-title="{{ __('Download this bill?') }}" data-confirm-yes="{{ __('Download') }}" x-on:click="open = false" class="flex min-h-11 items-center gap-3 rounded-lg px-3 text-sm font-medium text-gray-700 hover:bg-gray-100 focus:outline-none focus-visible:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700 dark:focus-visible:bg-gray-700"><svg class="{{ $icon }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M3 15h18M9 4v16"/></svg>{{ __('Download Excel') }}</a>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{ $bills->links('pagination.numbered') }}
    </div>
</x-app-layout>
