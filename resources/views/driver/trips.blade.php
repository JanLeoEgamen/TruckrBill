{{-- A driver's own trips (DriverPassController::trips): public, kept by the phone's cookie. It prints only what the
     controller hands it; never pass it a trip row (it holds the rate). --}}
@php
    $day = function (string $date): string {
        $when = \Illuminate\Support\Carbon::parse($date);

        return match (true) {
            $when->isToday() => __('Today'),
            $when->isTomorrow() => __('Tomorrow'),
            $when->isYesterday() => __('Yesterday'),
            default => $when->format('l'),
        };
    };
@endphp
<x-driver-page :title="__('My trips')" :sign-out="true">
    <x-slot name="head">
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">
        {{-- A trip changes while the truck is out: the page keeps itself up to date. --}}
        @unless ($live['enabled'])
            <meta http-equiv="refresh" content="120">
        @endunless
    </x-slot>

    {{-- Right after a correct PIN: a green check bursts in, holds a moment and fades by itself (CSS only; it is
         gone at once with reduced motion, and never covers the page for a click). --}}
    @if ($welcome)
        <div class="pin-welcome" data-pin-welcome role="status" aria-label="{{ __('Signed in') }}">
            <div class="pin-welcome-badge">
                <svg viewBox="0 0 52 52" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path class="pin-welcome-check" d="M14 27l8 8 16-17" /></svg>
            </div>
            <p class="pin-welcome-text">{{ __('Hi, :name', ['name' => $name]) }}</p>
        </div>
    @endif

    {{-- Start trip / I arrived was kept: the shared effect (ui/celebrate.js reads this marker when the page loads). --}}
    @if ($celebrate)
        <span hidden data-flash="success" data-message="" data-celebrate="{{ $celebrate }}"></span>
    @endif

    <section class="animate-fade-up relative overflow-hidden rounded-3xl bg-hero p-6 text-white shadow-card-lift sm:p-8">
        <span class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full bg-white/10" aria-hidden="true"></span>
        <p class="relative text-sm font-medium text-white/75">{{ $company }}</p>
        <h1 class="relative mt-1 text-3xl font-bold tracking-tight">{{ __('Hi, :name', ['name' => $name]) }}</h1>
        <p class="relative mt-1 text-sm text-white/75">{{ trans_choice(':count trip coming up|:count trips coming up', $next->count()) }}</p>
    </section>

    @if ($notice)
        <p role="status" class="mt-4 rounded-2xl bg-amber-100 p-3 text-sm font-semibold text-amber-900">{{ $notice }}</p>
    @endif

    @php
        // The first trip that is on the road and not started: its Start trip button floats at the bottom of the screen.
        $barTrip = $next->first(fn ($trip) => $trip->canStart);
    @endphp

    @foreach ([[$next, __('Coming up'), false], [$done, __('Completed lately'), true]] as [$list, $heading, $past])
        @continue($past && $list->isEmpty())

        <h2 class="mb-2 mt-6 text-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $heading }}</h2>

        @if ($list->isEmpty())
            <x-work.empty icon="trips" :message="__('No trips for you yet. When your trucker confirms one, it shows here.')" />
        @endif

        <div class="space-y-3" data-stagger>
            @foreach ($list as $trip)
                <article class="overflow-hidden rounded-3xl bg-white shadow-card dark:bg-gray-800">
                    {{-- The stores on a map (stores only, never the depot; none when an admin turned maps off). The card below slides over its bottom. --}}
                    @if ($trip->pins)
                        <x-trip-map :pins="$trip->pins" :maps="$maps" public flush />
                    @endif

                    <div @class(['relative z-10 bg-white p-5 dark:bg-gray-800', '-mt-6 rounded-t-3xl shadow-card-lift' => $trip->pins])>
                    @if ($trip->pins)
                        <span class="mx-auto mb-3 block h-1 w-10 rounded-full bg-gray-200 dark:bg-gray-600" aria-hidden="true"></span>
                    @endif

                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <p class="text-sm font-semibold text-indigo-700 dark:text-indigo-300">{{ $day($trip->date) }} &middot; {{ \Illuminate\Support\Carbon::parse($trip->date)->format('M j') }}</p>
                            <h3 class="text-2xl font-bold tracking-tight text-gray-900 dark:text-white">{{ $trip->plate }}</h3>
                        </div>
                        <x-work.status :status="$trip->status" :label="$trip->label" />
                    </div>

                    <ul class="mt-2 flex flex-wrap gap-2 text-xs font-semibold text-gray-600 dark:text-gray-300">
                        @foreach (array_filter([$trip->depot, $trip->truckType, $trip->callTime ? __('Call time') . ' ' . $trip->callTime : null]) as $fact)
                            <li class="rounded-full bg-gray-100 px-3 py-1 dark:bg-gray-700">{{ $fact }}</li>
                        @endforeach
                    </ul>

                    @php
                        // Step by step while the truck is out: Start trip (when that button is on), then each store in order (when I arrived
                        // is on). The store whose turn it is has the buttons; the ones after it wait, the ones before it are done.
                        $hasStart = $trip->canStart || $trip->startedAt;
                        $byStore = $live['arrived'];
                        $stepping = $trip->status === 'dispatched' && ($hasStart || $byStore);
                        $stepStops = $byStore ? $trip->stops : collect();
                        $stepTotal = ($hasStart ? 1 : 0) + $stepStops->count();
                        $stepDone = ($trip->startedAt ? 1 : 0) + $stepStops->filter(fn ($s) => $s->arrivedAt || $s->result)->count();
                        $currentStop = $stepping && ! $trip->canStart ? $stepStops->first(fn ($s) => ! $s->arrivedAt && ! $s->result) : null;
                    @endphp

                    @if ($stepping && $stepTotal > 0)
                        <div class="mt-4" role="status">
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                {{ $stepDone >= $stepTotal ? __('All steps done') : __('Step :n of :total', ['n' => $stepDone + 1, 'total' => $stepTotal]) }}
                            </p>
                            <div class="mt-1.5 flex gap-1" aria-hidden="true">
                                @for ($i = 0; $i < $stepTotal; $i++)
                                    <span @class(['h-1.5 flex-1 rounded-full', 'bg-indigo-600' => $i < $stepDone, 'bg-gray-200 dark:bg-gray-600' => $i >= $stepDone])></span>
                                @endfor
                            </div>
                            <p class="mt-2 text-sm font-semibold text-gray-900 dark:text-white">
                                @if ($trip->canStart)
                                    {{ __('Start the trip when the truck leaves.') }}
                                @elseif ($currentStop)
                                    {{ __('Go to :store, then press I arrived.', ['store' => $currentStop->name]) }}
                                @else
                                    {{ __('You have reached every store. Dispatch closes the trip when you are back.') }}
                                @endif
                            </p>
                        </div>
                    @endif

                    {{-- Start trip: the first trip to start floats at the bottom of the screen (below); a second one has its button here. --}}
                    @if ($trip->canStart)
                        @if ($barTrip && $barTrip->id === $trip->id)
                            <p class="mt-4 rounded-2xl border border-indigo-200 bg-indigo-50 p-3 text-sm text-gray-700 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200">{{ __('The truck is on the road. Press the button at the bottom of the screen when it leaves.') }}</p>
                        @else
                            @include('driver.partials.start-form', ['trip' => $trip, 'bar' => false])
                        @endif
                    @elseif ($trip->startedAt)
                        <p class="mt-4 inline-flex items-center gap-2 rounded-full bg-indigo-50 px-3 py-1.5 text-sm font-semibold text-indigo-700 dark:bg-gray-700 dark:text-indigo-300">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7" /></svg>
                            {{ __('You started at :time', ['time' => \Illuminate\Support\Carbon::parse($trip->startedAt)->format('g:i A')]) }}
                        </p>
                    @endif

                    @if ($trip->live)
                        {{-- Start driving (resources/js/pages/driver-live.js). Pressing it is the driver's consent: nothing is sent before. --}}
                        <div data-live-trip="{{ $trip->id }}" data-url="{{ route('driver.position', $trip->id) }}" data-every="{{ $live['interval'] }}" data-token="{{ csrf_token() }}"
                             data-on="{{ __('Sharing your location. Last sent :time.') }}" data-waiting="{{ __('Sharing your location. Waiting for the first fix...') }}"
                             data-denied="{{ __('Location is blocked. Allow it for this page in your phone settings, then press Start driving.') }}"
                             data-insecure="{{ __('This page is not on a secure (https) address, so the phone will not share its location. Open the app from its https address.') }}"
                             data-unavailable="{{ __('This phone cannot share its location.') }}" data-lost="{{ __('No signal. Still trying.') }}"
                             data-ended="{{ __('Sharing stopped.') }}"
                             class="mt-4 rounded-2xl border border-indigo-200 bg-indigo-50 p-3 dark:border-gray-600 dark:bg-gray-700">
                            <p class="text-sm text-gray-700 dark:text-gray-200">{{ __('While you drive, your location is shared with dispatch. It stops when you press Stop, or when the trip is closed. Keep this page open with the screen on.') }}</p>
                            <p data-live-status role="status" class="mt-2 hidden text-sm font-semibold text-indigo-800 dark:text-indigo-200"></p>
                            <div class="mt-2">
                                <x-work.button type="button" data-live-start>{{ __('Start driving') }}</x-work.button>
                                <x-work.button type="button" variant="secondary" class="hidden" data-live-stop>{{ __('Stop') }}</x-work.button>
                            </div>
                        </div>
                    @endif

                    @if ($trip->status === 'cancelled')
                        <p class="mt-4 rounded-2xl bg-amber-100 p-3 text-sm font-semibold text-amber-900">{{ __('This trip was cancelled. Do not go.') }}</p>
                    @elseif ($trip->stops->isNotEmpty())
                        {{-- The stops as a route: a dotted line joins the numbers, like the trip's map. --}}
                        <ol class="mt-5">
                            @foreach ($trip->stops as $stop)
                                @php
                                    $waits = $stepping && $byStore && ! $stop->arrivedAt && ! $stop->result && (! $currentStop || $currentStop->id !== $stop->id);
                                    $now = $currentStop && $currentStop->id === $stop->id;
                                @endphp
                                <li @class([
                                    'relative flex gap-3 pb-5',
                                    'opacity-60' => $waits,
                                    'before:absolute before:bottom-0 before:left-4 before:top-9 before:-ml-px before:border-l-2 before:border-dashed before:border-gray-300 dark:before:border-gray-600' => ! $loop->last,
                                ])>
                                    <span @class([
                                        'relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                                        'bg-indigo-600 text-white' => $stop->result === 'served' || ($stepping && $stop->arrivedAt),
                                        'ring-4 ring-indigo-200 dark:ring-indigo-900' => $now,
                                        'bg-amber-500 text-white' => $stop->result === 'backload',
                                        'bg-gray-500 text-white' => $stop->result === 'cancelled',
                                        'border-2 border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200' => ! $stop->result,
                                    ])>
                                        @if ($stop->result === 'served' || ($stepping && $stop->arrivedAt))
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7" /></svg>
                                            <span class="sr-only">{{ $loop->iteration }}</span>
                                        @else
                                            {{ $loop->iteration }}
                                        @endif
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        @if ($now)
                                            <p class="text-xs font-bold uppercase tracking-wide text-indigo-700 dark:text-indigo-300">{{ __('Your next stop') }}</p>
                                        @endif
                                        <p class="font-semibold leading-snug text-gray-900 dark:text-white">{{ $stop->name }}</p>
                                        @if ($stop->address)
                                            <p class="text-sm text-gray-600 dark:text-gray-300">{{ $stop->address }}</p>
                                        @endif
                                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $stop->place }}</p>
                                        @if ($stop->arrivedAt && ! $stop->result)
                                            <p class="text-sm font-semibold text-indigo-700 dark:text-indigo-300">{{ __('You arrived at :time', ['time' => \Illuminate\Support\Carbon::parse($stop->arrivedAt)->format('g:i A')]) }}</p>
                                        @endif
                                        <div class="mt-2 flex flex-wrap items-center gap-2">
                                            @if ($stop->canArrive && ! $waits)
                                                <form method="POST" action="{{ route('driver.arrived', $stop->id) }}" data-arrive
                                                      data-confirm="{{ __('The time and where you are are kept with this stop.') }}" data-confirm-title="{{ __('Have you arrived at :store?', ['store' => $stop->name]) }}"
                                                      data-confirm-yes="{{ __('Yes, I am here') }}" data-confirm-no="{{ __('Not yet') }}">
                                                    @csrf
                                                    <input type="hidden" name="latitude">
                                                    <input type="hidden" name="longitude">
                                                    <x-work.button variant="secondary">{{ __('I arrived') }}</x-work.button>
                                                </form>
                                            @endif
                                            @if ($stop->result)
                                                <x-work.status :status="$stop->result" :label="match ($stop->result) { 'served' => 'Delivered', 'cancelled' => 'Cancelled', default => 'Not delivered' }" />
                                            @endif
                                            @unless ($waits)
                                            <a href="{{ $stop->map }}" target="_blank" rel="noopener noreferrer"
                                               class="inline-flex min-h-11 items-center gap-1.5 rounded-full bg-indigo-600 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-200 dark:focus:ring-gray-600">
                                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11l18-8-8 18-2-8-8-2z" /></svg>
                                                {{ __('Open in Maps') }}
                                            </a>
                                            @endunless
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                    </div>
                </article>
            @endforeach
        </div>
    @endforeach

    {{-- Step 1 floats at the bottom of the screen: the first trip still to start. It asks first (driver-live.js). --}}
    @if ($barTrip)
        <div class="h-24" aria-hidden="true"></div>
        <div data-driver-bar class="action-bar pointer-events-none fixed inset-x-0 bottom-0 z-30 px-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))]">
            <div class="pointer-events-auto mx-auto max-w-3xl">
                @include('driver.partials.start-form', ['trip' => $barTrip, 'bar' => true])
            </div>
        </div>
    @endif

    @if ($maps['enabled'] && $next->contains(fn ($trip) => $trip->pins))
        <x-page-module name="trip-map" />
    @endif

    @if ($live['enabled'] || $live['arrived'] || $live['started'])
        {{-- With live position on, the script refreshes the page (not a meta tag), so it can keep sharing. --}}
        @if ($live['enabled'])
            <span data-live-refresh hidden></span>
        @endif
        <x-page-module name="driver-live" />
    @endif
</x-driver-page>
