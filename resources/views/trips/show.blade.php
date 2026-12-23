<x-app-layout>
    @php
        // The store's sale type may ask for named files, each in full (System Configuration → Stop files).
        $typesOf = fn ($stop) => \App\Models\StopFileType::forStop($stop, $fileTypes);
        $lacksFile = fn ($stop) => $stop->result === 'served' && ($typesOf($stop)->isEmpty()
            ? $documents->get($stop->id, collect())->isEmpty()
            : \App\Models\StopFileType::missing($typesOf($stop), $documents->get($stop->id, collect()))->isNotEmpty());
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
        // A trip dispatched without the trucker's answer keeps the tag for good: there is nothing left to confirm.
        $awaitsConfirmation = \App\Models\Trip::awaitsConfirmation($trip);
        $canChange = $user->can('manage trips') && ! $trip->bill_id && $trip->status !== 'cancelled';
        // Without anything for the side column, the trip takes the whole width.
        // A running link can always be turned off; a new one only while there is something to follow.
        $canShare = $user->can('share trips') && ! \App\Models\Trip::shareEnded($trip) && ($trip->share_token || $trip->status !== 'cancelled');
        $aside = $canChange || $canShare || $trip->signature_path || $canArchive;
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
            $unconfirmedDispatch && ! $user->can('confirm trips') => __('The trucker has not confirmed yet. If the truck has to leave anyway, you can dispatch it under Dispatch: it is tagged as not confirmed by the trucker.'),
            $trip->status === 'declined' && $user->can('manage trips') => __('Give the trip to another truck, or cancel it, under Change this trip.'),
            $delivering => __('When the truck is back, answer for each store. When every store is answered, you are asked once to close the trip.'),
            default => null,
        };
    @endphp

    <x-slot name="header">
        <x-page-header title="{{ $trip->plate_number }}">
            <x-work.button variant="secondary" :href="route('trips.index')">{{ __('Back to trips') }}</x-work.button>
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

            @if ($trip->archived_at)
                <p class="mt-4 rounded-xl bg-gray-100 p-3 text-sm text-gray-700 dark:bg-gray-700/50 dark:text-gray-200">
                    {{ __('Archived :date. It is left out of the Trips list unless the Archived filter is on.', ['date' => \Illuminate\Support\Carbon::parse($trip->archived_at)->format('M j, Y')]) }}
                </p>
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
                    $cancelled = $stops->where('result', 'cancelled')->count();
                    $waiting = $stops->count() - $served - $backload - $cancelled;
                    // A served store needs a file; a backload does not (the server checks it when closing).
                    $missing = $stops->filter($lacksFile)->count();
                    // trip.js words these the same way while the answers are being given.
                    $texts = [
                        'counts' => __(':served served · :backload backload · :cancelled cancelled · :waiting not answered'),
                        'waiting' => __('Answer every store in step 1 first. Still to answer: :waiting.'),
                        'files' => __('Upload a file for every Served store first. Still missing: :missing.'),
                        'ready' => __('Every store is answered. Confirm the question to close the trip, or press Close trip.'),
                        'back' => __('Backload stores (:backload) go back to the waiting stops, for another trip.'),
                        'confirm' => __('Served: :served. Backload: :backload. Cancelled: :cancelled. You cannot change these answers after closing.')
                            . ($afterClose === 'bill' ? ' ' . __('The trip goes on the next weekly bill.') : ''),
                    ];
                    $say = fn (string $text) => strtr($text, [':served' => $served, ':backload' => $backload, ':cancelled' => $cancelled, ':waiting' => $waiting, ':missing' => $missing]);
                @endphp

                <div data-results
                     data-serve-yes="{{ __('Yes, served') }}" data-serve-no="{{ __('Cancel') }}"
                     data-all-title="{{ __('Mark the rest served?') }}" data-all-text="{{ __('All :count stores that are not answered yet are marked Served. Each one still needs a file.') }}"
                     class="mb-2 flex flex-wrap items-end justify-between gap-3 border-t border-gray-100 pt-4 dark:border-gray-700">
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

                {{-- One window for a store's answer (trip.js): Served (the proof file is required), Backload (it goes to the waiting
                     stops), and *Edit files & note* on a store already answered. The note is typed here too. A native dialog (top
                     layer, Esc closes it), so it covers a phone screen; its errors are written inside it because the toast would
                     sit under it. --}}
                <dialog data-serve-dialog aria-labelledby="serve-title"
                        data-title-served="{{ __('Mark this store as served?') }}" data-title-backload="{{ __('Mark this store as backload?') }}" data-title-cancelled="{{ __('Mark this store as cancelled?') }}" data-title-edit="{{ __('Files and note') }}"
                        data-text-typed="{{ __('Add each file below for :store. Every file is required for a served store.') }}"
                        data-text-served="{{ __(':store received the goods. Add a file as proof, such as the signed receipt or a photo. It is required for a served store.') }}"
                        data-text-backload="{{ __(':store did not take the goods. When you close the trip it goes to the waiting stops, to be delivered again by another truck.') }}"
                        data-text-cancelled="{{ __(':store was cancelled and nothing was delivered there. It stays on this trip as a record, does not go to the waiting stops, and is left out of the trip rate. Say why. A photo or file is welcome.') }}"
                        data-text-edit="{{ __('Add files or change the note for :store.') }}"
                        data-yes-served="{{ __('Yes, served') }}" data-yes-backload="{{ __('Yes, backload') }}" data-yes-cancelled="{{ __('Yes, cancelled') }}" data-yes-edit="{{ __('Save') }}"
                        class="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl bg-white p-0 text-gray-900 shadow-xl backdrop:bg-gray-900/50 backdrop:backdrop-blur-sm dark:bg-gray-800 dark:text-white">
                    <div class="flex items-start justify-between gap-3 border-b border-gray-100 p-5 dark:border-gray-700">
                        <div>
                            <h3 id="serve-title" data-serve-title class="text-lg font-semibold"></h3>
                            <p data-serve-store class="mt-0.5 text-sm text-gray-500 dark:text-gray-400"></p>
                        </div>
                        <button type="button" data-serve-cancel aria-label="{{ __('Close') }}" class="rounded-full border border-gray-200 p-2 text-gray-500 transition hover:bg-gray-100 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:text-gray-400 dark:hover:bg-gray-700">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <div class="space-y-3 p-5">
                        <p data-serve-text class="text-sm text-gray-600 dark:text-gray-300"></p>

                        {{-- Hidden for a person who cannot add files. No display class on this wrapper, so `hidden` works. --}}
                        <div data-serve-upload class="space-y-3">
                            {{-- The files already on the store: opened and removed here, where the row of the store shows only how many. --}}
                            <div data-serve-existing-box hidden class="space-y-1.5">
                                <p data-serve-existing class="text-sm font-medium text-gray-700 dark:text-gray-200"
                                   data-one="{{ __('1 file on this store') }}" data-many="{{ __(':count files on this store') }}"></p>
                                <ul data-serve-existing-list class="space-y-1.5"></ul>
                            </div>

                            {{-- A store whose sale type asks for named files: one card per kind, with its saved files, an example and its own add button (trip.js fills it). --}}
                            <div data-serve-types hidden>
                                <div data-serve-slots class="space-y-3"></div>
                            </div>
                            {{-- The same box as every other window with files (thumbnails, "Add more"). No form: trip.js sends each
                                 file by itself and sets how many fit (data-drop-max) when the window opens. --}}
                            <div data-serve-drop>
                                <x-work.dropzone name="serve_files" multiple :required="false" :max="1" accept="image/jpeg,image/png,image/webp,application/pdf"
                                                 :label="__('Proof files (photos or PDF)')" :hint="__('Press, or drop files here.')" />
                            </div>

                            <div data-serve-progress class="flex flex-wrap gap-2 empty:hidden"></div>
                        </div>

                        <label class="block">
                            <span data-serve-note-label data-optional="{{ __('Note (optional)') }}" data-required="{{ __('Note (required: why was it cancelled?)') }}" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('Note (optional)') }}</span>
                            <input type="text" data-serve-note maxlength="500" class="work-input">
                        </label>

                        <p data-serve-error role="alert" hidden class="text-sm font-medium text-red-700 dark:text-red-300"></p>
                    </div>
                    <div class="flex flex-wrap justify-end gap-2 border-t border-gray-100 p-5 dark:border-gray-700">
                        <button type="button" data-serve-cancel class="rounded-full border border-gray-200 bg-white px-5 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 focus:outline-none focus:ring-4 focus:ring-gray-200 disabled:opacity-50 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 dark:hover:bg-gray-600">{{ __('Cancel') }}</button>
                        <button type="button" data-serve-yes data-sending="{{ __('Uploading…') }}" class="rounded-full bg-indigo-600 px-5 py-2.5 text-sm font-medium text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-300 disabled:cursor-not-allowed disabled:opacity-50 dark:focus:ring-indigo-800"></button>
                    </div>
                </dialog>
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
                                {{-- Two ways off the trip: wait for another truck (the old Remove), or removed and kept on record under Sent away. --}}
                                <x-work.dialog :name="'remove-stop-' . $stop->id" variant="danger" :title="__('Remove this stop?')" :trigger="__('Remove')" :submit="__('Remove')"
                                               :action="route('trips.stops.destroy', [$trip->id, $stop->id])"
                                               :intro="__(':store is taken off this trip. Choose what happens to it.', ['store' => $stop->store_name])">
                                    @method('DELETE')
                                    <fieldset class="space-y-2">
                                        <legend class="sr-only">{{ __('What happens to this stop?') }}</legend>
                                        <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-300">
                                            <input type="radio" name="how" value="waiting" class="mt-0.5" @checked(! (old('_dialog') === 'remove-stop-' . $stop->id && old('how') === 'removed'))>
                                            <span>{{ __('Put it in the waiting stops') }}<span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('The store waits for another truck.') }}</span></span>
                                        </label>
                                        <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-300">
                                            <input type="radio" name="how" value="removed" class="mt-0.5" @checked(old('_dialog') === 'remove-stop-' . $stop->id && old('how') === 'removed')>
                                            <span>{{ __('Remove it') }}<span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('It leaves the trip and is not scheduled again. It stays under Sent away on the waiting stops, where you can put it back.') }}</span></span>
                                        </label>
                                    </fieldset>
                                    <x-work.field :label="__('Note (optional)')">
                                        <input type="text" name="note" maxlength="500" value="{{ old('_dialog') === 'remove-stop-' . $stop->id ? old('note') : '' }}" class="work-input">
                                    </x-work.field>
                                </x-work.dialog>
                            @endif
                        </div>

                        @if ($delivering)
                            {{-- On its own row under the store, indented past the number. --}}
                            {{-- A phone needs the full width: there it covers the route line. --}}
                            {{-- trip.js takes each store in order: 1 the result buttons, 2 the file (required when Served), 3 the note (last, optional).
                                 The next store opens when this one is complete. Without the script everything shows. --}}
                            <fieldset data-result-box class="relative col-span-full mt-3 flex min-w-0 flex-wrap items-center gap-2 bg-white text-sm dark:bg-gray-800 sm:col-start-2">
                                <legend class="sr-only">{{ __('Result for :store', ['store' => $stop->store_name]) }}</legend>
                                {{-- Two large buttons, each with its own icon and a line saying what it means: the depot presses
                                     these on a phone. Pale with a coloured border until chosen, then solid with a check, so a
                                     colour alone never says which one it is. --}}
                                @foreach ([
                                    'served' => [
                                        __('Served'), __('Store received it'),
                                        'border-emerald-600 bg-emerald-50 text-emerald-800 hover:bg-emerald-100 dark:border-emerald-400 dark:bg-emerald-400/10 dark:text-emerald-200 peer-checked:border-emerald-600 peer-checked:bg-emerald-600 peer-checked:text-white',
                                        'M10 18a8 8 0 100-16 8 8 0 000 16zm3.86-9.81a.75.75 0 00-1.22-.88l-3.24 4.53-1.62-1.62a.75.75 0 00-1.06 1.06l2.25 2.25a.75.75 0 001.14-.09l3.75-5.25z',
                                    ],
                                    'backload' => [
                                        __('Backload'), __('Goods came back'),
                                        'border-amber-500 bg-amber-50 text-amber-900 hover:bg-amber-100 dark:border-amber-400 dark:bg-amber-400/10 dark:text-amber-200 peer-checked:border-amber-500 peer-checked:bg-amber-500 peer-checked:text-gray-900',
                                        'M7.793 2.232a.75.75 0 01-.025 1.06L3.622 7.25h10.003a5.375 5.375 0 010 10.75H10.75a.75.75 0 010-1.5h2.875a3.875 3.875 0 000-7.75H3.622l4.146 3.957a.75.75 0 01-1.036 1.085l-5.5-5.25a.75.75 0 010-1.085l5.5-5.25a.75.75 0 011.06.025z',
                                    ],
                                    'cancelled' => [
                                        __('Cancelled'), __('Nothing delivered'),
                                        'border-gray-400 bg-gray-50 text-gray-700 hover:bg-gray-100 dark:border-gray-500 dark:bg-gray-400/10 dark:text-gray-200 peer-checked:border-gray-600 peer-checked:bg-gray-600 peer-checked:text-white',
                                        'M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z',
                                    ],
                                ] as $value => [$label, $meaning, $chosen, $icon])
                                    <label class="relative flex-1 cursor-pointer sm:flex-none">
                                        <input type="radio" form="results-form" name="results[{{ $stop->id }}]" value="{{ $value }}" @checked($stop->result === $value) class="peer sr-only">
                                        <span class="flex min-h-14 items-center gap-2.5 rounded-xl border-2 px-3 py-2 font-medium shadow-sm transition duration-200 peer-focus-visible:ring-4 peer-focus-visible:ring-indigo-200 peer-active:scale-95 peer-checked:shadow-md peer-checked:[&>svg.tick]:block {{ $chosen }}">
                                            <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="h-6 w-6 shrink-0"><path fill-rule="evenodd" d="{{ $icon }}" clip-rule="evenodd"/></svg>
                                            <span class="leading-tight">
                                                <span class="block font-semibold">{{ $label }}</span>
                                                <span class="block text-xs opacity-80">{{ $meaning }}</span>
                                            </span>
                                            <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="tick ml-auto hidden h-5 w-5 shrink-0"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd"/></svg>
                                        </span>
                                    </label>
                                @endforeach
                            </fieldset>
                        @endif

                        {{-- Shown by trip.js on a store marked Served that has no file yet: the upload is required then, not for a backload. --}}
                        @if ($delivering)
                            <p data-need-file @if (! $lacksFile($stop)) hidden @endif class="col-start-2 mt-2 flex items-center gap-1.5 text-sm font-medium text-amber-800 dark:text-amber-200 sm:col-end-4">
                                <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 shrink-0"><path d="M9.25 13.25a.75.75 0 001.5 0V4.636l2.955 3.129a.75.75 0 001.09-1.03l-4.25-4.5a.75.75 0 00-1.09 0l-4.25 4.5a.75.75 0 101.09 1.03L9.25 4.636v8.614z"/><path d="M3.5 12.75a.75.75 0 00-1.5 0v2.5A2.75 2.75 0 004.75 18h10.5A2.75 2.75 0 0018 15.25v-2.5a.75.75 0 00-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5z"/></svg>
                                {{ __('The files are required when the store is served. Use Edit files & note to add them.') }}
                            </p>
                        @endif

                        {{-- Always there, so trip.js can redraw it. While the truck is out (the results window) it stays hidden: the files
                             are shown, opened and removed inside the window, and only counted on the edit button. --}}
                        <div class="col-start-2 mt-2 empty:hidden sm:col-end-4" @if ($delivering) data-no-add hidden @endif data-documents="{{ route('trips.stops.documents.index', [$trip->id, $stop->id]) }}">@include('trips.partials.stop-documents', ['stopId' => (int) $stop->id, 'documents' => $documents->get($stop->id, collect()), 'types' => $typesOf($stop)])</div>

                        {{-- The note is typed in the window (trip.js); this hidden input is what the form posts. The edit button opens the same
                             window again for the files and the note. No display class on the wrapper, so `hidden` works. --}}
                        @if ($delivering)
                            <div data-edit-box class="col-start-2 mt-2 sm:col-end-4">
                                <input type="hidden" form="results-form" name="remarks[{{ $stop->id }}]" value="{{ $stop->remarks }}">
                                <p data-note-line @if (! $stop->remarks) hidden @endif class="mb-2 text-sm text-gray-600 dark:text-gray-300"><span class="font-medium">{{ __('Note') }}:</span> <span data-note-text>{{ $stop->remarks }}</span></p>
                                <button type="button" data-edit-result class="inline-flex min-h-10 items-center gap-1.5 rounded-lg border border-gray-300 px-3 text-sm font-semibold text-gray-700 transition hover:border-indigo-400 focus:outline-none focus:ring-4 focus:ring-indigo-200 dark:border-gray-600 dark:text-gray-200 sm:min-h-9">
                                    <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4"><path d="M13.586 3.586a2 2 0 112.828 2.828l-.793.793-2.828-2.828.793-.793zM11.379 5.793L3 14.172V17h2.828l8.38-8.379-2.83-2.828z"/></svg>
                                    {{ __('Edit files & note') }}
                                    @php($fileCount = $documents->get($stop->id, collect())->count())
                                    <span data-file-count data-one="{{ __('1 file') }}" data-many="{{ __(':count files') }}" @if (! $fileCount) hidden @endif
                                          class="rounded-full border border-indigo-300 bg-indigo-50 px-2 py-0.5 text-xs font-semibold text-indigo-800 dark:border-indigo-400/40 dark:bg-indigo-400/10 dark:text-indigo-200">{{ $fileCount === 1 ? __('1 file') : __(':count files', ['count' => $fileCount]) }}</span>
                                </button>
                            </div>
                        @endif
                    </li>
                @empty
                    <li class="py-3 text-sm text-gray-500 dark:text-gray-400">{{ $canEditStops ? __('No stops yet. Add one with its store code.') : __('No stops.') }}</li>
                @endforelse
            </ol>

            @if ($canEditStops)
                <form method="POST" action="{{ route('trips.stops.store', $trip->id) }}" class="mt-3 flex flex-wrap gap-2 border-t border-gray-100 pt-3 dark:border-gray-700">
                    @csrf
                    {{-- The same suggestions as the Stores boxes of Add trip (ui/store-suggest.js, started by trip.js). --}}
                    <div data-store-suggest data-search-url="{{ route('trips.stops.find', $trip->id) }}" data-empty="{{ __('No store matches. Press Enter to use what you typed.') }}" class="relative min-w-0 flex-1 sm:max-w-md">
                        <input type="text" name="store_code" required maxlength="30" autocomplete="off" autocapitalize="off" spellcheck="false"
                               role="combobox" aria-autocomplete="list" aria-expanded="false"
                               placeholder="{{ __('Search a store, or type its code, e.g. 10000675') }}" aria-label="{{ __('Store code') }}" class="work-input font-mono">
                    </div>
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
                {{-- Asks once the driver has signed (trip.js refuses an empty pad first, then ui/work.js asks): sending a truck out
                     cannot be taken back. A trip the trucker has not confirmed says so in the question too. --}}
                <form method="POST" action="{{ route('trips.dispatch', $trip->id) }}" data-signature-form
                      data-unsigned="{{ __('The driver has to sign first.') }}" class="space-y-3"
                      data-confirm="{{ trans_choice(':plate leaves with :count store. The driver\'s signature is kept and the truck is released.|:plate leaves with :count stores. The driver\'s signature is kept and the truck is released.', $stops->count(), ['plate' => $trip->plate_number])
                          . ($unconfirmedDispatch ? ' ' . __('The trucker has not confirmed it: the trip is tagged "Not confirmed by trucker" and the trucker is told.') : '') }}"
                      data-confirm-title="{{ __('Dispatch this truck?') }}" data-confirm-yes="{{ __('Dispatch') }}">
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

                @if ($canArchive)
                    @include('trips.partials.archive-card')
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
             (form="results-form"), Close trip saves them and closes in one press. The last answer asks the Close trip
             question and then sends the form by itself (trip.js, sendWhenAnswered); the server closes the trip when
             nothing is in the way, so these buttons are the way back when it could not or was declined. trip.js rewrites the note under the title as the stores are
             answered. --}}
        @if ($delivering)
            <x-work.action-bar class="grid grid-cols-2 gap-2 sm:flex sm:shrink-0">
                <x-slot:title>
                    <span class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-bold text-indigo-800 dark:bg-indigo-400/20 dark:text-indigo-200">{{ __('Step 2') }}</span>
                        {{ __('Close the trip') }}
                    </span>
                    <span data-close-note data-needs-start="{{ __('Waiting for the driver to press Start trip. A trip cannot be closed before it is started.') }}" data-waiting="{{ $texts['waiting'] }}" data-files="{{ $texts['files'] }}" data-ready="{{ $texts['ready'] }}" data-back="{{ $texts['back'] }}"
                          class="mt-1 block text-sm font-normal text-gray-500 dark:text-gray-400">{{ $awaitsStart ? __('Waiting for the driver to press Start trip. A trip cannot be closed before it is started.') : $say($waiting ? $texts['waiting'] : ($missing ? $texts['files'] : $texts['ready'] . ($backload ? ' ' . $texts['back'] : ''))) }}</span>
                </x-slot:title>
                <x-work.button form="results-form" :formaction="route('trips.close', $trip->id)" data-close-trip :disabled="$waiting > 0 || $missing > 0 || $awaitsStart" :data-needs-start="$awaitsStart ? '1' : null"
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
                    {{-- A trip with no stores cannot be confirmed (the server refuses it too). --}}
                    <x-work.button class="w-full" :disabled="$stops->isEmpty()" :title="$stops->isEmpty() ? __('This trip has no stores yet.') : null">{{ __('Confirm trip') }}</x-work.button>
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
