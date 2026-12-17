{{-- A trip followed by its tracking link (TripTrackingController::show): public, no login. It prints only
     what the controller hands it; never pass it the trip row. --}}
<x-public-page :title="__('Trip') . ' ' . $plate" :account="false">
    <x-slot name="head">
        <meta name="robots" content="noindex, nofollow">
        <meta name="referrer" content="no-referrer">
        {{-- It keeps itself up to date while something can still change. --}}
        @if (! in_array($status, ['closed', 'cancelled'], true))
            <meta http-equiv="refresh" content="60">
        @endif
    </x-slot>

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ $plate }}</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400">
                {{ \Illuminate\Support\Carbon::parse($date)->format('l, M j, Y') }}{{ $callTime ? ' · ' . $callTime : '' }}
                · {{ $depot }} · {{ $truckType }}
            </p>
        </div>
        <x-work.status :status="$status" :label="$label" />
    </div>

    <div class="mt-5">
        @if ($at < 0)
            <p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-900/30 dark:text-amber-200">{{ __('This trip was cancelled.') }}</p>
        @else
            <x-work.progress :steps="['Scheduled', 'Confirmed', 'On the road', 'Completed']" :current="$at" />
        @endif
    </div>

    @if ($dispatchedAt || $closedAt)
        <dl class="mt-4 flex flex-wrap gap-x-8 gap-y-2 text-sm text-gray-500 dark:text-gray-400">
            @foreach (['Left the depot' => $dispatchedAt, 'Completed' => $closedAt] as $what => $when)
                @if ($when)
                    <div>
                        <dt>{{ __($what) }}</dt>
                        <dd class="font-semibold text-gray-900 dark:text-white">{{ \Illuminate\Support\Carbon::parse($when)->format('M j, g:i A') }}</dd>
                    </div>
                @endif
            @endforeach
        </dl>
    @endif

    @if ($stops->isNotEmpty())
        <h2 class="mb-2 mt-8 font-semibold text-gray-900 dark:text-white">{{ __('Stores') }} ({{ $stops->count() }})</h2>
        <ol class="divide-y divide-gray-100 dark:divide-gray-700">
            @foreach ($stops as $stop)
                <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                    <div class="min-w-0">
                        <p class="font-medium text-gray-900 dark:text-white">{{ $loop->iteration }}. {{ $stop->name }}</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $stop->place }}</p>
                    </div>
                    <x-work.status :status="$stop->result ?? 'pending'"
                                   :label="match ($stop->result) { 'served' => 'Delivered', 'backload' => 'Not delivered', default => 'Waiting' }" />
                </li>
            @endforeach
        </ol>
    @endif

    <p class="mt-6 text-xs text-gray-400 dark:text-gray-500">
        {{ __('Updated :time.', ['time' => now()->format('M j, g:i A')]) }}
        @if (! in_array($status, ['closed', 'cancelled'], true))
            {{ __('This page refreshes every minute.') }}
        @endif
    </p>
</x-public-page>
