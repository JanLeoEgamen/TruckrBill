{{-- Trips, bills and incidents this person has to act on. Data: App\Support\Dashboard\WorkQueue. --}}
<x-work.card class="h-full">
    <h3 class="mb-3 text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Waiting for you') }}</h3>
    <ul data-stagger class="grid gap-2 p-0.5 min-[360px]:grid-cols-2 lg:max-h-72 lg:grid-cols-1 lg:overflow-y-auto">
        @foreach ($lines as $line)
            <li>
                <a href="{{ $line['url'] }}" class="flex h-full items-center gap-2 rounded-xl border border-gray-200 px-2.5 py-2.5 lg:gap-3 lg:px-3 transition hover:border-gray-300 hover:bg-gray-50 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:border-gray-700 dark:hover:bg-gray-700">
                    <span class="min-w-7 text-center lg:min-w-9 text-2xl font-bold leading-none tabular-nums text-gray-900 dark:text-white">{{ $line['count'] }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold text-gray-900 dark:text-white">{{ __($line['label']) }}</span>
                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __($line['group']) }}</span>
                    </span>
                    <svg class="hidden h-4 w-4 shrink-0 text-gray-400 lg:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6" /></svg>
                </a>
            </li>
        @endforeach
    </ul>
</x-work.card>
