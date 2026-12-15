@props([
    'url',   // a route that checks who is asking
    'path',  // the stored path: its extension says what kind of file it is
    'name',  // what the file was called
])

{{-- One uploaded file. A picture opens large over the page (ui/image-viewer.js), anything else in a new tab.
     The picture is only fetched when pressed, so a long list costs nothing. The slot is its remove button. --}}
@php
    $kind = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $picture = in_array($kind, ['jpg', 'jpeg', 'png', 'webp'], true);
@endphp

<span data-file-chip="{{ $url }}" class="inline-flex max-w-full items-center gap-1 rounded-xl border border-gray-200 bg-gray-50 text-sm dark:border-gray-600 dark:bg-gray-700">
    <a href="{{ $url }}" @if ($picture) data-zoom data-zoom-caption="{{ $name }}" @else target="_blank" rel="noopener" @endif data-soft-nav="off"
       title="{{ $name }}" class="flex min-h-10 min-w-0 items-center gap-2 rounded-xl px-3 font-medium text-gray-700 hover:underline dark:text-gray-200">
        <span aria-hidden="true" class="text-xs font-bold uppercase text-gray-400">{{ $kind }}</span>
        <span class="max-w-[12rem] truncate">{{ $name }}</span>
    </a>
    {{ $slot }}
</span>
