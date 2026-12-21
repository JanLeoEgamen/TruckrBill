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

    <section class="animate-fade-up relative overflow-hidden rounded-3xl bg-hero p-6 text-white shadow-card-lift sm:p-8">
        <span class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full bg-white/10" aria-hidden="true"></span>
        <p class="relative text-sm font-medium text-white/75">{{ $company }}</p>
        <h1 class="relative mt-1 text-3xl font-bold tracking-tight">{{ __('Hi, :name', ['name' => $name]) }}</h1>
        <p class="relative mt-1 text-sm text-white/75">{{ trans_choice(':count trip coming up|:count trips coming up', $next->count()) }}</p>
    </section>

    @if ($notice)
        <p role="status" class="mt-4 rounded-2xl bg-amber-100 p-3 text-sm font-semibold text-amber-900">{{ $notice }}</p>
    @endif

    @foreach ([[$next, __('Coming up'), false], [$done, __('Completed lately'), true]] as [$list, $heading, $past])
        @continue($past && $list->isEmpty())

        <h2 class="mb-2 mt-6 text-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $heading }}</h2>

        @if ($list->isEmpty())
            <x-work.empty icon="trips" :message="__('No trips for you yet. When your trucker confirms one, it shows here.')" />
        @endif

        <div class="space-y-3" data-stagger>
            @foreach ($list as $trip)
                <article class="rounded-3xl bg-white p-5 shadow-card dark:bg-gray-800">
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

                    @if ($trip->live)
                        {{-- Start driving (resources/js/pages/driver-live.js). Pressing it is the driver's consent: nothing is sent before. --}}
                        <div data-live-trip="{{ $trip->id }}" data-url="{{ route('driver.position', $trip->id) }}" data-every="{{ $live['interval'] }}" data-token="{{ csrf_token() }}"
                             data-on="{{ __('Sharing your location. Last sent :time.') }}" data-waiting="{{ __('Sharing your location. Waiting for the first fix...') }}"
                             data-denied="{{ __('Location is blocked. Allow it for this page in your phone settings, then press Start driving.') }}"
                             data-unavailable="{{ __('This phone cannot share its location.') }}" data-lost="{{ __('No signal. Still trying.') }}"
                             data-ended="{{ __('Sharing stopped.') }}"
                             class="mt-3 rounded-2xl border border-indigo-200 bg-indigo-50 p-3 dark:border-gray-600 dark:bg-gray-700">
                            <p class="text-sm text-gray-700 dark:text-gray-200">{{ __('While you drive, your location is shared with dispatch. It stops when you press Stop, or when the trip is closed. Keep this page open with the screen on.') }}</p>
                            <p data-live-status role="status" class="mt-2 hidden text-sm font-semibold text-indigo-800 dark:text-indigo-200"></p>
                            <div class="mt-2">
                                <x-work.button type="button" data-live-start>{{ __('Start driving') }}</x-work.button>
                                <x-work.button type="button" variant="secondary" class="hidden" data-live-stop>{{ __('Stop') }}</x-work.button>
                            </div>
                        </div>
                    @endif

                    @if ($trip->status === 'cancelled')
                        <p class="mt-3 rounded-2xl bg-amber-100 p-3 text-sm font-semibold text-amber-900">{{ __('This trip was cancelled. Do not go.') }}</p>
                    @elseif ($trip->stops->isNotEmpty())
                        <ol class="mt-4 space-y-3">
                            @foreach ($trip->stops as $stop)
                                <li class="flex gap-3">
                                    <span @class([
                                        'flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                                        'bg-indigo-600 text-white' => $stop->result === 'served',
                                        'bg-amber-500 text-white' => $stop->result === 'backload',
                                        'border-2 border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200' => ! $stop->result,
                                    ])>{{ $loop->iteration }}</span>
                                    <div class="min-w-0 flex-1">
                                        <p class="font-semibold leading-snug text-gray-900 dark:text-white">{{ $stop->name }}</p>
                                        @if ($stop->address)
                                            <p class="text-sm text-gray-600 dark:text-gray-300">{{ $stop->address }}</p>
                                        @endif
                                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $stop->place }}</p>
                                        @if ($stop->arrivedAt && ! $stop->result)
                                            <p class="text-sm font-semibold text-indigo-700 dark:text-indigo-300">{{ __('You arrived at :time', ['time' => \Illuminate\Support\Carbon::parse($stop->arrivedAt)->format('g:i A')]) }}</p>
                                        @endif
                                        <div class="mt-1 flex flex-wrap items-center gap-2">
                                            @if ($stop->canArrive)
                                                <form method="POST" action="{{ route('driver.arrived', $stop->id) }}" data-arrive>
                                                    @csrf
                                                    <input type="hidden" name="latitude">
                                                    <input type="hidden" name="longitude">
                                                    <x-work.button variant="secondary">{{ __('I arrived') }}</x-work.button>
                                                </form>
                                            @endif
                                            @if ($stop->result)
                                                <x-work.status :status="$stop->result" :label="$stop->result === 'served' ? 'Delivered' : 'Not delivered'" />
                                            @endif
                                            <a href="{{ $stop->map }}" target="_blank" rel="noopener noreferrer"
                                               class="text-sm font-semibold text-indigo-700 underline-offset-4 hover:underline dark:text-indigo-300">{{ __('Open in Maps') }}</a>
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </article>
            @endforeach
        </div>
    @endforeach

    @if ($live['enabled'] || $live['arrived'])
        {{-- With live position on, the script refreshes the page (not a meta tag), so it can keep sharing. --}}
        @if ($live['enabled'])
            <span data-live-refresh hidden></span>
        @endif
        <x-page-module name="driver-live" />
    @endif
</x-driver-page>
