<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Waiting stops') }}">
            <x-work.button variant="secondary" :href="route('trips.index')">{{ __('All trips') }}</x-work.button>
        </x-page-header>
    </x-slot>

    @php($kept = array_filter(['search' => $search]))

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.hint :title="__('How this works.')">
            {{ __('Stores with no truck: removed from a trip, or came back as a backload. Pick a trip from the same depot, then press Assign.') }}
        </x-work.hint>

        @if ($depots->isNotEmpty())
            <x-work.filters :action="route('trips.unassigned')" :placeholder="__('Store name or code')" :search="$search"
                            :keep="['depot' => $depot]" :clear="route('trips.unassigned', array_filter(['depot' => $depot]))">
                <x-slot:tabs>
                    <nav data-chip-row aria-label="{{ __('Depot') }}" class="flex gap-1 overflow-x-auto lg:flex-wrap">
                        <x-work.chip :href="route('trips.unassigned', $kept)" :active="! $depot" :count="(int) $depots->sum('total')">{{ __('All depots') }}</x-work.chip>
                        @foreach ($depots as $one)
                            <x-work.chip :href="route('trips.unassigned', $kept + ['depot' => $one->id])" :active="$depot === (int) $one->id" :count="(int) $one->total">{{ $one->name }}</x-work.chip>
                        @endforeach
                    </nav>
                </x-slot:tabs>
            </x-work.filters>
        @endif

        @if ($stops->isEmpty())
            @if ($search || $depot)
                <x-work.empty :message="__('No waiting stop matches.')">
                    <x-work.button variant="secondary" :href="route('trips.unassigned')">{{ __('Show all') }}</x-work.button>
                </x-work.empty>
            @else
                <x-work.empty :message="__('Nothing is waiting.')" />
            @endif
        @else
            <ul data-stagger class="space-y-2.5">
                @foreach ($stops as $stop)
                    <li class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-white px-4 py-3.5 shadow-card sm:px-5 dark:bg-gray-800">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-gray-900 dark:text-white">{{ $stop->store_name }}</p>
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                {{ $stop->store_code }} · {{ $stop->depot_name }} · {{ \Illuminate\Support\Carbon::parse($stop->delivery_date)->format('M j') }}{{ $stop->remarks ? ' · ' . $stop->remarks : '' }}
                            </p>
                        </div>

                        @if ($tripsByDepot[$stop->depot_id]->isEmpty())
                            <span class="text-sm text-gray-500 dark:text-gray-400">{{ __('No open trip at this depot') }}</span>
                        @else
                            <form method="POST" action="{{ route('stops.assign', $stop->id) }}" class="flex w-full flex-wrap gap-2 sm:w-auto">
                                @csrf
                                <div class="min-w-0 flex-1 sm:w-56 sm:flex-none">
                                    <select name="trip_id" required aria-label="{{ __('Trip') }}" class="work-input pr-10">
                                        @foreach ($tripsByDepot[$stop->depot_id] as $trip)
                                            <option value="{{ $trip->id }}">{{ $trip->plate_number }} · {{ \Illuminate\Support\Carbon::parse($trip->delivery_date)->format('M j') }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <x-work.button variant="secondary">{{ __('Assign') }}</x-work.button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-app-layout>
