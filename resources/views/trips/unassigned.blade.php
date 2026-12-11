<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Waiting stops') }}">
            <x-work.button variant="secondary" :href="route('trips.index')">{{ __('All trips') }}</x-work.button>
        </x-page-header>
    </x-slot>

    <div class="container mx-auto max-w-5xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.card>
            <p class="mb-2 text-sm text-gray-500 dark:text-gray-400">{{ __('Stores with no truck: removed from a trip, or came back as a backload. Put each on a trip from the same depot.') }}</p>

            <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse ($stops as $stop)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-gray-900 dark:text-white">{{ $stop->store_name }}</p>
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                {{ $stop->depot_name }} · {{ \Illuminate\Support\Carbon::parse($stop->delivery_date)->format('M j') }}{{ $stop->remarks ? ' · ' . $stop->remarks : '' }}
                            </p>
                        </div>

                        @if ($tripsByDepot[$stop->depot_id]->isEmpty())
                            <span class="text-sm text-gray-500 dark:text-gray-400">{{ __('No open trip at this depot') }}</span>
                        @else
                            <form method="POST" action="{{ route('stops.assign', $stop->id) }}" class="flex flex-wrap gap-2">
                                @csrf
                                <select name="trip_id" required aria-label="{{ __('Trip') }}" class="work-input !w-56 pr-10">
                                    @foreach ($tripsByDepot[$stop->depot_id] as $trip)
                                        <option value="{{ $trip->id }}">{{ $trip->plate_number }} · {{ \Illuminate\Support\Carbon::parse($trip->delivery_date)->format('M j') }}</option>
                                    @endforeach
                                </select>
                                <x-work.button variant="secondary">{{ __('Assign') }}</x-work.button>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="py-3 text-sm text-gray-500 dark:text-gray-400">{{ __('Nothing is waiting.') }}</li>
                @endforelse
            </ul>
        </x-work.card>
    </div>
</x-app-layout>
