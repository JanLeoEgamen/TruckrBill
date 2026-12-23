{{-- Hide a trip from the Trips list, or bring it back (permission: archive trips), in any status. Nothing else about the trip changes.
     $finished = the daily run could take it too; if not, the card says the trip is still live. --}}
<x-work.card :title="__('Archive')">
    @if ($trip->archived_at)
        <p class="mb-3 text-sm text-gray-500 dark:text-gray-400">
            {{ __('This trip is archived. Bring it back to see it in the Trips list again. The automatic archiving will not hide it a second time.') }}
        </p>
        <form method="POST" action="{{ route('trips.unarchive', $trip->id) }}">
            @csrf
            <x-work.button variant="secondary">{{ __('Bring back') }}</x-work.button>
        </form>
    @else
        <p class="mb-3 text-sm text-gray-500 dark:text-gray-400">
            @if ($finished)
                {{ __('Nothing is left to do on this trip. Archiving takes it out of the Trips list. It stays on its bill and in the reports, and the Archived filter still shows it.') }}
            @else
                {{ __('This trip is not finished. Archiving only takes it out of the Trips list: it is still worked, billed and counted everywhere else, and the Archived filter still shows it.') }}
            @endif
        </p>
        {{-- Asks first: the button only opens the window, the trip is hidden when its own button is pressed. --}}
        <x-work.dialog name="archive-trip" :title="__('Archive this trip?')" :trigger="__('Archive trip')" :submit="__('Archive trip')" :dismiss="__('Keep it in the list')"
                       :action="route('trips.archive', $trip->id)"
                       :intro="$finished
                           ? __('It leaves the Trips list. It stays on its bill and in the reports, and the Archived filter still shows it. You can bring it back later.')
                           : __('This trip is not finished. It leaves the Trips list but is still worked, billed and counted everywhere else, and the Archived filter still shows it. You can bring it back later.')" />
    @endif
</x-work.card>
