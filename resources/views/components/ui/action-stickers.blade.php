{{--
    The floating stickers: a corner of every signed-in page that lists what THIS person has to act on right now
    (an approval to give, a trip to confirm, an invoice to send), one sticker each with a count, a click away from
    the page that does it. Empty until the script has asked (resources/js/ui/action-stickers.js, GET
    /action-stickers, permission `view work-queue`); with nothing to do it stays hidden (the `hidden` class, not the
    attribute: `flex` would win over it).
    It lives in the shell, outside #page-root, so a soft navigation keeps it; data-soft-nav makes its links soft too.
    Everything inside is drawn by the script with textContent.
    The horn is the handle: drag it anywhere (the script keeps the place in this browser and keeps it on
    screen), click it to fold / open the list; arrow keys move it too.
--}}
<aside data-action-stickers
       data-url="{{ route('action-stickers.index') }}"
       data-more-url="{{ route('dashboard') }}"
       data-more-text="{{ __('See everything on the dashboard') }}"
       data-soft-nav
       aria-label="{{ __('Needs your action') }}"
       class="action-stickers pointer-events-none fixed bottom-4 left-4 z-[55] hidden h-14 w-14 [&:not(.hidden)]:block">
    {{-- The list hangs off the horn (absolute): the corner itself is only the horn, so it can be placed with left / top alone. --}}
    <ul data-stickers-list class="absolute bottom-full left-0 mb-3 flex w-max max-w-[calc(100vw-2rem)] flex-col items-start gap-2.5 p-0"></ul>

    {{-- A round bulb-horn sticker (it honks when there is new work) with a white die-cut edge. touch-action: none lets a finger drag it. --}}
    <button type="button" data-stickers-toggle aria-expanded="true"
            title="{{ __('Needs your action. Drag to move.') }}"
            class="action-stickers-fab pointer-events-auto relative inline-flex h-14 w-14 touch-none select-none items-center justify-center rounded-full border-[3px] border-white bg-indigo-600 text-white transition hover:bg-indigo-700 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:border-gray-100">
        <svg class="sticker-horn h-9 w-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            {{-- The rubber bulb (solid), its collar, and the flared bell (tinted, so the horn has body) --}}
            <ellipse cx="5" cy="12.5" rx="3.6" ry="3.9" fill="currentColor" />
            <rect x="8.7" y="10.8" width="1.5" height="3.4" rx="0.5" fill="currentColor" />
            <path d="M10.2 11.5H12.5C15 11.5 16 8.5 18 6.5C19.4 9.5 19.4 15.5 18 18.5C16 17 15 13.5 12.5 13.5H10.2Z" fill="currentColor" fill-opacity="0.25" />
            {{-- The sound that comes out: three lines that ripple one after the other --}}
            <g class="sticker-waves">
                <path d="M20.9 8.4l1.6-1.5" />
                <path d="M21.4 12.5h1.9" />
                <path d="M20.9 16.6l1.6 1.5" />
            </g>
        </svg>
        <span class="sr-only">{{ __('To do') }}</span>
        <span data-stickers-total class="absolute -right-1.5 -top-1.5 inline-flex h-6 min-w-6 items-center justify-center rounded-full bg-white px-1.5 text-xs font-bold tabular-nums text-gray-900 ring-2 ring-indigo-600"></span>
    </button>
</aside>
