<x-app-layout>
    @php
        $flow = \App\Support\BillFlow::class;
        $at = array_search($bill->status, $flow::PATH, true);
        $at = $bill->status === 'closed' ? count($flow::PATH) : ($at === false ? -1 : $at);
        $money = fn ($amount) => '₱' . number_format((float) $amount, 2);
    @endphp

    <x-slot name="header">
        <x-page-header title="{{ $bill->number }}">
            <x-work.button variant="secondary" :href="route('bills.index')">{{ __('All bills') }}</x-work.button>
        </x-page-header>
    </x-slot>

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.card>
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    <span class="font-semibold text-gray-900 dark:text-white">{{ $bill->company_name }}</span>
                    · {{ __('Trips of') }} {{ \Illuminate\Support\Carbon::parse($bill->period_start)->format('M j') }} – {{ \Illuminate\Support\Carbon::parse($bill->period_end)->format('M j, Y') }}
                </p>
                <x-work.status :status="$bill->status" :label="$flow::STATUSES[$bill->status]" />
            </div>

            @if ($at >= 0)
                <x-work.progress :steps="array_map(fn ($s) => $flow::STATUSES[$s], $flow::PATH)" :current="$at" />
            @endif

            @if ($bill->reason)
                <p class="mt-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-900/30 dark:text-amber-200">{{ $bill->reason }}</p>
            @endif
        </x-work.card>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <x-work.card :title="__('Trips') . ' (' . $trips->count() . ')'">
                    <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                        @forelse ($trips as $trip)
                            <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                                <div>
                                    <p class="font-medium text-gray-900 dark:text-white">
                                        {{ \Illuminate\Support\Carbon::parse($trip->delivery_date)->format('M j') }} · {{ $trip->plate_number }}
                                    </p>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $trip->depot_name }} · {{ trans_choice(':count stop|:count stops', $trip->stops_count) }}</p>
                                </div>

                                @if ($editable)
                                    <div class="flex flex-wrap items-center gap-2">
                                        <form method="POST" action="{{ route('bills.trips.rate', [$bill->id, $trip->id]) }}" class="flex gap-2">
                                            @csrf
                                            <input type="number" step="0.01" min="1" name="rate" value="{{ $trip->rate }}" required aria-label="{{ __('Rate') }}" class="work-input !w-32">
                                            <x-work.button variant="secondary">{{ __('Save rate') }}</x-work.button>
                                        </form>
                                        <form method="POST" action="{{ route('bills.trips.destroy', [$bill->id, $trip->id]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-work.button variant="danger">{{ __('Remove') }}</x-work.button>
                                        </form>
                                    </div>
                                @else
                                    <p class="font-semibold tabular-nums text-gray-900 dark:text-white">{{ $money($trip->rate) }}</p>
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
                        </form>
                    @endif
                </x-work.card>

                @if ($steps)
                    <x-work.card :title="__('Your next step')">
                        <div class="space-y-4">
                            @foreach ($steps as $step => $definition)
                                @if (isset($definition['reason']))
                                    <details>
                                        <summary class="cursor-pointer text-sm font-medium {{ ($definition['style'] ?? '') === 'danger' ? 'text-red-600 dark:text-red-400' : 'text-indigo-700 dark:text-indigo-300' }}">{{ __($definition['label']) }}</summary>
                                        <form method="POST" action="{{ route('bills.' . $step, $bill->id) }}" class="mt-2 space-y-2">
                                            @csrf
                                            <textarea name="reason" required maxlength="500" rows="2" placeholder="{{ __($definition['reason']) }}" aria-label="{{ __($definition['reason']) }}" class="work-input"></textarea>
                                            <x-work.button :variant="$definition['style'] ?? 'primary'">{{ __($definition['label']) }}</x-work.button>
                                        </form>
                                    </details>
                                @else
                                    <form method="POST" action="{{ route('bills.' . $step, $bill->id) }}" class="space-y-2" @if ($step === 'invoice') enctype="multipart/form-data" @endif>
                                        @csrf
                                        @if ($step === 'invoice')
                                            <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('Write this total on your invoice:') }} <strong class="tabular-nums">{{ $money($bill->total) }}</strong></p>
                                            <input type="text" name="si_number" required maxlength="60" placeholder="{{ __('Sales invoice number') }}" aria-label="{{ __('Sales invoice number') }}" class="work-input">
                                            <input type="file" name="invoice" required accept="image/*,application/pdf" aria-label="{{ __('Photo of the invoice') }}" class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-full file:border-0 file:bg-accent file:px-4 file:py-2 file:text-sm file:font-semibold file:text-accent-on dark:text-gray-300">
                                        @endif
                                        @if ($step === 'process')
                                            <input type="text" name="rfp_number" required maxlength="60" placeholder="{{ __('RFP number from BOS') }}" aria-label="{{ __('RFP number from BOS') }}" class="work-input">
                                        @endif
                                        <x-work.button class="w-full sm:w-auto">{{ __($definition['label']) }}</x-work.button>
                                    </form>
                                @endif
                            @endforeach
                        </div>
                    </x-work.card>
                @endif
            </div>

            <div class="space-y-4">
                <x-work.card :title="__('Amount')">
                    <dl class="space-y-2 text-sm text-gray-600 dark:text-gray-300">
                        <div class="flex justify-between"><dt>{{ $bill->is_vat ? __('VATable amount') : __('VAT exempt amount') }}</dt><dd class="tabular-nums">{{ $money($bill->subtotal) }}</dd></div>
                        <div class="flex justify-between"><dt>{{ $bill->is_vat ? __('VAT :rate%', ['rate' => (float) $bill->vat_rate]) : __('VAT (exempt trucker)') }}</dt><dd class="tabular-nums">{{ $money($bill->vat_amount) }}</dd></div>
                        <div class="flex justify-between border-t border-gray-100 pt-2 text-lg font-bold text-gray-900 dark:border-gray-700 dark:text-white"><dt>{{ __('Total') }}</dt><dd class="tabular-nums">{{ $money($bill->total) }}</dd></div>
                        <div class="flex justify-between text-xs"><dt>{{ __('Withholding tax :rate%', ['rate' => (float) $bill->wtax_rate]) }}</dt><dd class="tabular-nums">{{ $money($bill->wtax_amount) }}</dd></div>
                        @if ((float) $bill->adjustment_amount !== 0.0)
                            <div class="flex justify-between"><dt>{{ __('Adjustment') }}</dt><dd class="tabular-nums">{{ $money($bill->adjustment_amount) }}</dd></div>
                            <p class="text-xs">{{ $bill->adjustment_remarks }}</p>
                        @endif
                    </dl>

                    @if ($bill->si_number)
                        <p class="mt-3 border-t border-gray-100 pt-3 text-sm text-gray-600 dark:border-gray-700 dark:text-gray-300">
                            {{ __('Sales invoice') }} {{ $bill->si_number }}
                            @if ($bill->si_path)
                                · <a href="{{ route('bills.invoice-file', $bill->id) }}" target="_blank" rel="noopener" class="font-medium text-indigo-600 underline dark:text-indigo-400">{{ __('View file') }}</a>
                            @endif
                        </p>
                    @endif
                    @if ($bill->rfp_number)
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ __('RFP') }} {{ $bill->rfp_number }}</p>
                    @endif
                </x-work.card>

                <x-work.card :title="__('History')">
                    <ol class="space-y-3">
                        @foreach ($events as $event)
                            <li class="text-sm">
                                <p class="font-medium text-gray-900 dark:text-white">{{ __($event->action) }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ trim((string) $event->user_name) ?: __('App') }} · {{ \Illuminate\Support\Carbon::parse($event->created_at)->format('M j, g:i A') }}</p>
                                @if ($event->remarks)
                                    <p class="mt-0.5 break-words text-gray-600 dark:text-gray-300">{{ $event->remarks }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </x-work.card>
            </div>
        </div>
    </div>
</x-app-layout>
