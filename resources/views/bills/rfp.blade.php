<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('RFP numbers') }}">
            <x-work.button variant="secondary" :href="route('bills.index')">{{ __('Back to bills') }}</x-work.button>
        </x-page-header>
    </x-slot>

    @php
        // One row per bill: columns from lg up, stacked below it.
        $grid = 'grid grid-cols-2 gap-x-3 gap-y-1.5 px-4 py-3 lg:grid-cols-[9rem_minmax(0,1fr)_8rem_9rem_14rem] lg:items-center';
        $heading = 'flex flex-wrap items-center gap-2 font-semibold text-gray-900 dark:text-white';
        $pill = 'rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-bold text-indigo-800 dark:bg-indigo-400/20 dark:text-indigo-200';
        $note = 'mt-1 text-sm text-gray-500 dark:text-gray-400';
    @endphp

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        @if ($bills->isEmpty())
            <x-work.empty icon="bills" :message="__('Every bill that needs an RFP number has one.')" />
        @else
            <div id="bill-rfp" class="rounded-2xl bg-white shadow-card dark:bg-gray-800">
                {{-- The boxes of steps 1 and 2 are outside the form: Enter in them must not save. --}}
                <div class="border-b border-gray-100 p-4 dark:border-gray-700">
                    <h3 class="{{ $heading }}"><span class="{{ $pill }}">{{ __('Step 1') }}</span> {{ __('Type the first number') }}</h3>
                    <p class="{{ $note }}">{{ __('The bills below count up from it: 001, 002, 003. No sequence? Skip this and type in the boxes.') }}</p>
                    <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                        <input type="text" data-rfp-start maxlength="60" autocomplete="off" placeholder="{{ __('First RFP number') }}" aria-label="{{ __('First RFP number') }}" class="work-input sm:!w-72">
                        <x-work.button type="button" variant="secondary" data-rfp-fill>{{ __('Fill in sequence') }}</x-work.button>
                    </div>
                </div>

                <div class="flex flex-wrap items-end justify-between gap-3 border-b border-gray-100 p-4 dark:border-gray-700">
                    <div>
                        <h3 class="{{ $heading }}"><span class="{{ $pill }}">{{ __('Step 2') }}</span> {{ __('Check each bill’s number') }}</h3>
                        <p class="{{ $note }}">{{ __('Change any that is wrong. An empty box is skipped.') }}</p>
                    </div>
                    <input type="search" data-rfp-search placeholder="{{ __('Search bill number or trucker…') }}" aria-label="{{ __('Search bills') }}" class="work-input sm:!w-72">
                </div>

                @if ($total > $bills->count())
                    <p role="status" class="px-4 pt-3 text-sm text-amber-800 dark:text-amber-200">{{ __('Showing :shown of :total bills. Save these to see the rest.', ['shown' => $bills->count(), 'total' => $total]) }}</p>
                @endif

                <div aria-hidden="true" class="{{ $grid }} hidden border-b border-gray-100 text-[11px] font-semibold uppercase tracking-wider text-gray-500 lg:!grid dark:border-gray-700 dark:text-gray-400">
                    <span>{{ __('Bill') }}</span>
                    <span>{{ __('Trucker') }}</span>
                    <span class="text-right">{{ __('Total') }}</span>
                    <span>{{ __('Status') }}</span>
                    <span>{{ __('RFP number') }}</span>
                </div>

                <form method="POST" action="{{ route('bills.rfp.store') }}" data-rfp-form
                      data-confirm="{{ __('Save the RFP numbers you typed?') }}" data-confirm-title="{{ __('Save RFP numbers?') }}" data-confirm-yes="{{ __('Save') }}">
                    @csrf

                    <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach ($bills as $bill)
                            <li data-row data-find="{{ mb_strtolower($bill->number . ' ' . $bill->company_name) }}" data-status-key="{{ $bill->status }}"
                                class="{{ $grid }} data-[dirty=true]:bg-indigo-50 dark:data-[dirty=true]:bg-indigo-900/20">
                                <p class="font-semibold text-gray-900 dark:text-white">{{ $bill->number }}</p>
                                <p class="order-3 col-span-2 truncate text-sm text-gray-600 lg:order-none lg:col-span-1 dark:text-gray-300">{{ $bill->company_name }}</p>
                                <p class="text-right font-semibold tabular-nums text-gray-900 dark:text-white">₱{{ number_format((float) $bill->total, 2) }}</p>
                                <div class="order-4 col-span-2 lg:order-none lg:col-span-1">
                                    <x-work.status :status="$bill->status" :label="\App\Support\BillFlow::STATUSES[$bill->status]" />
                                </div>
                                <input type="text" name="rfp[{{ $bill->id }}]" maxlength="60" value="{{ old('rfp.' . $bill->id) }}" autocomplete="off"
                                       aria-label="{{ __('RFP number of :number', ['number' => $bill->number]) }}" placeholder="{{ __('RFP number') }}"
                                       class="work-input order-5 col-span-2 lg:order-none lg:col-span-1">
                            </li>
                        @endforeach
                    </ul>

                    <p data-rfp-empty class="hidden p-8 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('No bills match.') }}</p>

                    <div class="sticky bottom-0 z-20 flex flex-wrap items-center justify-between gap-3 rounded-b-2xl border-t border-gray-100 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-800">
                        <div>
                            <h3 class="{{ $heading }}"><span class="{{ $pill }}">{{ __('Step 3') }}</span> {{ __('Save') }}</h3>
                            <p class="{{ $note }}"><span data-rfp-count>0</span> {{ __('typed. A bill that is For process moves to For release.') }}</p>
                        </div>
                        <x-work.button class="w-full sm:w-auto">{{ __('Save RFP numbers') }}</x-work.button>
                    </div>
                </form>
            </div>
        @endif
    </div>

    @push('scripts')
        <x-page-module name="bill-rfp" />
    @endpush
</x-app-layout>
