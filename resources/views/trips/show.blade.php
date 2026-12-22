<x-app-layout>
    @php
        $user = auth()->user();
        $open = in_array($trip->status, \App\Models\Trip::OPEN, true);
        $canEditStops = in_array($trip->status, ['pending', 'confirmed'], true) && $user->canAny(['manage trips', 'dispatch trips']);
        $delivering = $trip->status === 'dispatched' && $user->can('dispatch trips');
        // An internal trip that is paid another way is never billed.
        $progress = $afterClose === 'bill' ? ['Uploaded', 'Confirmed', 'Dispatched', 'Closed', 'Billed'] : ['Uploaded', 'Confirmed', 'Dispatched', 'Closed'];
        $closedHint = match ($afterClose) {
            'summary' => __('Delivered. The driver and crew pay is counted on the Crew Pay page.'),
            'show' => __('Delivered. The driver and crew pay is shown here.'),
            default => __(\App\Models\Trip::HINTS['closed']),
        };
        $at = match (true) {
            (bool) $trip->bill_id => 5,
            $trip->status === 'closed' => 4,
            $trip->status === 'dispatched' => 2,
            $trip->status === 'confirmed' => 1,
            $trip->status === 'cancelled' => -1,
            default => 0,
        };
        // The depot may send a Pending trip out before the trucker answers; it is tagged (trips.dispatched_unconfirmed).
        $unconfirmedDispatch = $trip->status === 'pending' && $user->can('dispatch trips');
        // The trucker can still confirm a trip that was dispatched without it: the tag stays until they do.
        $awaitsConfirmation = \App\Models\Trip::awaitsConfirmation($trip);
        $lateConfirm = $awaitsConfirmation && $user->can('confirm trips');
        $canChange = $user->can('manage trips') && ! $trip->bill_id && $trip->status !== 'cancelled';
        // Without anything for the side column, the trip takes the whole width.
        // A running link can always be turned off; a new one only while there is something to follow.
        $canShare = $user->can('share trips') && ! \App\Models\Trip::shareEnded($trip) && ($trip->share_token || $trip->status !== 'cancelled');
        $aside = $canChange || $canShare || $trip->signature_path;
        $money = fn ($amount) => '₱' . number_format((float) $amount, 2);
        // The depot does not see what a trip pays (the "view rates" permission): the controller has already emptied
        // the amounts for them, so this only keeps "No rate" and the rate forms from showing in their place.
        $showRates = $user->can('view rates');
        // Asking for another rate is a note, so it is not part of the answer the bar asks for: a button by the rate, while the trip is not billed.
        $canAskRate = $showRates && $user->can('confirm trips') && ! $trip->is_internal && ! $trip->bill_id
            && in_array($trip->status, ['pending', 'confirmed', 'dispatched', 'closed'], true);
        $date = \Illuminate\Support\Carbon::parse($trip->delivery_date);
        // What the person reading has to do now; null = nothing, so they are told what happens next.
        $todo = match (true) {
            $trip->status === 'pending' && $user->can('confirm trips') => __('Check the date, the stores and the rate, then confirm. If you want another rate, ask for it: it does not stop the trip, and Logistics answers it when the trip is billed. If you cannot do it, decline.'),
            $trip->status === 'confirmed' && $user->can('dispatch trips') => __('When the truck is loaded, let the driver sign under Dispatch.'),
            $lateConfirm => __('The depot sent this truck out before you confirmed the trip. Check the date, the stores and the rate, then confirm.'),
            $unconfirmedDispatch && ! $user->can('confirm trips') => __('The trucker has not confirmed yet. If the truck has to leave anyway, you can dispatch it under Dispatch: it is tagged as not confirmed by the trucker.'),
            $trip->status === 'declined' && $user->can('manage trips') => __('Give the trip to another truck, or cancel it, under Change this trip.'),
            $delivering => __('When the truck is back, do the 2 steps below: answer for each store, then close the trip.'),
            default => null,
        };
    @endphp

    <x-slot name="header">
        <x-page-header title="{{ $trip->plate_number }}">
            <x-work.button variant="secondary" :href="route('trips.index')">{{ __('All trips') }}</x-work.button>
        </x-page-header>
    </x-slot>

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-lg font-semibold text-gray-900 dark:text-white">{{ $trip->company_name }}</p>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ $date->format('l, M j, Y') }}{{ $trip->call_time ? ' · ' . $trip->call_time : '' }}
                        · {{ $trip->depot_name }} · {{ $trip->truck_type }}
                    </p>
                    @if ($startedShown && $trip->started_at)
                        <p class="text-sm font-semibold text-indigo-700 dark:text-indigo-300">
                            {{ __('Driver started the trip :time', ['time' => \Illuminate\Support\Carbon::parse($trip->started_at)->format('M j, g:i A')]) }}
                            @if (\App\Support\MapPins::valid($trip->started_latitude, $trip->started_longitude))
                                &middot; <a href="https://www.google.com/maps/search/?api=1&amp;query={{ round((float) $trip->started_latitude, 6) }},{{ round((float) $trip->started_longitude, 6) }}" target="_blank" rel="noopener noreferrer" class="underline underline-offset-2">{{ __('where') }}</a>
                            @endif
                        </p>
                    @endif
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ __('Driver') }}: {{ $trip->driver_name ?: '—' }}{{ $trip->helper ? ' · ' . __('Helper') . ': ' . $trip->helper : '' }}
                        @if ($trip->total_boxes) · {{ number_format($trip->total_boxes) }} {{ __('boxes') }} @endif
                    </p>
                </div>
                <div class="flex flex-col items-start gap-1 sm:items-end">
                    @if ($showRates)
                        <p class="text-2xl font-bold tabular-nums {{ $trip->rate === null ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white' }}">
                            {{ $trip->rate === null ? __('No rate') : $money($trip->rate) }}
                        </p>
                        @if ($trip->rate !== null && $trip->rate_basis)
                            <p class="text-sm text-gray-500 dark:text-gray-400 sm:text-right">{{ __('Basis') }}: {{ $trip->rate_basis }}</p>
                        @endif
                        @if ($canAskRate)
                            <x-work.dialog part="trigger" name="ask-rate" :title="$trip->requested_rate === null ? __('Ask for a new rate') : __('Change my rate request')" :action="route('trips.ask-rate', $trip->id)" class="!min-h-9 px-4" />
                        @endif
                    @endif
                    <div class="flex flex-wrap items-center gap-1 sm:justify-end">
                        <x-work.status :status="$trip->status" :label="\App\Models\Trip::STATUSES[$trip->status]" />
                        @if ($awaitsConfirmation)
                            <x-work.unconfirmed-tag />
                        @elseif ($trip->dispatched_unconfirmed)
                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('Dispatched before the trucker confirmed; confirmed :date.', ['date' => $trip->confirmed_at ? \Illuminate\Support\Carbon::parse($trip->confirmed_at)->format('M j, g:i A') : '—']) }}</span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="mt-5">
                <x-work.progress :steps="$progress" :current="$at" />
            </div>

            @if ($trip->reason)
                <p class="mt-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-900/30 dark:text-amber-200">{{ $trip->reason }}</p>
            @endif

            {{-- The trucker's request for another rate: a note, it does not stop the trip. It is answered on the bill. --}}
            @if ($showRates && $trip->requested_rate !== null && ! $trip->bill_id)
                <p class="mt-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-900/30 dark:text-amber-200">
                    <strong>{{ __('The trucker asks for :rate.', ['rate' => $money($trip->requested_rate)]) }}</strong>
                    {{ $trip->rate_request_reason }}
                    <x-ui.info-tip :text="__('It does not stop the trip. Logistics answers it when the trip is billed.')" :label="__('About this rate request')" class="-my-1 align-middle text-amber-700 [&_button]:text-amber-700/70 [&_button]:hover:text-amber-900 dark:text-amber-200 dark:[&_button]:text-amber-200/70" />
                </p>
            @endif
        </x-work.card>

        @if ($trip->bill_id)
            <x-work.hint :title="__('Billed.')">
                {{ __('This trip is on a bill.') }}
                @canany(['view bills', 'confirm bills'])
                    <a href="{{ route('bills.show', $trip->bill_id) }}" class="font-semibold text-indigo-700 underline dark:text-indigo-300">{{ __('Open the bill') }}</a>
                @endcanany
            </x-work.hint>
        @else
            <x-work.hint :title="$todo ? __('Your turn.') : __('What happens next.')" :turn="(bool) $todo">
                {{ $todo ?? ($trip->status === 'closed' ? $closedHint : __(\App\Models\Trip::HINTS[$trip->status])) }}
            </x-work.hint>
        @endif

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <div class="space-y-4 {{ $aside ? 'lg:col-span-2' : 'lg:col-span-3' }}">

        {{-- With a side column the driver card lives there (a modal picks the driver); without one it stays here. --}}
        @if ($driverChoices !== null && ! $aside)
            @include('trips.partials.driver-card')
        @endif

        @php
            $showMap = $mapPins && ($mapPins['stops'] || $mapPins['depot'] || $mapPins['truck'] || $mapPins['trail'] || $liveUrl || $mapPins['missing']);
        @endphp

        {{-- Stops, and the map beside them on a wide screen. Only where the page has no side column (the trucker's
             view): with one, the column is already narrow and the map goes under the stops. --}}
        <div class="grid grid-cols-1 items-start gap-4 {{ $showMap && ! $aside ? 'lg:grid-cols-2' : '' }}">

        {{-- Stops. While the truck is out, the same list takes the delivery results. --}}
        <x-work.card :title="__('Stops') . ' (' . $stops->count() . ')'">
            @if ($delivering)
                <form id="results-form" method="POST" action="{{ route('trips.results', $trip->id) }}">
                    @csrf
                </form>

                @php
                    $served = $stops->where('result', 'served')->count();
                    $backload = $stops->where('result', 'backload')->count();
                    $waiting = $stops->count() - $served - $backload;
                    // trip.js words these the same way while the answers are being given.
                    $texts = [
                        'counts' => __(':served served · :backload backload · :waiting not answered'),
                        'waiting' => __('Answer every store in step 1 first. Still to answer: :waiting.'),
                        'ready' => __('Every store is answered. Press Close trip.'),
                        'back' => __('Backload stores (:backload) go back to the waiting stops, for another trip.'),
                        'confirm' => __('Served: :served. Backload: :backload. You cannot change these answers after closing.')
                            . ($afterClose === 'bill' ? ' ' . __('The trip goes on the next weekly bill.') : ''),
                    ];
                    $say = fn (string $text) => strtr($text, [':served' => $served, ':backload' => $backload, ':waiting' => $waiting]);
                @endphp

                <div data-results class="mb-2 flex flex-wrap items-end justify-between gap-3 border-t border-gray-100 pt-4 dark:border-gray-700">
                    <div>
                        <h4 class="flex flex-wrap items-center gap-2 font-semibold text-gray-900 dark:text-white">
                            <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-bold text-indigo-800 dark:bg-indigo-400/20 dark:text-indigo-200">{{ __('Step 1') }}</span>
                            {{ __('What happened at each store?') }}
                        </h4>
                        <p data-counts data-text="{{ $texts['counts'] }}" aria-live="polite" class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $say($texts['counts']) }}</p>
                    </div>
                    {{-- The wrapper is hidden, not the button: its own display class would win over `hidden`. --}}
                    <span data-all-box @if ($waiting === 0) hidden @endif>
                        <x-work.button type="button" variant="secondary" data-all-served>{{ __('Mark the rest served') }}</x-work.button>
                    </span>
                </div>
            @elseif ($showRates && $stops->count() > 1 && ! $trip->rate_locked && $trip->rate !== null)
                <p class="mb-1 text-sm text-gray-500 dark:text-gray-400">{{ __('The trip is paid one rate, the highest rate among its stores, shown at the top. The store rates are not added up.') }}</p>
            @endif

            {{-- Drawn as a route: the depot, then a dashed line down through the stores. Outside the list,
                 which holds only the stores. --}}
            @if ($stops->isNotEmpty())
                <div class="relative grid grid-cols-[2rem_minmax(0,1fr)] items-center gap-x-3 pb-6 pt-3">
                    <span aria-hidden="true" class="absolute bottom-1 left-4 top-12 -ml-px border-l-2 border-dashed border-gray-300 dark:border-gray-600"></span>
                    <span aria-hidden="true" class="flex h-8 w-8 items-center justify-center">
                        <span class="flex h-6 w-6 items-center justify-center rounded-full border-2 border-indigo-600 dark:border-indigo-300">
                            <span class="h-2.5 w-2.5 rounded-full bg-indigo-600 dark:bg-indigo-300"></span>
                        </span>
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('From') }}</p>
                        <p class="font-medium text-gray-900 dark:text-white">{{ $trip->depot_name }}</p>
                    </div>
                </div>
            @endif

            {{-- A marker, the store, then its result on the right (under the store on a phone). --}}
            <ol data-stagger data-stops>
                @forelse ($stops as $stop)
                    <li class="relative grid grid-cols-[2rem_minmax(0,1fr)] items-start gap-x-3 sm:grid-cols-[2rem_minmax(0,1fr)_auto] {{ $loop->last ? 'pb-1' : 'pb-6' }}">
                        @if (! $loop->last)
                            <span aria-hidden="true" class="absolute bottom-1 left-4 top-9 -ml-px border-l-2 border-dashed border-gray-300 dark:border-gray-600"></span>
                        @endif
                        {{-- The last store is highlighted: where the route ends. --}}
                        <span class="flex h-8 w-8 items-center justify-center rounded-full border-2 text-sm font-bold tabular-nums {{ $loop->last ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-indigo-600 text-indigo-800 dark:border-indigo-300 dark:text-indigo-200' }}">{{ $loop->iteration }}</span>
                        <div class="min-w-0">
                            <p class="font-medium text-gray-900 dark:text-white">{{ $stop->store_name }}</p>
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                {{ collect([$stop->address ?: $stop->city, $stop->province])->filter()->implode(' · ') }}
                            </p>
                            <p class="mt-1.5 flex flex-wrap items-center gap-2 text-xs tabular-nums text-gray-500 dark:text-gray-400">
                                @if ($stop->sale_type)
                                    <span class="rounded-full border border-gray-200 px-2 py-0.5 font-medium text-gray-600 dark:border-gray-600 dark:text-gray-300">{{ $stop->sale_type }}</span>
                                @endif
                                <span>{{ __('Code') }} {{ $stop->store_code }}</span>
                            </p>
                            @if ($showRates && $stop->rate !== null && $stop->rate_basis)
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $money($stop->rate) }} · {{ $stop->rate_basis }}</p>
                            @endif
                            @if ($arrivals && $stop->arrived_at)
                                <p class="mt-1 text-xs font-semibold text-indigo-700 dark:text-indigo-300">
                                    {{ __('Driver arrived :time', ['time' => \Illuminate\Support\Carbon::parse($stop->arrived_at)->format('g:i A')]) }}
                                    @if (\App\Support\MapPins::valid($stop->arrived_latitude, $stop->arrived_longitude))
                                        &middot; <a href="https://www.google.com/maps/search/?api=1&amp;query={{ round((float) $stop->arrived_latitude, 6) }},{{ round((float) $stop->arrived_longitude, 6) }}" target="_blank" rel="noopener noreferrer" class="underline underline-offset-2">{{ __('where') }}</a>
                                    @endif
                                </p>
                            @endif
                        </div>

                        {{-- With a Remove button they sit side by side, so the row stays low. --}}
                        <div class="col-start-2 mt-2 flex flex-wrap items-center justify-between gap-2 sm:col-start-3 sm:row-start-1 sm:mt-0 {{ $canEditStops && ! $stop->result ? 'sm:flex-row-reverse sm:justify-start sm:gap-4' : 'sm:flex-col sm:items-end' }}">
                            @if (! $delivering && $stop->result)
                                <x-work.status :status="$stop->result" :label="ucfirst($stop->result)" />
                            @elseif (! $delivering && $canEditStops)
                                <form method="POST" action="{{ route('trips.stops.destroy', [$trip->id, $stop->id]) }}"
                                      data-confirm="{{ __(':store is taken off this trip and waits for another truck.', ['store' => $stop->store_name]) }}"
                                      data-confirm-title="{{ __('Remove this stop?') }}" data-confirm-yes="{{ __('Remove') }}" data-confirm-danger>
                                    @csrf
                                    @method('DELETE')
                                    <x-work.button variant="danger">{{ __('Remove') }}</x-work.button>
                                </form>
                            @endif
                        </div>

                        @if ($delivering)
                            {{-- On its own row under the store, indented past the number. --}}
                            {{-- A phone needs the full width: there it covers the route line. --}}
                            <fieldset class="relative col-span-full mt-3 flex min-w-0 flex-wrap items-center gap-2 bg-white text-sm dark:bg-gray-800 sm:col-start-2">
                                <legend class="sr-only">{{ __('Result for :store', ['store' => $stop->store_name]) }}</legend>
                                {{-- Two large buttons, each saying what it means: the depot presses these on a phone. The
                                     circle turns into a check on the chosen one, so a colour alone never says which it is. --}}
                                @foreach ([
                                    'served' => [__('Served'), __('Store received it'), 'peer-checked:border-emerald-600 peer-checked:bg-emerald-600 peer-checked:text-white'],
                                    'backload' => [__('Backload'), __('Goods came back'), 'peer-checked:border-amber-500 peer-checked:bg-amber-500 peer-checked:text-gray-900'],
                                ] as $value => [$label, $meaning, $chosen])
                                    <label class="relative flex-1 cursor-pointer sm:flex-none">
                                        <input type="radio" form="results-form" name="results[{{ $stop->id }}]" value="{{ $value }}" @checked($stop->result === $value) class="peer sr-only">
                                        <span class="flex min-h-12 items-center gap-2 rounded-xl border border-gray-300 px-3 py-1.5 text-gray-700 sm:px-4 transition duration-200 hover:border-gray-400 peer-focus-visible:ring-4 peer-focus-visible:ring-indigo-200 peer-active:scale-95 peer-checked:[&>i]:hidden peer-checked:[&>svg]:block dark:border-gray-600 dark:text-gray-200 {{ $chosen }}">
                                            <i aria-hidden="true" class="h-5 w-5 shrink-0 rounded-full border-2 border-current opacity-40"></i>
                                            <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="hidden h-5 w-5 shrink-0"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.86-9.81a.75.75 0 00-1.22-.88l-3.24 4.53-1.62-1.62a.75.75 0 00-1.06 1.06l2.25 2.25a.75.75 0 001.14-.09l3.75-5.25z" clip-rule="evenodd"/></svg>
                                            <span class="leading-tight">
                                                <span class="block font-semibold">{{ $label }}</span>
                                                <span class="block text-xs opacity-80">{{ $meaning }}</span>
                                            </span>
                                        </span>
                                    </label>
                                @endforeach
                                <input type="text" form="results-form" name="remarks[{{ $stop->id }}]" value="{{ $stop->remarks }}" maxlength="500" placeholder="{{ __('Note (optional)') }}" aria-label="{{ __('Note for :store', ['store' => $stop->store_name]) }}" class="work-input sm:!w-auto sm:flex-1">
                            </fieldset>
                        @endif

                        {{-- Always there, so trip.js can redraw it. --}}
                        <div class="col-start-2 mt-2 empty:hidden sm:col-end-4" data-documents="{{ route('trips.stops.documents.index', [$trip->id, $stop->id]) }}">@include('trips.partials.stop-documents', ['stopId' => (int) $stop->id, 'documents' => $documents->get($stop->id, collect())])</div>
                    </li>
                @empty
                    <li class="py-3 text-sm text-gray-500 dark:text-gray-400">{{ $canEditStops ? __('No stops yet. Add one with its store code.') : __('No stops.') }}</li>
                @endforelse
            </ol>

            @if ($canEditStops)
                <form method="POST" action="{{ route('trips.stops.store', $trip->id) }}" class="mt-3 flex flex-wrap gap-2 border-t border-gray-100 pt-3 dark:border-gray-700">
                    @csrf
                    <input type="text" name="store_code" required maxlength="30" placeholder="{{ __('Store code') }}" aria-label="{{ __('Store code') }}" class="work-input !w-48">
                    <x-work.button variant="secondary">{{ __('Add stop') }}</x-work.button>
                </form>
            @endif

        </x-work.card>

        {{-- Where the stores are (MapPins::forTrip). Nothing is drawn for a trip whose stores have no pin yet. --}}
        @if ($showMap)
            <x-work.card :title="__('Map')">
                <x-trip-map :pins="$mapPins" :maps="$maps" :live-url="$liveUrl" :live-every="$liveEvery" />
            </x-work.card>
        @endif

        </div>

        @if (($trip->status === 'confirmed' || $trip->status === 'pending') && $user->can('dispatch trips'))
            <x-work.card :title="__('Dispatch')" id="dispatch-section" data-dispatch-card class="scroll-mt-24 border-2 {{ $unconfirmedDispatch ? 'border-amber-400' : 'border-indigo-500' }}">
                <form method="POST" action="{{ route('trips.dispatch', $trip->id) }}" data-signature-form
                      data-unsigned="{{ __('The driver has to sign first.') }}" class="space-y-3">
                    @csrf
                    <input type="hidden" name="signature">
                    @if ($unconfirmedDispatch)
                        <div class="rounded-xl border border-amber-400 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-400/50 dark:bg-amber-400/10 dark:text-amber-100">
                            <p class="font-semibold">{{ __('The trucker has not confirmed this trip.') }}</p>
                            <p class="mt-1">{{ __('You can still send the truck out. The trip is tagged "Not confirmed by trucker" and the trucker is told.') }}</p>
                            <label class="mt-2 flex items-start gap-2 font-medium">
                                <input type="checkbox" name="without_confirmation" value="1" required class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                <span>{{ __('Dispatch it without the trucker\'s confirmation') }}</span>
                            </label>
                        </div>
                    @endif
                    <x-work.steps :items="[
                        __('Check that the truck carries every store in the list above.'),
                        __('The driver signs in the box.'),
                        __('Press Dispatch. The truck is released.'),
                    ]" />
                    <canvas width="600" height="180" aria-label="{{ __('Driver signature') }}" data-signature-pad class="w-full max-w-xl touch-none rounded-xl border-2 border-dashed border-gray-300 bg-white dark:border-gray-500"></canvas>
                    <div class="flex flex-wrap gap-2">
                        <x-work.button>{{ __('Dispatch') }}</x-work.button>
                        <x-work.button type="button" variant="secondary" data-signature-expand>{{ __('Full screen') }}</x-work.button>
                        <x-work.button type="button" variant="secondary" data-signature-clear>{{ __('Clear signature') }}</x-work.button>
                    </div>

                    {{-- A <dialog>, so it covers the whole screen on any phone and Esc / Back closes it (trip.js). --}}
                    <dialog data-signature-full aria-label="{{ __('Driver signature') }}" class="!m-0 h-[100dvh] max-h-none w-full max-w-none bg-white p-0 text-gray-900 dark:bg-gray-800 dark:text-white">
                        <div class="flex h-full flex-col gap-3 p-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
                            <p class="font-semibold">{{ __('Driver signature') }} <span class="block text-sm font-normal text-gray-500 dark:text-gray-400">{{ __('Turn the phone sideways for a wider box.') }}</span></p>
                            <div class="relative min-h-0 flex-1">
                                <canvas data-signature-large aria-label="{{ __('Driver signature, full screen') }}" class="absolute inset-0 h-full w-full touch-none rounded-xl border-2 border-dashed border-gray-300 bg-white dark:border-gray-500"></canvas>
                            </div>
                            <div class="flex flex-wrap justify-end gap-2">
                                <x-work.button type="button" variant="secondary" data-signature-clear>{{ __('Clear signature') }}</x-work.button>
                                <x-work.button type="button" data-signature-done>{{ __('Done') }}</x-work.button>
                            </div>
                        </div>
                    </dialog>
                </form>
            </x-work.card>
        @endif

        @if ($trip->is_internal)
            @include('trips.partials.pay-card')
        @endif

        @include('incidents.partials.trip-card')

        </div>

        @if ($aside)
            <div class="space-y-4">
                @if ($driverChoices !== null)
                    @include('trips.partials.driver-card')
                @endif

                @if ($canShare)
                    @include('trips.partials.share-card')
                @endif

                @if ($canChange)
                    <x-work.card :title="__('Change this trip')">
                        <div class="space-y-4">
                            @if (! $trip->is_internal && $showRates)
                            <form method="POST" action="{{ route('trips.rate', $trip->id) }}" data-confirm-amount="rate"
                                  data-confirm="{{ $trip->rate === null ? __('The trip rate is set to :new.') : __('The trip rate changes from :old to :new.', ['old' => $money($trip->rate)]) }}"
                                  data-confirm-title="{{ __('Set this rate?') }}" data-confirm-yes="{{ __('Set rate') }}">
                                @csrf
                                <label for="trip-rate" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Trip rate (₱)') }}</label>
                                <div class="flex flex-wrap gap-2">
                                    <div class="min-w-[8rem] flex-1">
                                        <input id="trip-rate" type="number" step="0.01" min="1" name="rate" max="{{ \App\Models\Trip::MAX_RATE }}" required value="{{ $trip->rate }}" class="work-input">
                                    </div>
                                    <x-work.button variant="secondary">{{ __('Set rate') }}</x-work.button>
                                </div>
                            </form>
                            @endif

                            @if ($open)
                                <form method="POST" action="{{ route('trips.reassign', $trip->id) }}"
                                      data-confirm="{{ __('The amount is worked out again. An outside trucker has to confirm the trip.') }}"
                                      data-confirm-title="{{ __('Change the truck?') }}" data-confirm-yes="{{ __('Change truck') }}">
                                    @csrf
                                    <label for="trip-truck" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Truck') }}</label>
                                    <div class="flex flex-wrap gap-2">
                                        <div class="min-w-[8rem] flex-1">
                                            <select id="trip-truck" name="truck_id" required class="work-input pr-10">
                                                @foreach ($trucks as $truckId => $plate)
                                                    <option value="{{ $truckId }}" @selected($truckId === (int) $trip->truck_id)>{{ $plate }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <x-work.button variant="secondary">{{ __('Change truck') }}</x-work.button>
                                    </div>
                                </form>

                                <div class="border-t border-gray-100 pt-4 dark:border-gray-700">
                                    <x-work.dialog name="cancel-trip" variant="danger" :title="__('Cancel this trip')" :submit="__('Cancel trip')" :dismiss="__('Keep the trip')"
                                                   :action="route('trips.cancel', $trip->id)" :intro="__('The trucker is told. This cannot be undone. Choose what happens to its stores.')"
                                                   class="w-full">
                                        <x-work.field :label="__('Why is it cancelled?')">
                                            <textarea name="reason" required maxlength="500" rows="3" class="work-input">{{ old('_dialog') === 'cancel-trip' ? old('reason') : '' }}</textarea>
                                        </x-work.field>
                                        <fieldset class="space-y-2">
                                            <legend class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('What about its stores?') }}</legend>
                                            <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-300">
                                                <input type="radio" name="stores" value="cancelled" class="mt-0.5" @checked(! (old('_dialog') === 'cancel-trip' && old('stores') === 'waiting'))>
                                                <span>{{ __('Cancel them with the trip') }}<span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('They stay on the trip as a record and are not delivered.') }}</span></span>
                                            </label>
                                            <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-300">
                                                <input type="radio" name="stores" value="waiting" class="mt-0.5" @checked(old('_dialog') === 'cancel-trip' && old('stores') === 'waiting')>
                                                <span>{{ __('Put them in the waiting stops') }}<span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Each store waits for another truck. The trip keeps its own record of it.') }}</span></span>
                                            </label>
                                        </fieldset>
                                    </x-work.dialog>
                                </div>
                            @endif
                        </div>
                    </x-work.card>
                @endif

                @if ($trip->signature_path)
                    <x-work.card :title="__('Driver signature')">
                        <img src="{{ route('trips.signature', $trip->id) }}" alt="{{ __('Driver signature') }}" data-zoom class="h-24 cursor-zoom-in rounded-lg bg-white">
                    </x-work.card>
                @endif
            </div>
        @endif
        </div>

        {{-- While the truck is out: closing the trip floats at the bottom. Both buttons send the answers of the Stops list
             (form="results-form"), Close trip saves them and closes in one press. trip.js rewrites the note under the
             title as the stores are answered. --}}
        @if ($delivering)
            <x-work.action-bar class="grid grid-cols-2 gap-2 sm:flex sm:shrink-0">
                <x-slot:title>
                    <span class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-bold text-indigo-800 dark:bg-indigo-400/20 dark:text-indigo-200">{{ __('Step 2') }}</span>
                        {{ __('Close the trip') }}
                    </span>
                    <span data-close-note data-needs-start="{{ __('Waiting for the driver to press Start trip. A trip cannot be closed before it is started.') }}" data-waiting="{{ $texts['waiting'] }}" data-ready="{{ $texts['ready'] }}" data-back="{{ $texts['back'] }}"
                          class="mt-1 block text-sm font-normal text-gray-500 dark:text-gray-400">{{ $awaitsStart ? __('Waiting for the driver to press Start trip. A trip cannot be closed before it is started.') : $say($waiting ? $texts['waiting'] : $texts['ready'] . ($backload ? ' ' . $texts['back'] : '')) }}</span>
                </x-slot:title>
                <x-work.button form="results-form" :formaction="route('trips.close', $trip->id)" data-close-trip :disabled="$waiting > 0 || $awaitsStart" :data-needs-start="$awaitsStart ? '1' : null"
                               :data-template="$texts['confirm']" :data-confirm="$say($texts['confirm'])"
                               :data-confirm-title="__('Close this trip?')" :data-confirm-yes="__('Close trip')">{{ __('Close trip') }}</x-work.button>
                <x-work.button form="results-form" variant="secondary">{{ __('Save for later') }}</x-work.button>
            </x-work.action-bar>
        @endif

        {{-- A confirmed trip waits for the depot: the Dispatch card is far down the page (stops, files, map), so a bar
             floats at the bottom with a button that scrolls to it. trip.js hides the bar while the card is on screen. --}}
        @if (($trip->status === 'confirmed' || $unconfirmedDispatch) && $user->can('dispatch trips'))
            <x-work.action-bar :title="$unconfirmedDispatch ? __('Not confirmed by trucker') : __('Ready to dispatch')" class="flex gap-2 [&>*]:flex-1 sm:shrink-0 sm:[&>*]:flex-none">
                <x-work.button type="button" data-dispatch-jump>
                    {{ __('Go to Dispatch') }}
                    <svg class="ml-2 inline h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14m0 0l-6-6m6 6l6-6" /></svg>
                </x-work.button>
            </x-work.action-bar>
        @endif
        {{-- What this person owes now floats at the bottom (<x-work.action-bar>), last in the container so it hangs
             while the page scrolls. Dialogs are drawn after the bar (part="modal"), never inside it. --}}
        @if ($lateConfirm)
            <x-work.action-bar :title="__('Confirm this trip')" class="flex gap-2 [&>*]:flex-1 sm:shrink-0 sm:[&>*]:flex-none">
                <form method="POST" action="{{ route('trips.confirm', $trip->id) }}"
                      data-confirm="{{ __(':plate on :date, :rate.', ['plate' => $trip->plate_number, 'date' => $date->format('M j'), 'rate' => $trip->rate === null ? __('no rate yet') : $money($trip->rate)]) }}"
                      data-confirm-title="{{ __('Confirm this trip?') }}" data-confirm-yes="{{ __('Confirm trip') }}">
                    @csrf
                    <x-work.button class="w-full">{{ __('Confirm trip') }}</x-work.button>
                </form>
            </x-work.action-bar>
        @endif
        @if ($canAskRate)
            <x-work.dialog part="modal" name="ask-rate" :title="__('Ask for a new rate')" :action="route('trips.ask-rate', $trip->id)" :submit="__('Send request')"
                           :intro="__('The trip is not stopped: you can confirm it as it is. Logistics answers your request when the trip is billed.')">
                <x-work.field :label="__('New rate (₱)')" :hint="$trip->rate === null ? null : __('The rate now is :rate.', ['rate' => $money($trip->rate)])">
                    <input type="number" step="0.01" min="1" name="requested_rate" max="{{ \App\Models\Trip::MAX_RATE }}" required value="{{ old('requested_rate') }}" class="work-input">
                </x-work.field>
                <x-work.field :label="__('Why?')">
                    <textarea name="reason" required maxlength="500" rows="3" class="work-input">{{ old('_dialog') === 'ask-rate' ? old('reason') : '' }}</textarea>
                </x-work.field>
            </x-work.dialog>

        @endif
        @if ($trip->status === 'pending' && $user->can('confirm trips'))
            <x-work.action-bar :title="__('Will you do this trip?')" class="grid grid-cols-2 gap-2 sm:w-full sm:max-w-md">
                <form method="POST" action="{{ route('trips.confirm', $trip->id) }}"
                      data-confirm="{{ __(':plate on :date, :rate.', ['plate' => $trip->plate_number, 'date' => $date->format('M j'), 'rate' => $trip->rate === null ? __('no rate yet') : $money($trip->rate)]) }}"
                      data-confirm-title="{{ __('Confirm this trip?') }}" data-confirm-yes="{{ __('Confirm trip') }}">
                    @csrf
                    <x-work.button class="w-full">{{ __('Confirm trip') }}</x-work.button>
                </form>

                <x-work.dialog part="trigger" name="decline" variant="danger" :title="__('Decline this trip')" :trigger="__('Decline')" :action="route('trips.decline', $trip->id)" class="w-full px-3" />
            </x-work.action-bar>

            <x-work.dialog part="modal" name="decline" variant="danger" :title="__('Decline this trip')" :submit="__('Decline trip')"
                           :action="route('trips.decline', $trip->id)" :intro="__('Logistics is told, and gives the trip to another truck.')">
                <x-work.field :label="__('Why can you not do it?')">
                    <textarea name="reason" required maxlength="500" rows="3" class="work-input">{{ old('_dialog') === 'decline' ? old('reason') : '' }}</textarea>
                </x-work.field>
            </x-work.dialog>
        @endif

    </div>

    @push('scripts')
        <x-page-module name="trip" />
        @if ($mapPins && ($mapPins['stops'] || $mapPins['depot'] || $mapPins['truck'] || $mapPins['trail'] || $liveUrl))
            <x-page-module name="trip-map" />
        @endif
    @endpush
</x-app-layout>
