{{-- Things that will be a problem later. Data: App\Support\Dashboard\Reminders. --}}
<x-work.card>
    <h3 class="mb-1 text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Worth a look') }}</h3>
    <ul class="divide-y divide-gray-100 dark:divide-gray-700">
        @foreach ($lines as $line)
            <li class="flex items-center gap-3 py-3 text-sm">
                <span class="h-2 w-2 shrink-0 rounded-full bg-amber-500" aria-hidden="true"></span>
                <span class="min-w-0 flex-1 text-gray-700 dark:text-gray-200">{{ $line['text'] }}</span>
                <a href="{{ $line['url'] }}" class="inline-flex min-h-9 shrink-0 items-center rounded-full px-3 font-semibold text-gray-900 transition hover:bg-gray-100 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:text-white dark:hover:bg-gray-700">{{ __('Open') }}</a>
            </li>
        @endforeach
    </ul>
</x-work.card>
