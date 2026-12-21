@props(['title'])

{{--
    The answer a person owes on a work page (confirm a trip, answer a rate request, the next step of a bill),
    floating at the bottom like the Save bar of System Configuration. Put it LAST inside the page's container: a
    bottom-sticky bar hangs at the bottom while the page scrolls and settles into place at the end.

    The title is a string or a named slot (<x-slot:title>, for text a script rewrites). The slot is the buttons. Their layout is the `class` given to the component (default: equal buttons that wrap).
    Never put a modal inside the slot: a sticky element is a stacking context, so the modal would sit under the top
    bar. Draw the buttons here (<x-work.dialog part="trigger">) and the modals after the bar (part="modal").

    Every bar is full width on a phone. On a large screen it shrinks to what it holds (at most 48rem) and centres in the
    page instead of stretching across it.

    It slides up once and its outline pulses a few times (transform / opacity, app.css "Action bar"); the
    reduced-motion rule stops both.
--}}
<div data-action-bar class="action-bar nav-lift sticky bottom-[calc(6.25rem+env(safe-area-inset-bottom))] z-30 lg:bottom-4 lg:mx-auto lg:w-fit lg:max-w-[min(100%,48rem)]">
    <div class="action-bar__panel space-y-3 rounded-2xl border-2 border-indigo-500 bg-white/95 px-5 py-3.5 shadow-card-lift backdrop-blur dark:bg-gray-800/95 sm:flex sm:items-center sm:justify-between sm:gap-6 sm:space-y-0">
        {{-- A dot that pulses a few times (then stands still) and the title, on one line: the same on every bar, so a
             person learns to look for it. The title is not squeezed into a narrow column by the buttons beside it. --}}
        <div class="flex min-w-0 items-start gap-3 sm:max-w-sm sm:shrink-0">
            <span class="relative mt-1.5 flex h-3 w-3 shrink-0" aria-hidden="true">
                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-indigo-400 opacity-75 [animation-iteration-count:5]"></span>
                <span class="relative inline-flex h-3 w-3 rounded-full bg-indigo-600"></span>
            </span>
            <div class="min-w-0 text-base font-bold leading-snug text-gray-900 dark:text-white">{{ $title }}</div>
        </div>
        <div class="{{ $attributes->get('class') ?: 'flex flex-wrap gap-2 sm:w-full sm:max-w-xl [&>*]:min-w-[9rem] [&>*]:flex-1' }}">
            {{ $slot }}
        </div>
    </div>
</div>
