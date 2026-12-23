{{-- The "Add files" button of a stop (or of one file type of a stop). The input has no name and no form: trip.js sends each
     picked file by itself, with data-type as its file type. Needs $trip, $stopId and $max; $typeId and $label are optional. --}}
<label class="relative inline-flex min-h-10 cursor-pointer items-center gap-1.5 rounded-lg border border-gray-200 px-2.5 text-xs font-semibold text-gray-700 transition focus-within:ring-4 focus-within:ring-indigo-200 hover:border-indigo-400 aria-busy:pointer-events-none aria-busy:opacity-60 dark:border-gray-600 dark:text-gray-200 sm:min-h-8">
    <span data-document-spinner hidden aria-hidden="true" class="h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent"></span>
    <svg data-document-icon class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4m0 0L7 9m5-5 5 5M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
    <span data-document-label aria-live="polite">{{ $label ?? __('Add files') }}</span>
    <input type="file" multiple accept="image/jpeg,image/png,image/webp,application/pdf" data-document-input
           @if (! empty($typeId)) data-type="{{ $typeId }}" @endif
           data-url="{{ route('trips.stops.documents.store', [$trip->id, $stopId]) }}" data-max="{{ $max }}"
           aria-label="{{ $label ?? __('Add files') }}" class="absolute inset-0 h-full w-full cursor-pointer opacity-0">
</label>
