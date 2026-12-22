{{-- One file of a stop, with its remove button. Used by stop-documents; needs $trip, $stopId, $document and $canRemove. --}}
<x-work.file-chip :url="route('trips.stops.documents.show', [$trip->id, $stopId, $document->id])" :path="$document->path" :name="$document->name">
    @if ($canRemove)
        <button type="button" data-document-remove="{{ route('trips.stops.documents.destroy', [$trip->id, $stopId, $document->id]) }}"
                data-document-name="{{ $document->name }}" aria-label="{{ __('Remove :name', ['name' => $document->name]) }}"
                class="mr-1 flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-gray-500 transition hover:bg-red-50 hover:text-red-700 focus:outline-none focus:ring-4 focus:ring-indigo-200 aria-busy:[&>svg]:hidden dark:text-gray-300 dark:hover:bg-red-950 dark:hover:text-red-300">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>
    @endif
</x-work.file-chip>
