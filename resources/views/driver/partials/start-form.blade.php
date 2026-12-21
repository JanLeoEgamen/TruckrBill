{{-- The Start trip form of one trip (driver/trips). `$bar` = it floats at the bottom of the screen (the first trip to start),
     otherwise it sits inside the trip's card. driver-live.js asks first (data-confirm), then reads the place just before the
     post (data-arrive); with live position on (data-share-trip) the same press also starts sharing the truck's place. --}}
@php
    $consent = __('The time and where you are are kept with the trip.')
        . ($trip->live ? ' ' . __('Your location is then shared with dispatch while you drive, until you press Stop or the trip is closed. Keep this page open with the screen on.') : '');
@endphp
<form method="POST" action="{{ route('driver.started', $trip->id) }}" data-arrive @if ($trip->live) data-share-trip="{{ $trip->id }}" @endif
      data-confirm="{{ $consent }}" data-confirm-title="{{ __('Start this trip?') }}" data-confirm-yes="{{ __('Start trip') }}" data-confirm-no="{{ __('Not yet') }}"
      @class([
          'action-bar__panel flex items-center justify-between gap-3 rounded-2xl border-2 border-indigo-500 bg-white/95 px-4 py-3 shadow-card-lift backdrop-blur dark:bg-gray-800/95' => $bar,
          'mt-4 rounded-2xl border border-indigo-200 bg-indigo-50 p-3 dark:border-gray-600 dark:bg-gray-700' => ! $bar,
      ])>
    @csrf
    <input type="hidden" name="latitude">
    <input type="hidden" name="longitude">

    @if ($bar)
        <div class="flex min-w-0 items-start gap-3">
            <span class="relative mt-1.5 flex h-3 w-3 shrink-0" aria-hidden="true">
                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-indigo-400 opacity-75 [animation-iteration-count:5]"></span>
                <span class="relative inline-flex h-3 w-3 rounded-full bg-indigo-600"></span>
            </span>
            <div class="min-w-0">
                <p class="text-base font-bold leading-snug text-gray-900 dark:text-white">{{ __('Ready to leave?') }}</p>
                <p class="truncate text-sm text-gray-500 dark:text-gray-400">{{ $trip->plate }}</p>
            </div>
        </div>
        <x-work.button class="shrink-0">{{ __('Start trip') }}</x-work.button>
    @else
        <p class="text-sm text-gray-700 dark:text-gray-200">{{ __('Press this when the truck leaves.') }}</p>
        <x-work.button class="mt-2">{{ __('Start trip') }}</x-work.button>
    @endif
</form>
