<x-work.card :title="__('Waiting for you')">
    <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        @foreach ($lines as $line)
            <li>
                <a href="{{ $line['url'] }}" class="flex items-center gap-4 rounded-xl border border-gray-200 px-4 py-3 transition hover:border-indigo-400 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:border-gray-700">
                    <span class="text-2xl font-bold tabular-nums text-gray-900 dark:text-white">{{ $line['count'] }}</span>
                    <span class="text-sm text-gray-600 dark:text-gray-300">{{ $line['label'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</x-work.card>
