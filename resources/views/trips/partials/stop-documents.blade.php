{{-- The files of one stop. Drawn with the page, and again by itself after an upload or a removal
     (pages/trip.js), so it must not rely on anything but $trip, $stopId and $documents. --}}
@php
    $user = auth()->user();
    $canUpload = $user->canAny(['manage trips', 'dispatch trips']) && in_array($trip->status, \App\Models\StopDocument::TRIP_STATUSES, true);
    $canRemove = $canUpload && (! $trip->bill_id || $user->can('manage trips'));
@endphp

@if ($documents->isNotEmpty() || $canUpload)
    <div class="flex flex-wrap items-center gap-2">
        @foreach ($documents as $document)
            <x-work.file-chip :url="route('trips.stops.documents.show', [$trip->id, $stopId, $document->id])" :path="$document->path" :name="$document->name">
                @if ($canRemove)
                    <button type="button" data-document-remove="{{ route('trips.stops.documents.destroy', [$trip->id, $stopId, $document->id]) }}"
                            data-document-name="{{ $document->name }}" aria-label="{{ __('Remove :name', ['name' => $document->name]) }}"
                            class="mr-1 flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-gray-500 transition hover:bg-red-50 hover:text-red-700 focus:outline-none focus:ring-4 focus:ring-indigo-200 aria-busy:[&>svg]:hidden dark:text-gray-300 dark:hover:bg-red-950 dark:hover:text-red-300">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                    </button>
                @endif
            </x-work.file-chip>
        @endforeach

        @if ($canUpload && $documents->count() < \App\Models\StopDocument::MAX)
            {{-- The input has no name and no form: trip.js sends each picked file by itself. --}}
            <label class="relative inline-flex min-h-10 cursor-pointer items-center gap-1.5 rounded-lg border border-gray-200 px-2.5 text-xs font-semibold text-gray-700 transition focus-within:ring-4 focus-within:ring-indigo-200 hover:border-indigo-400 aria-busy:pointer-events-none aria-busy:opacity-60 dark:border-gray-600 dark:text-gray-200 sm:min-h-8">
                <span data-document-spinner hidden aria-hidden="true" class="h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent"></span>
                <svg data-document-icon class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4m0 0L7 9m5-5 5 5M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
                <span data-document-label aria-live="polite">{{ __('Add files') }}</span>
                <input type="file" multiple accept="image/jpeg,image/png,image/webp,application/pdf" data-document-input
                       data-url="{{ route('trips.stops.documents.store', [$trip->id, $stopId]) }}" data-max="{{ \App\Models\StopDocument::MAX - $documents->count() }}"
                       aria-label="{{ __('Add files') }}" class="absolute inset-0 h-full w-full cursor-pointer opacity-0">
            </label>
        @endif
    </div>
@endif
