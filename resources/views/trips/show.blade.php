<x-app-layout>
    @php
        $user = auth()->user();
        $open = in_array($trip->status, \App\Models\Trip::OPEN, true);
        $canEditStops = in_array($trip->status, ['pending', 'confirmed'], true) && $user->canAny(['manage trips', 'dispatch trips']);
        $delivering = $trip->status === 'dispatched' && $user->can('dispatch trips');
        $progress = ['Uploaded', 'Confirmed', 'Dispatched', 'Closed', 'Billed'];
        $at = match (true) {
            (bool) $trip->bill_id => 5,
            $trip->status === 'closed' => 4,
            $trip->status === 'dispatched' => 2,
            $trip->status === 'confirmed' => 1,
            $trip->status === 'cancelled' => -1,
            default => 0,
        };
    @endphp

    <x-slot name="header">
        <x-page-header title="{{ $trip->plate_number }}">
            <x-work.button variant="secondary" :href="route('trips.index')">{{ __('All trips') }}</x-work.button>
        </x-page-header>
    </x-slot>

    <div class="container mx-auto max-w-5xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-lg font-semibold text-gray-900 dark:text-white">{{ $trip->company_name }}</p>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ \Illuminate\Support\Carbon::parse($trip->delivery_date)->format('l, M j, Y') }}{{ $trip->call_time ? ' · ' . $trip->call_time : '' }}
                        · {{ $trip->depot_name }} · {{ $trip->truck_type }}
                    </p>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ __('Driver') }}: {{ $trip->driver_name ?: '—' }}{{ $trip->helper ? ' · ' . __('Helper') . ': ' . $trip->helper : '' }}
                        @if ($trip->total_boxes) · {{ number_format($trip->total_boxes) }} {{ __('boxes') }} @endif
                    </p>
                </div>
                <div class="text-right">
                    <p class="text-2xl font-bold tabular-nums {{ $trip->rate === null ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white' }}">
                        {{ $trip->rate === null ? __('No rate') : '₱' . number_format((float) $trip->rate, 2) }}
                    </p>
                    <x-work.status :status="$trip->status" :label="\App\Models\Trip::STATUSES[$trip->status]" />
                </div>
            </div>

            <div class="mt-5">
                <x-work.progress :steps="$progress" :current="$at" />
            </div>

            @if ($trip->reason)
                <p class="mt-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-900/30 dark:text-amber-200">
                    @if ($trip->status === 'rate_requested')
                        <strong>{{ __('Asks for') }} ₱{{ number_format((float) $trip->requested_rate, 2) }}.</strong>
                    @endif
                    {{ $trip->reason }}
                </p>
            @endif
        </x-work.card>

        {{-- The trucker's answer --}}
        @if ($trip->status === 'pending' && $user->can('confirm trips'))
            <x-work.card :title="__('Will you do this trip?')">
                <div class="space-y-3">
                    <form method="POST" action="{{ route('trips.confirm', $trip->id) }}">
                        @csrf
                        <x-work.button class="w-full sm:w-auto">{{ __('Confirm') }}</x-work.button>
                    </form>

                    <details>
                        <summary class="cursor-pointer text-sm font-medium text-indigo-700 dark:text-indigo-300">{{ __('Ask for a new rate') }}</summary>
                        <form method="POST" action="{{ route('trips.ask-rate', $trip->id) }}" class="mt-2 space-y-2">
                            @csrf
                            <input type="number" step="0.01" min="1" name="requested_rate" required placeholder="{{ __('New rate') }}" class="work-input" aria-label="{{ __('New rate') }}">
                            <textarea name="reason" required maxlength="500" rows="2" placeholder="{{ __('Why?') }}" class="work-input" aria-label="{{ __('Why?') }}"></textarea>
                            <x-work.button variant="secondary">{{ __('Send request') }}</x-work.button>
                        </form>
                    </details>

                    <details>
                        <summary class="cursor-pointer text-sm font-medium text-red-600 dark:text-red-400">{{ __('Decline') }}</summary>
                        <form method="POST" action="{{ route('trips.decline', $trip->id) }}" class="mt-2 space-y-2">
                            @csrf
                            <textarea name="reason" required maxlength="500" rows="2" placeholder="{{ __('Why can you not do it?') }}" class="work-input" aria-label="{{ __('Why can you not do it?') }}"></textarea>
                            <x-work.button variant="danger">{{ __('Decline trip') }}</x-work.button>
                        </form>
                    </details>
                </div>
            </x-work.card>
        @endif

        @if ($trip->status === 'rate_requested' && $user->can('manage trips'))
            <x-work.card :title="__('Answer the rate request')">
                <form method="POST" action="{{ route('trips.answer-rate', $trip->id) }}" class="flex flex-wrap gap-2">
                    @csrf
                    <x-work.button name="answer" value="accept">{{ __('Accept ₱:rate', ['rate' => number_format((float) $trip->requested_rate, 2)]) }}</x-work.button>
                    <x-work.button name="answer" value="keep" variant="secondary">{{ __('Keep the current rate') }}</x-work.button>
                </form>
            </x-work.card>
        @endif

        {{-- Stops. While the truck is out, the same list takes the delivery results. --}}
        <x-work.card :title="__('Stops') . ' (' . $stops->count() . ')'">
            @if ($delivering)
                <form id="results-form" method="POST" action="{{ route('trips.results', $trip->id) }}">
                    @csrf
                </form>
            @endif

            <ol class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse ($stops as $stop)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-gray-900 dark:text-white">{{ $loop->iteration }}. {{ $stop->store_name }}</p>
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                {{ collect([$stop->address ?: $stop->city, $stop->province, $stop->sale_type])->filter()->implode(' · ') }}
                            </p>
                            <p class="text-xs tabular-nums {{ $stop->rate === null ? 'text-red-600 dark:text-red-400' : 'text-gray-500 dark:text-gray-400' }}">
                                {{ $stop->store_code }} · {{ $stop->rate === null ? __('No rate') : '₱' . number_format((float) $stop->rate, 2) }}
                            </p>
                        </div>

                        @if ($delivering)
                            <fieldset class="flex flex-wrap items-center gap-4 text-sm text-gray-700 dark:text-gray-200">
                                <legend class="sr-only">{{ __('Result for :store', ['store' => $stop->store_name]) }}</legend>
                                @foreach (['served' => __('Served'), 'backload' => __('Backload')] as $value => $label)
                                    <label class="inline-flex min-h-11 items-center gap-2">
                                        <input type="radio" form="results-form" name="results[{{ $stop->id }}]" value="{{ $value }}" @checked($stop->result === $value) required class="text-indigo-600">
                                        {{ $label }}
                                    </label>
                                @endforeach
                                <input type="text" form="results-form" name="remarks[{{ $stop->id }}]" value="{{ $stop->remarks }}" maxlength="500" placeholder="{{ __('Remarks') }}" aria-label="{{ __('Remarks') }}" class="work-input !w-48">
                            </fieldset>
                        @elseif ($stop->result)
                            <x-work.status :status="$stop->result" :label="ucfirst($stop->result)" />
                        @elseif ($canEditStops)
                            <form method="POST" action="{{ route('trips.stops.destroy', [$trip->id, $stop->id]) }}">
                                @csrf
                                @method('DELETE')
                                <x-work.button variant="danger">{{ __('Remove') }}</x-work.button>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="py-3 text-sm text-gray-500 dark:text-gray-400">{{ __('No stops.') }}</li>
                @endforelse
            </ol>

            @if ($canEditStops)
                <form method="POST" action="{{ route('trips.stops.store', $trip->id) }}" class="mt-3 flex flex-wrap gap-2">
                    @csrf
                    <input type="text" name="store_code" required maxlength="30" placeholder="{{ __('Store code') }}" aria-label="{{ __('Store code') }}" class="work-input !w-48">
                    <x-work.button variant="secondary">{{ __('Add stop') }}</x-work.button>
                </form>
            @endif

            @if ($delivering)
                <div class="mt-4 flex flex-wrap gap-2">
                    <x-work.button form="results-form" variant="secondary">{{ __('Save results') }}</x-work.button>
                    <form method="POST" action="{{ route('trips.close', $trip->id) }}">
                        @csrf
                        <x-work.button :disabled="$stops->contains(fn ($s) => $s->result === null)">{{ __('Close trip') }}</x-work.button>
                    </form>
                </div>
            @endif
        </x-work.card>

        @if ($trip->status === 'confirmed' && $user->can('dispatch trips'))
            <x-work.card :title="__('Dispatch')">
                <form method="POST" action="{{ route('trips.dispatch', $trip->id) }}" data-signature-form class="space-y-3">
                    @csrf
                    <input type="hidden" name="signature">
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('The driver signs in the box, then the truck is released.') }}</p>
                    <canvas width="600" height="180" aria-label="{{ __('Driver signature') }}" class="w-full max-w-xl touch-none rounded-xl border-2 border-dashed border-gray-300 bg-white dark:border-gray-500"></canvas>
                    <div class="flex flex-wrap gap-2">
                        <x-work.button>{{ __('Dispatch') }}</x-work.button>
                        <x-work.button type="button" variant="secondary" data-signature-clear>{{ __('Clear signature') }}</x-work.button>
                    </div>
                </form>
            </x-work.card>
        @endif

        @if ($trip->signature_path)
            <x-work.card :title="__('Driver signature')">
                <img src="{{ route('trips.signature', $trip->id) }}" alt="{{ __('Driver signature') }}" class="h-24 rounded-lg bg-white">
            </x-work.card>
        @endif

        @can('manage trips')
            @if (! $trip->bill_id && $trip->status !== 'cancelled')
                <x-work.card :title="__('Change this trip')">
                    <div class="space-y-4">
                        <form method="POST" action="{{ route('trips.rate', $trip->id) }}" class="flex flex-wrap gap-2">
                            @csrf
                            <input type="number" step="0.01" min="1" name="rate" required value="{{ $trip->rate }}" aria-label="{{ __('Trip rate') }}" class="work-input !w-48">
                            <x-work.button variant="secondary">{{ __('Set rate') }}</x-work.button>
                        </form>

                        @if ($open)
                            <form method="POST" action="{{ route('trips.reassign', $trip->id) }}" class="flex flex-wrap gap-2">
                                @csrf
                                <select name="truck_id" required aria-label="{{ __('Truck') }}" class="work-input !w-48 pr-10">
                                    @foreach ($trucks as $truckId => $plate)
                                        <option value="{{ $truckId }}" @selected($truckId === (int) $trip->truck_id)>{{ $plate }}</option>
                                    @endforeach
                                </select>
                                <x-work.button variant="secondary">{{ __('Change truck') }}</x-work.button>
                            </form>

                            <details>
                                <summary class="cursor-pointer text-sm font-medium text-red-600 dark:text-red-400">{{ __('Cancel this trip') }}</summary>
                                <form method="POST" action="{{ route('trips.cancel', $trip->id) }}" class="mt-2 space-y-2">
                                    @csrf
                                    <textarea name="reason" required maxlength="500" rows="2" placeholder="{{ __('Why is it cancelled?') }}" aria-label="{{ __('Why is it cancelled?') }}" class="work-input"></textarea>
                                    <x-work.button variant="danger">{{ __('Cancel trip') }}</x-work.button>
                                </form>
                            </details>
                        @endif
                    </div>
                </x-work.card>
            @endif
        @endcan
    </div>

    @push('scripts')
        <x-page-module name="trip" />
    @endpush
</x-app-layout>
