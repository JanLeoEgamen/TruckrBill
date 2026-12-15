@props([
    'name',          // unique on the page
    'url',           // where the file is served from (a route that checks who is asking)
    'pdf' => false,  // else a picture
    'title',
    'height' => 'h-72',  // of the thumbnail
    'fit' => 'object-contain', // of a picture in it
])

{{-- A preview of an uploaded file, as wide as its place; pressing it shows the file large, in a modal.
     A PDF is drawn by the browser's own viewer. Most phones have none (and some would download the file
     just for the thumbnail), so there it stays a "PDF" tile and is opened in a new tab. --}}
<button type="button" aria-haspopup="dialog" aria-label="{{ __('View :title', ['title' => $title]) }}"
        x-data x-on:click="$dispatch('open-modal', '{{ $name }}')"
        {{ $attributes->class([$height . ' group relative block w-full cursor-zoom-in overflow-hidden rounded-xl border border-gray-200 bg-gray-50 transition hover:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-200 dark:border-gray-600 dark:bg-gray-700']) }}>
    @if ($pdf)
        <span class="flex h-full w-full items-center justify-center text-sm font-bold text-gray-500 dark:text-gray-300">PDF</span>
        <template x-if="navigator.pdfViewerEnabled">
            {{-- Bigger than the tile, so the viewer's dark edge and scrollbar fall outside it. --}}
            <iframe src="{{ $url }}#toolbar=0&navpanes=0&scrollbar=0&view=FitH" tabindex="-1" aria-hidden="true"
                    class="pointer-events-none absolute -left-3 -top-1 h-[calc(100%+3rem)] w-[calc(100%+2rem)] max-w-none border-0 bg-white"></iframe>
        </template>
    @else
        <img src="{{ $url }}" alt="" loading="lazy" decoding="async" class="h-full w-full {{ $fit }} transition group-hover:scale-105">
    @endif
</button>

<x-ui.modal :name="$name" size="2xl">
    <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-6 py-4 dark:border-gray-700">
        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ $title }}</h3>
        <button type="button" x-on:click="show = false"
                class="rounded-full border border-gray-200 p-2.5 text-gray-500 transition hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white">
            <span class="sr-only">{{ __('Close') }}</span>
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6L6 18M6 6l12 12" /></svg>
        </button>
    </div>

    <div class="p-4">
        @if ($pdf)
            <template x-if="show && navigator.pdfViewerEnabled">
                <iframe src="{{ $url }}#navpanes=0&view=FitH" title="{{ $title }}" class="h-[65vh] w-full rounded-xl border-0 bg-white"></iframe>
            </template>
            <template x-if="! navigator.pdfViewerEnabled">
                <p class="py-6 text-center text-sm text-gray-600 dark:text-gray-300">{{ __('This device cannot show a PDF here. Press the button below to open it.') }}</p>
            </template>
        @else
            <img src="{{ $url }}" alt="{{ $title }}" loading="lazy" decoding="async" class="mx-auto max-h-[65vh] w-auto max-w-full rounded-xl">
        @endif
    </div>

    <div class="flex flex-wrap justify-end gap-3 border-t border-gray-100 px-6 py-4 dark:border-gray-700">
        <x-work.button variant="secondary" :href="$url" target="_blank" rel="noopener" data-soft-nav="off">{{ __('Open in new tab') }}</x-work.button>
        <x-work.button type="button" x-on:click="show = false">{{ __('Close') }}</x-work.button>
    </div>
</x-ui.modal>
