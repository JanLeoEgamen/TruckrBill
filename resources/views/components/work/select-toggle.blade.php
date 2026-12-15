{{-- Starts and stops picking rows of a list for one bulk action (pages/trips.js, waiting-stops.js). --}}
<x-work.button type="button" variant="secondary" class="shrink-0 !px-3 sm:!px-5 aria-pressed:!border-indigo-500 aria-pressed:!bg-indigo-50 aria-pressed:!text-indigo-800 lg:!min-h-9 lg:!px-4 dark:aria-pressed:!bg-indigo-400/10 dark:aria-pressed:!text-indigo-200" data-pick-toggle aria-pressed="false">
    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 11l3 3 8-8M20 12v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h9" /></svg>
    <span class="sr-only sm:not-sr-only">{{ __('Select') }}</span>
</x-work.button>
