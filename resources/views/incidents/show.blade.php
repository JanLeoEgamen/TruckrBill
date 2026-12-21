<x-app-layout>
    @php
        $type = __(\App\Models\Incident::TYPES[$incident->type]);
        $when = fn (string $date) => \Illuminate\Support\Carbon::parse($date)->format('M j, Y, g:i A');
        $open = $incident->status === 'open';
        $canResolve = auth()->user()->can('resolve incidents');

        // What the top card says about it, in the order someone asks.
        $details = array_filter([
            __('Happened') => $when($incident->happened_at),
            __('Place') => $incident->location,
            __('Store') => $incident->store_name,
            __('GL account') => $seesCharges ? trim($incident->gl_account_number . ' ' . $incident->gl_account_name) : null,
            __('Reported by') => (trim((string) $incident->reporter_name) ?: '—') . ' · ' . $when($incident->created_at),
        ]);
    @endphp

    <x-slot name="header">
        <x-page-header title="{{ $type }}">
            <x-work.button variant="secondary" :href="route('incidents.index')">{{ __('All incidents') }}</x-work.button>
        </x-page-header>
    </x-slot>

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        {{-- The same shape as a bill: the facts at the left, what to do and the money at the right. --}}
        <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <x-work.card>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xl font-semibold text-gray-900 dark:text-white">{{ $incident->plate_number }}</p>
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $incident->company_name }}</p>
                        </div>
                        <x-work.status :status="$incident->status" :label="\App\Models\Incident::STATUSES[$incident->status]" />
                    </div>

                    <dl class="mt-4 grid grid-cols-1 gap-4 border-t border-gray-100 pt-4 sm:grid-cols-2 dark:border-gray-700">
                        @foreach ($details as $label => $value)
                            <div class="min-w-0">
                                <dt class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                                <dd class="mt-0.5 break-words text-sm text-gray-900 dark:text-white">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>

                    <div class="mt-4 rounded-2xl bg-gray-50 p-4 dark:bg-gray-700/50">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('What happened') }}</p>
                        <p class="mt-1 whitespace-pre-line break-words text-gray-900 dark:text-white">{{ $incident->description }}</p>
                    </div>

                    @if ($canOpenTrip)
                        <div class="mt-4">
                            <x-work.button variant="secondary" :href="route('trips.show', $incident->trip_id)">{{ __('Open the trip') }}</x-work.button>
                        </div>
                    @endif
                </x-work.card>

                @if ($photos)
                    <x-work.card :title="__('Photos') . ' (' . count($photos) . ')'">
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                            @foreach ($photos as $i => $path)
                                <x-work.file-preview :name="'incident-photo-' . $i" :url="route('incidents.photo', [$incident->id, $i])"
                                    height="h-36" fit="object-cover" :title="__('Photo') . ' ' . ($i + 1)" />
                            @endforeach
                        </div>
                    </x-work.card>
                @endif

                @if (! $open)
                    <x-work.card :title="__('What was done')">
                        <p class="whitespace-pre-line break-words text-gray-900 dark:text-white">{{ $incident->resolution }}</p>
                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ trim((string) $incident->resolver_name) ?: '—' }} · {{ $when($incident->resolved_at) }}</p>
                        @if ($canResolve)
                            <form method="POST" action="{{ route('incidents.reopen', $incident->id) }}" class="mt-4"
                                  data-confirm="{{ __('The note of what was done is cleared.') }}" data-confirm-title="{{ __('Open it again?') }}" data-confirm-yes="{{ __('Open again') }}">
                                @csrf
                                <x-work.button variant="secondary">{{ __('Open again') }}</x-work.button>
                            </form>
                        @endif
                    </x-work.card>
                @endif
            </div>

            <div class="space-y-4">
                @if ($open && ! $canResolve)
                    <x-work.hint :title="__('What happens next.')">{{ __('Logistics follows it up and writes what was done.') }}</x-work.hint>
                @endif

                @if ($seesCharges && ($charges->isNotEmpty() || auth()->user()->can('adjust bills')))
                    @php
                        $onBill = function ($charge) use ($incident) {
                            if ($charge->bill_id) {
                                return ['text' => __('On bill :number', ['number' => $charge->bill_number]), 'url' => route('bills.show', $charge->bill_id)];
                            }

                            return ['text' => match (true) {
                                (int) $incident->trip_trucker_id !== (int) $incident->trucker_id => __('Not billed: the trip was given to another company.'),
                                $incident->trip_status === 'cancelled' => __('Not billed: the trip was cancelled.'),
                                $incident->trip_bill_id !== null => __('Not on the bill. Remove it and add it again.'),
                                default => __('Waiting for the trip to be billed.'),
                            }];
                        };
                        $net = round((float) $charges->sum('amount'), 2);
                    @endphp
                    <x-work.card :title="__('Bill charges')">
                        @if ($charges->isEmpty())
                            <p class="mb-3 text-sm text-gray-500 dark:text-gray-400">
                                {{ $incident->trip_bill_id !== null
                                    ? __('No charges. One added here goes straight onto the bill of this trip.')
                                    : __('No charges. One added here waits until the trip is billed.') }}
                            </p>
                        @endif

                        <x-work.charges :charges="$charges" :store="route('incidents.charges.store', $incident->id)" :note="$onBill" :accounts="$glAccounts" :selected="$incident->gl_account_id"
                                        :destroy="fn ($charge) => route('incidents.charges.destroy', [$incident->id, $charge->id])"
                                        :intro="__('It goes on the bill of this trip, or waits until the trip is billed. No VAT or withholding tax is worked out on it.')" />

                        @if ($charges->count() > 1)
                            <div class="mt-3 flex items-baseline justify-between gap-3 border-t border-gray-100 pt-3 text-gray-900 dark:border-gray-700 dark:text-white">
                                <p class="text-sm font-semibold">{{ __('Net charges') }}</p>
                                <p class="text-lg font-bold tabular-nums">{{ ($net < 0 ? '−' : '+') . '₱' . number_format(abs($net), 2) }}</p>
                            </div>
                        @endif
                    </x-work.card>
                @endif
            </div>
        </div>

        {{-- Floats at the bottom (<x-work.action-bar>), last in the container; the dialog is drawn after it. --}}
        @if ($open && $canResolve)
            <x-work.action-bar :title="__('When it is dealt with, write what was done.')">
                <x-work.dialog part="trigger" name="resolve-incident" variant="primary" class="w-full" :title="__('Mark as resolved')" :action="route('incidents.resolve', $incident->id)" />
            </x-work.action-bar>

            <x-work.dialog part="modal" name="resolve-incident" variant="primary" :title="__('Mark as resolved')" :action="route('incidents.resolve', $incident->id)"
                           :intro="__('The trucker is told, with what you write here.')">
                <x-work.field :label="__('What was done?')">
                    <textarea name="resolution" required maxlength="1000" rows="4" class="work-input">{{ old('_dialog') === 'resolve-incident' ? old('resolution') : '' }}</textarea>
                </x-work.field>
            </x-work.dialog>
        @endif
    </div>
</x-app-layout>
