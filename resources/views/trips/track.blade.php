{{-- A trip followed by its tracking link (TripTrackingController::show): public, no login. It prints only
     what the controller hands it; never pass it the trip row. Its motion is in app.css ("Tracking page"). --}}
@php
    $live = ! in_array($status, ['closed', 'cancelled'], true);
    $headline = match ($status) {
        'confirmed' => 'Truck confirmed',
        'dispatched' => 'On the way',
        'closed' => 'Trip completed',
        'cancelled' => 'Trip cancelled',
        default => 'Delivery scheduled',
    };
    $steps = ['Scheduled', 'Confirmed', 'On the road', 'Completed'];
    // How far along the road the truck is, 0 to 1.
    $road = max(0, min($at, count($steps) - 1)) / (count($steps) - 1);
    $served = $stops->where('result', 'served')->count();
@endphp
<x-public-page :title="__('Trip') . ' ' . $plate" :account="false" :card="false">
    <x-slot name="head">
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">
        {{-- It keeps itself up to date while something can still change. --}}
        @if ($live)
            <meta http-equiv="refresh" content="60">
        @endif
    </x-slot>

    <section class="animate-fade-up relative overflow-hidden rounded-3xl bg-hero p-6 text-white shadow-card-lift sm:p-8">
        <span class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full bg-white/10" aria-hidden="true"></span>
        <span class="pointer-events-none absolute -left-10 top-24 h-32 w-32 rounded-full bg-white/5" aria-hidden="true"></span>

        {{-- ONE status cue (the stepper below tells the stage); the headline carries the live dot. --}}
        <p class="relative flex items-center gap-2 text-sm font-semibold text-white/80">
            @if ($status === 'dispatched')
                <span class="inline-block h-2 w-2 animate-live-dot rounded-full bg-white" aria-hidden="true"></span>
            @endif
            {{ __($headline) }}
        </p>

        <h1 class="relative mt-1 text-4xl font-bold tracking-tight">{{ $plate }}</h1>
        <p class="relative mt-2 text-sm text-white/75">
            <span class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($date)->format('D, M j, Y') }}</span>
            @foreach (array_filter([$depot, $truckType, $callTime]) as $fact)
                <span class="whitespace-nowrap"><span class="mx-1 text-white/40" aria-hidden="true">·</span>{{ $fact }}</span>
            @endforeach
        </p>

        @if ($at >= 0)
            <div class="relative mt-7" aria-hidden="true">
                <div class="track-drive relative mr-16 h-10" style="--road: {{ $road }}">
                    <svg @class(['absolute bottom-0 left-0 h-10 w-16', 'track-moving' => $status === 'dispatched']) viewBox="0 0 64 40" fill="none">
                        <g class="track-body">
                            <rect x="2" y="6" width="36" height="24" rx="4" fill="white" />
                            <path d="M13 24c0-8 6-12 15-12 0 8-5 13-12 12l-3 3" stroke="rgb(var(--brand-600))" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" />
                            <path d="M40 13h10c2 0 3 1 4 2l7 9v6H40z" fill="white" />
                            <path d="M44 17h6l5 7H44z" fill="rgb(var(--brand-600))" />
                        </g>
                        @foreach ([13, 50] as $axle)
                            <g class="track-wheel">
                                <circle cx="{{ $axle }}" cy="32" r="6.5" fill="rgb(var(--brand-900))" stroke="white" stroke-width="2.5" />
                                <path d="M{{ $axle }} 28.5v7M{{ $axle - 3.5 }} 32h7" stroke="white" stroke-width="1.5" />
                            </g>
                        @endforeach
                    </svg>
                </div>
                <div class="relative h-2.5 overflow-hidden rounded-full bg-white/15">
                    <span class="track-fill absolute inset-0 bg-indigo-300" style="--road: {{ $road }}"></span>
                    @if ($status === 'dispatched')
                        <span class="track-lane absolute inset-y-1 -left-6 right-0"></span>
                    @endif
                </div>
            </div>

            <ol class="relative mt-3 grid grid-cols-4 gap-1 text-[11px] leading-tight sm:text-xs">
                @foreach ($steps as $index => $step)
                    <li @class([
                            'text-center' => ! $loop->first && ! $loop->last,
                            'text-right' => $loop->last,
                            'font-bold text-white' => $index === min($at, count($steps) - 1),
                            'font-medium text-white/80' => $index < min($at, count($steps) - 1),
                            'text-white/45' => $index > $at,
                        ])
                        @if ($index === $at) aria-current="step" @endif>{{ __($step) }}</li>
                @endforeach
            </ol>
        @else
            <p class="relative mt-5 rounded-2xl bg-amber-100 p-3 text-sm font-semibold text-amber-900">{{ __('This trip was cancelled.') }}</p>
        @endif
    </section>

    @if ($dispatchedAt || $closedAt)
        <dl class="animate-fade-up mt-4 grid grid-cols-2 gap-3" style="animation-delay: 45ms">
            @foreach (['Left the depot' => $dispatchedAt, 'Completed' => $closedAt] as $what => $when)
                @if ($when)
                    <div class="rounded-2xl bg-white p-4 shadow-card last:odd:col-span-2 dark:bg-gray-800">
                        <dt class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __($what) }}</dt>
                        <dd class="mt-1 text-lg font-bold text-gray-900 dark:text-white">{{ \Illuminate\Support\Carbon::parse($when)->format('g:i A') }}</dd>
                        <dd class="text-xs text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Carbon::parse($when)->format('M j') }}</dd>
                    </div>
                @endif
            @endforeach
        </dl>
    @endif

    {{-- ONE card: the map first, then the stores in order. The map shows only what MapPins::forTrip picked, never the depot (TripTrackingController). --}}
    @if ($stops->isNotEmpty())
        <section class="animate-fade-up mt-4 rounded-3xl bg-white p-5 shadow-card sm:p-8 dark:bg-gray-800" style="animation-delay: 90ms">
            <div class="flex items-baseline justify-between gap-3">
                <h2 class="text-lg font-bold text-gray-900 dark:text-white">{{ __('Stores') }} ({{ $stops->count() }})</h2>
                <p class="text-xs font-semibold text-indigo-700 dark:text-indigo-300">{{ __(':served of :total delivered', ['served' => $served, 'total' => $stops->count()]) }}</p>
            </div>

            @if ($mapPins && ($mapPins['stops'] || $mapPins['truck'] || $mapPins['missing']))
                <div class="mt-4">
                    <x-trip-map :pins="$mapPins" :maps="$maps" public />
                    @if ($mapPins['stops'] || $mapPins['truck'])
                        <x-page-module name="trip-map" />
                    @endif
                </div>
            @endif

            <ol class="mt-6 border-t border-gray-100 pt-6 dark:border-gray-700" data-stagger>
                @foreach ($stops as $stop)
                    <li class="relative flex gap-3 {{ $loop->last ? '' : 'pb-6' }}">
                        @unless ($loop->last)
                            <span class="absolute bottom-0 left-[1.1rem] top-9 border-l-2 border-dashed border-gray-200 dark:border-gray-600" aria-hidden="true"></span>
                        @endunless

                        <span @class([
                                'flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                                'bg-indigo-600' => $stop->result === 'served',
                                'bg-amber-500' => $stop->result === 'backload',
                                'bg-gray-500' => $stop->result === 'cancelled',
                                'border-2 border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200' => ! $stop->result,
                            ])>
                            @if ($stop->result)
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="white" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ match ($stop->result) { 'served' => 'M5 12.5l4.5 4.5L19 7.5', 'cancelled' => 'M6 12h12', default => 'M7 7l10 10M17 7L7 17' } }}" /></svg>
                            @else
                                {{ $loop->iteration }}
                            @endif
                        </span>

                        <div class="min-w-0 flex-1">
                            <p class="font-semibold leading-snug text-gray-900 dark:text-white">{{ $stop->name }}</p>
                            <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">{{ $stop->place }}</p>
                            {{-- A store still waiting needs no pill: its numbered circle already says so. --}}
                            @if ($stop->result)
                                <x-work.status class="mt-2" :status="$stop->result"
                                               :label="$stop->result === 'served' ? 'Delivered' : 'Not delivered'" />
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    <p class="mt-5 text-center text-xs text-gray-400 dark:text-gray-500">
        @if ($live)
            <span class="mr-1 inline-block h-2 w-2 animate-live-dot rounded-full bg-indigo-500" aria-hidden="true"></span>
        @endif
        {{ __('Updated :time.', ['time' => now()->format('M j, g:i A')]) }}
        @if ($live)
            {{ __('This page refreshes every minute.') }}
        @endif
    </p>
</x-public-page>
