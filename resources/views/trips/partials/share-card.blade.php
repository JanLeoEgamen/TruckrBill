{{-- The tracking link of a trip (permission: share trips). trip.js copies it. --}}
<x-work.card :title="__('Tracking link')">
    <p class="mb-3 text-sm text-gray-500 dark:text-gray-400">
        {{ __('Anyone with the link can follow this trip without signing in: its status, truck and stores. Not the rate, the driver or the files.') }}
    </p>

    @if ($trip->share_token)
        @php $link = route('track.show', $trip->share_token); @endphp
        <input type="text" readonly value="{{ $link }}" aria-label="{{ __('Tracking link') }}" data-share-url class="work-input">

        <div class="mt-2 flex flex-wrap gap-2">
            <x-work.button type="button" data-share-copy>{{ __('Copy link') }}</x-work.button>
            <x-work.button variant="secondary" :href="$link" target="_blank" rel="noopener" data-soft-nav="off">{{ __('Open') }}</x-work.button>
        </div>

        <form method="POST" action="{{ route('trips.share.destroy', $trip->id) }}" class="mt-3 border-t border-gray-100 pt-3 dark:border-gray-700"
              data-confirm="{{ __('Everyone who has the link loses it. A new link can be made afterwards.') }}"
              data-confirm-title="{{ __('Turn off the link?') }}" data-confirm-yes="{{ __('Turn off') }}" data-confirm-danger>
            @csrf
            @method('DELETE')
            <x-work.button variant="danger">{{ __('Turn off link') }}</x-work.button>
        </form>

        <p class="mt-2 text-xs text-gray-400 dark:text-gray-500">{{ __('It stops working :days days after the trip is completed or cancelled.', ['days' => \App\Models\Trip::SHARE_DAYS]) }}</p>
    @else
        <form method="POST" action="{{ route('trips.share.store', $trip->id) }}">
            @csrf
            <x-work.button variant="secondary">{{ __('Create link') }}</x-work.button>
        </form>
    @endif
</x-work.card>
