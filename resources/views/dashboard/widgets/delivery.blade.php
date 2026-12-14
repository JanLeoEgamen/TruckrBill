{{-- Stores served against stores that came back. Data: App\Support\Dashboard\DeliverySuccess. Both
     counts are written out, so nothing depends on telling the two colours apart. --}}
<x-work.card>
    <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Delivery success') }}</h3>
    <p class="mt-2 text-2xl font-bold tracking-tight text-gray-900 dark:text-white">
        {{ $percent }}% <span class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ __('of stops served, last 8 weeks') }}</span>
    </p>
    <div class="mt-3 flex h-3 gap-0.5 overflow-hidden rounded" aria-hidden="true">
        @if ($served)
            <span class="bg-indigo-500" style="flex-grow: {{ $served }}"></span>
        @endif
        @if ($backload)
            <span class="bg-amber-500" style="flex-grow: {{ $backload }}"></span>
        @endif
    </div>
    <p class="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-sm text-gray-700 dark:text-gray-200">
        <span class="inline-flex items-center gap-2"><span class="h-2 w-2 rounded-full bg-indigo-500" aria-hidden="true"></span>{{ __(':count served', ['count' => $served]) }}</span>
        <span class="inline-flex items-center gap-2"><span class="h-2 w-2 rounded-full bg-amber-500" aria-hidden="true"></span>{{ __(':count backload', ['count' => $backload]) }}</span>
    </p>
</x-work.card>
