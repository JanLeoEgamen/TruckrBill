{{-- Owed, paid and delivered, in pesos. Data: App\Support\Dashboard\Money. --}}
<div class="grid gap-5 md:grid-cols-3">
    @foreach ($tiles as $tile)
        <x-work.card class="flex flex-col">
            <h3 class="text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ $tile['label'] }}</h3>
            <p class="mt-2 break-words text-2xl font-bold tracking-tight text-gray-900 dark:text-white">₱{{ number_format($tile['amount'], 2) }}</p>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $tile['note'] }}</p>
            @if ($tile['url'])
                <a href="{{ $tile['url'] }}" class="mt-3 inline-flex min-h-9 items-center self-start rounded-full border border-gray-200 px-3 text-sm font-semibold text-gray-900 transition hover:bg-gray-100 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200 dark:border-gray-700 dark:text-white dark:hover:bg-gray-700">{{ __('See the trips') }}</a>
            @endif
        </x-work.card>
    @endforeach
</div>
