<x-app-layout>
    @php
        $flow = \App\Support\BillFlow::class;
        $at = array_search($bill->status, $flow::PATH, true);
        $at = $bill->status === 'closed' ? count($flow::PATH) : ($at === false ? -1 : $at);
        $money = fn ($amount) => '₱' . number_format((float) $amount, 2);
        $canOpenTrips = auth()->user()->canAny(['view trips', 'confirm trips']);
        // The history goes under whichever side is shorter, so the two columns end near each other.
        $historyBelowTrips = $trips->count() <= 4;
    @endphp

    <x-slot name="header">
        <x-page-header title="{{ $bill->number }}">
            @if ($canRequestAdjustment)
                <x-work.button variant="secondary" :href="route('adjustments.create', ['bill' => $bill->id])">{{ __('Request an adjustment') }}</x-work.button>
            @endif
            <x-work.button variant="secondary" :href="route('bills.index')">{{ __('Back to bills') }}</x-work.button>
        </x-page-header>
    </x-slot>

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.card>
            <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-lg font-semibold text-gray-900 dark:text-white">{{ $bill->company_name }}</p>
                    @if ($bill->charging_company)
                        <p class="text-sm text-gray-700 dark:text-gray-300">{{ __('Charged to') }} {{ $bill->charging_company }}</p>
                    @endif
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Trips of') }} {{ \Illuminate\Support\Carbon::parse($bill->period_start)->format('M j') }} – {{ \Illuminate\Support\Carbon::parse($bill->period_end)->format('M j, Y') }}</p>
                </div>
                <div class="flex flex-col items-start gap-1 sm:items-end">
                    <p class="text-2xl font-bold tabular-nums text-gray-900 dark:text-white">{{ $money($bill->total) }}</p>
                    <x-work.status :status="$bill->status" :label="$flow::STATUSES[$bill->status]" />
                </div>
            </div>

            @if ($at >= 0)
                <x-work.progress :steps="array_map(fn ($s) => $flow::STATUSES[$s], $flow::PATH)" :current="$at" />
            @endif

            @if ($bill->reason)
                <p class="mt-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-900/30 dark:text-amber-200">{{ $bill->reason }}</p>
            @endif
        </x-work.card>

        <x-work.hint :title="$steps ? __('Your turn.') : __('What happens next.')" :turn="(bool) $steps">
            {{ __(($steps ? ($flow::TODO[$bill->status] ?? null) : null) ?? $flow::HINTS[$bill->status]) }}
        </x-work.hint>

        {{-- Three blocks, not two columns: a phone always reads trips, amount, history. --}}
        <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-3 lg:grid-rows-[auto_1fr]">
            <div class="min-w-0 space-y-4 lg:col-span-2 lg:col-start-1 lg:row-start-1 {{ $historyBelowTrips ? '' : 'lg:row-span-2' }}">
                <x-work.card :title="__('Trips') . ' (' . $trips->count() . ')'">
                    @if ($editable)
                        <p class="mb-2 text-sm text-gray-500 dark:text-gray-400">{{ __('Fix a rate (press Change rate), remove a trip that should not be here, or add an adjustment. Then press Resubmit.') }}</p>
                    @elseif ($rateEditable)
                        <p class="mb-2 text-sm text-gray-500 dark:text-gray-400">{{ __('A rate can still be changed here, before the trucker confirms the bill. A dot on a trip means its trucker asked for another rate.') }}</p>
                    @endif

                    <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                        @forelse ($trips as $trip)
                            <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                                <div>
                                    <p class="font-medium text-gray-900 dark:text-white">
                                        @if ($canOpenTrips)
                                            <a href="{{ route('trips.show', $trip->id) }}" class="underline decoration-indigo-300 underline-offset-4 hover:text-indigo-700 dark:hover:text-indigo-300">{{ \Illuminate\Support\Carbon::parse($trip->delivery_date)->format('M j') }} · {{ $trip->plate_number }}</a>
                                        @else
                                            {{ \Illuminate\Support\Carbon::parse($trip->delivery_date)->format('M j') }} · {{ $trip->plate_number }}
                                        @endif
                                    </p>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $trip->depot_name }} · {{ trans_choice(':count stop|:count stops', $trip->stops_count) }}</p>
                                </div>

                                @if ($rateEditable)
                                    @php
                                        $asked = $trip->requested_rate !== null;
                                    @endphp
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="mr-1 font-semibold tabular-nums text-gray-900 dark:text-white">{{ $money($trip->rate) }}</p>

                                        {{-- One quiet button per trip. A request shows as a dot on it; the choices are in the dialog, one step at a time. --}}
                                        <x-work.button type="button" variant="secondary" aria-haspopup="dialog" x-on:click="$dispatch('open-modal', 'rate-{{ $trip->id }}')">
                                            @if ($asked)
                                                <span class="h-2 w-2 rounded-full bg-amber-500" aria-hidden="true"></span>
                                                {{ __('Rate request') }}
                                            @else
                                                {{ __('Change rate') }}
                                            @endif
                                        </x-work.button>

                                        @if ($editable)
                                            <form method="POST" action="{{ route('bills.trips.destroy', [$bill->id, $trip->id]) }}"
                                                  data-confirm="{{ __('The trip of :date is taken off this bill. It can be billed again.', ['date' => \Illuminate\Support\Carbon::parse($trip->delivery_date)->format('M j')]) }}"
                                                  data-confirm-title="{{ __('Remove this trip?') }}" data-confirm-yes="{{ __('Remove') }}" data-confirm-danger>
                                                @csrf
                                                @method('DELETE')
                                                <x-work.button variant="danger">{{ __('Remove') }}</x-work.button>
                                            </form>
                                        @endif
                                    </div>

                                    <x-ui.modal :name="'rate-' . $trip->id" size="md">
                                        <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-6 py-4 dark:border-gray-700">
                                            <div>
                                                <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ $asked ? __('Rate request') : __('Change rate') }}</h3>
                                                <p class="text-sm text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Carbon::parse($trip->delivery_date)->format('M j') }} · {{ $trip->plate_number }}</p>
                                            </div>
                                            <button type="button" x-on:click="show = false"
                                                    class="rounded-full border border-gray-200 p-2.5 text-gray-500 transition hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white">
                                                <span class="sr-only">{{ __('Close') }}</span>
                                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6L6 18M6 6l12 12" /></svg>
                                            </button>
                                        </div>

                                        <div class="space-y-4 whitespace-normal p-6 text-left font-normal">
                                            @if ($asked)
                                                <div class="grid grid-cols-2 gap-3 text-center">
                                                    <div class="rounded-xl border border-gray-200 p-3 dark:border-gray-700">
                                                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Rate now') }}</p>
                                                        <p class="text-lg font-bold tabular-nums text-gray-900 dark:text-white">{{ $money($trip->rate) }}</p>
                                                    </div>
                                                    <div class="rounded-xl border border-amber-300 bg-amber-50 p-3 dark:border-amber-700 dark:bg-amber-900/30">
                                                        <p class="text-xs text-amber-800 dark:text-amber-200">{{ __('Trucker asks') }}</p>
                                                        <p class="text-lg font-bold tabular-nums text-amber-900 dark:text-amber-100">{{ $money($trip->requested_rate) }}</p>
                                                    </div>
                                                </div>

                                                @if ($trip->rate_request_reason)
                                                    <p class="rounded-xl bg-gray-50 p-3 text-sm text-gray-700 dark:bg-gray-700/50 dark:text-gray-200">{{ $trip->rate_request_reason }}</p>
                                                @endif

                                                <form method="POST" action="{{ route('bills.trips.rate', [$bill->id, $trip->id]) }}" class="grid grid-cols-2 gap-3">
                                                    @csrf
                                                    <x-work.button name="rate" :value="$trip->rate" variant="secondary">{{ __('Keep :rate', ['rate' => $money($trip->rate)]) }}</x-work.button>
                                                    <x-work.button name="rate" :value="$trip->requested_rate">{{ __('Accept :rate', ['rate' => $money($trip->requested_rate)]) }}</x-work.button>
                                                </form>

                                                <details class="group text-sm">
                                                    <summary class="cursor-pointer select-none font-semibold text-indigo-700 dark:text-indigo-300">{{ __('Or set another amount') }}</summary>
                                                    <form method="POST" action="{{ route('bills.trips.rate', [$bill->id, $trip->id]) }}" class="mt-3 flex gap-2">
                                                        @csrf
                                                        <input type="number" step="0.01" min="1" name="rate" max="{{ \App\Models\Trip::MAX_RATE }}" value="{{ $trip->rate }}" required aria-label="{{ __('Rate') }}" class="work-input">
                                                        <x-work.button variant="secondary">{{ __('Save rate') }}</x-work.button>
                                                    </form>
                                                </details>
                                            @else
                                                <form method="POST" action="{{ route('bills.trips.rate', [$bill->id, $trip->id]) }}" class="space-y-4">
                                                    @csrf
                                                    <x-work.field :label="__('Rate (₱)')" :hint="__('The bill total is worked out again.')">
                                                        <input type="number" step="0.01" min="1" name="rate" max="{{ \App\Models\Trip::MAX_RATE }}" value="{{ $trip->rate }}" required class="work-input">
                                                    </x-work.field>
                                                    <div class="flex justify-end gap-3">
                                                        <x-work.button type="button" variant="secondary" x-on:click="show = false">{{ __('Cancel') }}</x-work.button>
                                                        <x-work.button>{{ __('Save rate') }}</x-work.button>
                                                    </div>
                                                </form>
                                            @endif
                                        </div>
                                    </x-ui.modal>
                                @else
                                    <p class="font-semibold tabular-nums text-gray-900 dark:text-white">{{ $money($trip->rate) }}</p>
                                @endif

                                {{-- The trucker asked for another rate on the trip: answered here, while the bill can still be changed. --}}
                                @if ($trip->requested_rate !== null && ! $rateEditable && in_array($bill->status, ['waiting_trucker', 'returned', 'for_logistics'], true))
                                    <p class="w-full rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-900/30 dark:text-amber-200">
                                        <strong>{{ __('Rate request: :asked instead of :rate.', ['asked' => $money($trip->requested_rate), 'rate' => $money($trip->rate)]) }}</strong>
                                        {{ $trip->rate_request_reason }}
                                    </p>
                                @endif

                                {{-- What the depot kept with each store. Folded, so a long bill stays short. --}}
                                @if ($files = $documents->get($trip->id))
                                    <details class="w-full">
                                        <summary class="inline-flex min-h-10 cursor-pointer select-none items-center gap-2 text-sm font-semibold text-indigo-700 dark:text-indigo-300">{{ trans_choice(':count file from the stores|:count files from the stores', $files->count()) }}</summary>
                                        <div class="space-y-2 pb-1 pt-1">
                                            @foreach ($files->groupBy('trip_stop_id') as $stopFiles)
                                                <div>
                                                    <p class="mb-1 text-xs text-gray-500 dark:text-gray-400">{{ $stopFiles->first()->store_name }}@foreach ($stopFiles->whereNotNull('type_name')->countBy('type_name') as $kind => $count) · {{ $kind }} ×{{ $count }}@endforeach</p>
                                                    <div class="flex flex-wrap gap-2">
                                                        @foreach ($stopFiles as $file)
                                                            <x-work.file-chip :url="route('bills.documents.show', [$bill->id, $file->id])" :path="$file->path" :name="$file->name" />
                                                        @endforeach
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </details>
                                @else
                                    <p class="w-full text-xs text-gray-500 dark:text-gray-400">{{ __('No files from the stores.') }}</p>
                                @endif
                            </li>
                        @empty
                            <li class="py-3 text-sm text-gray-500 dark:text-gray-400">{{ __('No trips on this bill. See the history for what was on it.') }}</li>
                        @endforelse
                    </ul>

                    @if ($editable)
                        <form method="POST" action="{{ route('bills.adjustment', $bill->id) }}" class="mt-3 flex flex-wrap gap-2 border-t border-gray-100 pt-3 dark:border-gray-700">
                            @csrf
                            <input type="number" step="0.01" name="adjustment_amount" value="{{ $bill->adjustment_amount }}" required aria-label="{{ __('Adjustment') }}" class="work-input !w-36">
                            <input type="text" name="adjustment_remarks" value="{{ $bill->adjustment_remarks }}" maxlength="500" placeholder="{{ __('What is the adjustment for?') }}" aria-label="{{ __('Adjustment remarks') }}" class="work-input !w-64">
                            <x-work.button variant="secondary">{{ __('Save adjustment') }}</x-work.button>
                            <p class="w-full text-xs text-gray-500 dark:text-gray-400">{{ __('An adjustment is recorded beside the total. It does not change the total or the tax.') }}</p>
                        </form>
                    @endif
                </x-work.card>
            </div>

            <div class="min-w-0 lg:col-start-3 lg:row-start-1 {{ $historyBelowTrips ? 'lg:row-span-2' : '' }}">
                <x-work.card :title="__('Amount')">
                    <dl class="space-y-2 text-sm text-gray-600 dark:text-gray-300">
                        <div class="flex justify-between gap-3"><dt>{{ $bill->is_vat ? __('VATable amount') : __('VAT exempt amount') }}</dt><dd class="tabular-nums">{{ $money($bill->subtotal) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt>{{ $bill->is_vat ? __('VAT :rate%', ['rate' => (float) $bill->vat_rate]) : __('VAT (exempt trucker)') }}</dt><dd class="tabular-nums">{{ $money($bill->vat_amount) }}</dd></div>
                    </dl>

                    @if ($charges->isNotEmpty() || auth()->user()->can('adjust bills'))
                        <div class="mt-3 border-t border-gray-100 pt-3 dark:border-gray-700">
                            @if ($charges->isNotEmpty())
                                <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Charges') }}</p>
                            @endif

                            @php
                                $seesIncidents = auth()->user()->canAny(['view incidents', 'report incidents', 'resolve incidents']);
                                $seesAdjustments = auth()->user()->canAny(['view adjustments', 'request adjustments', 'approve-first adjustments', 'approve-final adjustments']);
                                $fromIncident = fn ($charge) => $charge->incident_id ? [
                                    'text' => __('Incident: :type', ['type' => __(\App\Models\Incident::TYPES[$charge->incident_type])]),
                                    'url' => $seesIncidents ? route('incidents.show', $charge->incident_id) : null,
                                ] : ($charge->adjustment_id ? [
                                    'text' => __('Billing adjustment #:id', ['id' => $charge->adjustment_id]),
                                    'url' => $seesAdjustments ? route('adjustments.show', $charge->adjustment_id) : null,
                                ] : null);
                            @endphp
                            <x-work.charges :charges="$charges" :store="route('bills.charges.store', $bill->id)" :note="$fromIncident" :accounts="$glAccounts"
                                            :destroy="fn ($charge) => route('bills.charges.destroy', [$bill->id, $charge->id])" :locked="fn ($charge) => (bool) $charge->adjustment_id"
                                            :intro="__('It changes the total. No VAT or withholding tax is worked out on it.')" />
                        </div>
                    @endif

                    <dl class="mt-3 rounded-2xl border border-indigo-200 bg-indigo-50 p-4 dark:border-indigo-400/30 dark:bg-indigo-400/10">
                        <div class="flex items-baseline justify-between gap-3 text-gray-900 dark:text-white"><dt class="text-base font-semibold">{{ __('Total') }}</dt><dd class="text-2xl font-bold tabular-nums">{{ $money($bill->total) }}</dd></div>
                        <div class="mt-2 flex justify-between gap-3 border-t border-indigo-200 pt-2 text-xs text-gray-600 dark:border-indigo-400/30 dark:text-gray-300"><dt>{{ __('Withholding tax :rate%', ['rate' => (float) $bill->wtax_rate]) }}</dt><dd class="tabular-nums">{{ $money($bill->wtax_amount) }}</dd></div>
                    </dl>

                    {{-- The bill on paper: the same small menu as a row of the Bills list. Print opens a new tab and the files download: none of them is fetched by the soft navigation. --}}
                    @php
                        $menuIcon = 'h-5 w-5 shrink-0';
                        $menuItem = 'flex min-h-11 items-center gap-3 rounded-lg px-3 text-sm font-medium text-gray-700 hover:bg-gray-100 focus:outline-none focus-visible:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700 dark:focus-visible:bg-gray-700';
                    @endphp
                    <div class="relative mt-3" x-data="{ open: false }" x-on:keydown.escape="open = false">
                        <x-work.button type="button" variant="secondary" class="w-full" x-on:click="open = ! open" x-on:click.outside="open = false" x-bind:aria-expanded="open.toString()" aria-controls="bill-download-menu">
                            <svg class="{{ $menuIcon }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11"/><path d="m7 10 5 5 5-5"/><path d="M5 20h14"/></svg>
                            {{ __('Print or download') }}
                            <svg class="h-4 w-4 transition-transform" x-bind:class="open ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                        </x-work.button>
                        <div id="bill-download-menu" x-show="open" x-cloak x-transition.opacity.duration.150ms class="absolute left-0 top-full z-30 mt-1 w-56 rounded-xl bg-white p-1 shadow-card-lift ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                            <a href="{{ route('bills.print', $bill->id) }}" target="_blank" rel="noopener" data-soft-nav="off" x-on:click="open = false" class="{{ $menuItem }}"><svg class="{{ $menuIcon }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 9V4h10v5"/><path d="M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2"/><path d="M7 14h10v6H7z"/></svg>{{ __('Print') }}</a>
                            <a href="{{ route('bills.pdf', $bill->id) }}" data-soft-nav="off" x-on:click="open = false" class="{{ $menuItem }}"><svg class="{{ $menuIcon }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 15h6M9 18h4"/></svg>{{ __('Download PDF') }}</a>
                            <a href="{{ route('bills.excel', $bill->id) }}" data-soft-nav="off" x-on:click="open = false" class="{{ $menuItem }}"><svg class="{{ $menuIcon }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M3 15h18M9 4v16"/></svg>{{ __('Download Excel') }}</a>
                        </div>
                    </div>

                    @if ((float) $bill->adjustment_amount !== 0.0)
                        <dl class="mt-3 text-sm text-gray-600 dark:text-gray-300">
                            <div class="flex justify-between gap-3"><dt>{{ __('Adjustment') }}</dt><dd class="tabular-nums">{{ $money($bill->adjustment_amount) }}</dd></div>
                        </dl>
                        <p class="mt-1 break-words text-xs text-gray-500 dark:text-gray-400">{{ $bill->adjustment_remarks }}</p>
                    @endif

                    @can('process bills')
                        @if (! $bill->rfp_number && $bill->status !== 'for_process' && in_array($bill->status, $flow::RFP_STATUSES, true))
                            <a href="{{ route('bills.rfp') }}" class="mt-3 block text-sm font-semibold text-indigo-700 underline underline-offset-4 dark:text-indigo-300">{{ __('Add the RFP number') }}</a>
                        @endif
                    @endcan

                    @if ($bill->si_number || $bill->rfp_number)
                        <div class="mt-3 space-y-3 border-t border-gray-100 pt-3 text-sm text-gray-600 dark:border-gray-700 dark:text-gray-300">
                            <div class="min-w-0 space-y-1 break-words">
                                @if ($bill->si_number)
                                    <p>{{ __('Sales invoice') }} {{ $bill->si_number }}</p>
                                @endif
                                @if ($bill->rfp_number)
                                    <p>{{ __('RFP') }} {{ $bill->rfp_number }}</p>
                                @endif
                            </div>
                            @if ($files = \App\Models\Bill::invoiceFiles($bill))
                                @php $many = count($files) > 1; @endphp
                                @if ($many)
                                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __(':count files. Press one to see it large.', ['count' => count($files)]) }}</p>
                                @endif
                                <div class="{{ $many ? 'grid grid-cols-2 gap-2' : '' }}">
                                    @foreach ($files as $i => $path)
                                        {{-- An odd one out takes the whole first row, so the grid has no hole. --}}
                                        @php $wide = $many && $i === 0 && count($files) % 2 === 1; @endphp
                                        <x-work.file-preview :name="'invoice-file-' . $i" :url="route('bills.invoice-file', [$bill->id, $i])"
                                            :pdf="str_ends_with(strtolower($path), '.pdf')" :class="$wide ? 'col-span-2' : ''"
                                            :height="$many ? ($wide ? 'h-48' : 'h-36') : 'h-72'" :fit="$many ? 'object-cover object-top' : 'object-contain'"
                                            :title="__('Sales invoice') . ' ' . $bill->si_number . ($many ? ' (' . ($i + 1) . '/' . count($files) . ')' : '')" />
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif
                </x-work.card>

                @if ($adjustments->isNotEmpty())
                    <x-work.card class="mt-4" :title="__('Adjustment requests')">
                        <ul class="space-y-1 text-sm">
                            @foreach ($adjustments as $adjustment)
                                <li class="flex items-center justify-between gap-3">
                                    <a href="{{ route('adjustments.show', $adjustment->id) }}" class="min-w-0 truncate font-semibold tabular-nums underline decoration-indigo-300 underline-offset-4 {{ $adjustment->type === 'negative' ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white' }}">{{ ($adjustment->type === 'negative' ? '−' : '+') . '₱' . number_format((float) ($adjustment->final_amount ?? $adjustment->requested_amount), 2) }}</a>
                                    <x-work.status :status="$adjustment->status" :label="\App\Models\BillingAdjustment::STATUSES[$adjustment->status]" />
                                </li>
                            @endforeach
                        </ul>
                    </x-work.card>
                @endif
            </div>

            <div class="min-w-0 lg:row-start-2 {{ $historyBelowTrips ? 'lg:col-span-2 lg:col-start-1' : 'lg:col-start-3' }}">
                <x-work.card :title="__('History')">
                    @include('bills.partials.history', ['events' => $events, 'flow' => $flow])
                </x-work.card>
            </div>
        </div>

        {{-- The next step of this bill floats at the bottom (<x-work.action-bar>), last in the container. A step
             that asks for something opens a dialog, drawn after the bar (part="modal"), never inside it. --}}
        @if ($steps)
            <x-work.action-bar :title="__('Your next step')">
                @foreach ($steps as $step => $definition)
                    @if ($step === 'invoice')
                        <x-work.dialog part="trigger" name="step-invoice" variant="primary" :title="__($definition['label'])" :action="route('bills.invoice', $bill->id)" class="w-full" />
                    @elseif ($step === 'process')
                        <x-work.dialog part="trigger" name="step-process" variant="primary" :title="__($definition['label'])" :action="route('bills.process', $bill->id)" class="w-full" />
                    @elseif (isset($definition['reason']))
                        <x-work.dialog part="trigger" :name="'step-' . $step" :variant="$definition['style'] ?? 'primary'" :title="__($definition['label'])" :action="route('bills.' . $step, $bill->id)" class="w-full" />
                    @else
                        <form method="POST" action="{{ route('bills.' . $step, $bill->id) }}"
                              data-confirm="{{ __(':number, :total.', ['number' => $bill->number, 'total' => $money($bill->total)]) }} {{ __($definition['ask']) }}"
                              data-confirm-title="{{ __($definition['label']) }}?" data-confirm-yes="{{ __($definition['label']) }}">
                            @csrf
                            <x-work.button class="w-full">{{ __($definition['label']) }}</x-work.button>
                        </form>
                    @endif
                @endforeach
            </x-work.action-bar>

                @foreach ($steps as $step => $definition)
                    @if ($step === 'invoice')
                        <x-work.dialog part="modal" name="step-invoice" variant="primary" upload nudge-on-file :title="__($definition['label'])" :intro="__($definition['intro'])" :action="route('bills.invoice', $bill->id)">
                            <x-work.steps :items="[
                                __('Write :total on your sales invoice.', ['total' => $money($bill->total)]),
                                __('Take a photo of every page, or save it as a PDF.'),
                                __('Type its number below and add the photos or files.'),
                            ]" />
                            <x-work.field :label="__('Sales invoice number')">
                                <input type="text" name="si_number" required maxlength="60" value="{{ old('si_number') }}" class="work-input">
                            </x-work.field>
                            <x-work.dropzone name="invoice" multiple :max="\App\Models\Bill::INVOICE_FILES_MAX" accept="image/jpeg,image/png,image/webp,application/pdf" :label="__('Photos of the invoice')" :hint="__('Press, or drop pictures or PDFs here. Up to :max files.', ['max' => \App\Models\Bill::INVOICE_FILES_MAX])" />
                        </x-work.dialog>
                    @elseif ($step === 'process')
                        <x-work.dialog part="modal" name="step-process" variant="primary" :title="__($definition['label'])" :intro="__($definition['intro'])" :action="route('bills.process', $bill->id)">
                            <x-work.field :label="__('RFP number from BOS')">
                                <input type="text" name="rfp_number" required maxlength="60" value="{{ old('rfp_number') }}" class="work-input">
                            </x-work.field>
                        </x-work.dialog>
                    @elseif (isset($definition['reason']))
                        <x-work.dialog part="modal" :name="'step-' . $step" :variant="$definition['style'] ?? 'primary'" :title="__($definition['label'])" :intro="__($definition['intro'])" :action="route('bills.' . $step, $bill->id)">
                            <x-work.field :label="__($definition['reason'])">
                                <textarea name="reason" required maxlength="500" rows="3" class="work-input">{{ old('_dialog') === 'step-' . $step ? old('reason') : '' }}</textarea>
                            </x-work.field>
                        </x-work.dialog>
                    @endif
                @endforeach
        @endif
    </div>
</x-app-layout>
