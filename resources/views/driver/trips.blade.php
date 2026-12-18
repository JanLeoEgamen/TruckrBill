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
<x-public-page :title="__('My trips')" :account="false" :card="false">
    <x-slot name="head">
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">
        {{-- A trip changes while the truck is out: the page keeps itself up to date. --}}
        <meta http-equiv="refresh" content="120">
    </x-slot>

    <section class="animate-fade-up relative overflow-hidden rounded-3xl bg-hero p-6 text-white shadow-card-lift sm:p-8">
        <span class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full bg-white/10" aria-hidden="true"></span>
        <p class="relative text-sm font-medium text-white/75">{{ $company }}</p>
        <h1 class="relative mt-1 text-3xl font-bold tracking-tight">{{ __('Hi, :name', ['name' => $name]) }}</h1>
        <p class="relative mt-1 text-sm text-white/75">{{ trans_choice(':count trip coming up|:count trips coming up', $next->count()) }}</p>
    </section>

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
                                        <div class="mt-1 flex flex-wrap items-center gap-2">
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

    <form method="POST" action="{{ route('driver.sign-out') }}" class="mt-8 text-center">
        @csrf
        <x-work.button variant="secondary">{{ __('Not you? Sign out') }}</x-work.button>
    </form>
</x-public-page>
