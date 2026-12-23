{{-- The files of one stop. Drawn with the page, and again by itself after an upload or a removal
     (pages/trip.js), so it must not rely on anything but $trip, $stopId, $documents and $types.
     $types = the file types its store's sale type asks for (System Configuration → Stop files): empty means any files go. --}}
@php
    $user = auth()->user();
    $types = $types ?? collect();
    $canUpload = $user->canAny(['manage trips', 'dispatch trips']) && in_array($trip->status, \App\Models\StopDocument::TRIP_STATUSES, true);
    $canRemove = $canUpload && (! $trip->bill_id || $user->can('manage trips'));
    // A stop's files are its proof of delivery, so there is no Add button while the trip still waits for its truck.
    $canAdd = $canUpload && in_array($trip->status, ['dispatched', 'closed'], true);
@endphp

@if ($types->isNotEmpty())
    @php
        $ofType = $documents->whereNotNull('file_type_id')->groupBy('file_type_id');
        // Files added before the types were set, or as a type that has since been removed.
        $others = $documents->filter(fn ($document) => ! $types->contains('id', $document->file_type_id));
        $short = $types->sum(fn ($type) => max(0, (int) $type->files - $ofType->get($type->id, collect())->count()));
    @endphp

    {{-- data-docs-missing: how many files the stop still lacks (trip.js keeps Close trip off while a Served store lacks any).
         data-can-upload: whether the Edit files window has anything to offer. data-other-room: how many files of no kind still fit
         (a Cancelled store takes any file, not the named ones). --}}
    <div data-doc-slots data-can-upload="{{ $canAdd ? 1 : 0 }}" data-other-room="{{ max(0, \App\Models\StopDocument::MAX - $documents->whereNull('file_type_id')->count()) }}" class="space-y-2">
        <span data-docs-missing="{{ $short }}" hidden></span>

        @foreach ($types as $type)
            @php
                $mine = $ofType->get($type->id, collect());
                $room = (int) $type->files - $mine->count();
            @endphp
            <div data-doc-type="{{ $type->id }}" data-type-name="{{ $type->name }}" data-need="{{ $type->files }}" data-have="{{ $mine->count() }}"
                 data-example="{{ $type->example_path ? route('stop-file-types.example', $type->id) : '' }}"
                 class="rounded-xl border border-gray-200 p-2.5 dark:border-gray-600">
                <div class="mb-2 flex flex-wrap items-center gap-2">
                    <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ $type->name }}</span>
                    <span class="rounded-full border px-2 py-0.5 text-xs font-semibold tabular-nums {{ $room <= 0 ? 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-400/40 dark:bg-emerald-400/10 dark:text-emerald-200' : 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-400/40 dark:bg-amber-400/10 dark:text-amber-200' }}">{{ __(':have of :need', ['have' => $mine->count(), 'need' => $type->files]) }}</span>
                    @if ($type->example_path)
                        <a href="{{ route('stop-file-types.example', $type->id) }}" target="_blank" rel="noopener" data-soft-nav="off"
                           class="ml-auto text-xs font-semibold text-indigo-600 hover:underline dark:text-indigo-400">{{ __('View example') }}</a>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @foreach ($mine as $document)
                        @include('trips.partials.stop-document-chip', ['document' => $document])
                    @endforeach
                    @if ($canAdd && $room > 0)
                        @include('trips.partials.stop-document-add', ['max' => $room, 'typeId' => $type->id, 'label' => $mine->isEmpty() ? __('Add file') : __('Add more')])
                    @endif
                </div>
            </div>
        @endforeach

        @if ($others->isNotEmpty())
            <div class="rounded-xl border border-dashed border-gray-300 p-2.5 dark:border-gray-600">
                <p class="mb-2 text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('Other files') }}</p>
                <div class="flex flex-wrap items-center gap-2">
                    @foreach ($others as $document)
                        @include('trips.partials.stop-document-chip', ['document' => $document])
                    @endforeach
                </div>
            </div>
        @endif
    </div>
@elseif ($documents->isNotEmpty() || $canAdd)
    <div class="flex flex-wrap items-center gap-2">
        @foreach ($documents as $document)
            @include('trips.partials.stop-document-chip', ['document' => $document])
        @endforeach

        @if ($canAdd && $documents->count() < \App\Models\StopDocument::MAX)
            @include('trips.partials.stop-document-add', ['max' => \App\Models\StopDocument::MAX - $documents->count()])
        @endif
    </div>
@endif
