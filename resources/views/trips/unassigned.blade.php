<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Waiting stops') }}">
            <x-work.button variant="secondary" :href="route('trips.index')">{{ __('All trips') }}</x-work.button>
        </x-page-header>
    </x-slot>

    @php
        // Each row of chips keeps the search and the other row's choice, and counts within it.
        $kept = array_filter(['search' => $search, 'kind' => $kind]);
        $keptKind = array_filter(['search' => $search, 'depot' => $depot]);
        $chosen = $depot ? $depots->where('id', $depot) : $depots;
        $ofKind = fn ($rows, ?string $one) => (int) match ($one) {
            'backload' => $rows->sum('backload'),
            'unassigned' => $rows->sum('total') - $rows->sum('backload'),
            default => $rows->sum('total'),
        };
        // Stops that can be ticked: those of a depot with an open trip. A trip takes its own depot's
        // stores only, so the bar has one list of trips per depot.
        $selectable = $stops->filter(fn ($stop) => $tripsByDepot[$stop->depot_id]->isNotEmpty());
        $choices = $tripsByDepot->filter->isNotEmpty()->map(fn ($trips) => $trips->mapWithKeys(fn ($trip) => [
            $trip->id => $trip->plate_number . ' · ' . \Illuminate\Support\Carbon::parse($trip->delivery_date)->format('M j'),
        ]));
        $onlyDepot = $choices->count() === 1;
    @endphp

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.hint :title="__('How this works.')">
            {{ __('Stores with no truck: removed from a trip, or came back as a backload. Pick a trip from the same depot, then press Assign. To move several at once, press Select and tick them.') }}
        </x-work.hint>

        @if ($depots->isNotEmpty())
            <x-work.filters :action="route('trips.unassigned')" :placeholder="__('Search store name or code…')" :search="$search"
                            :keep="['depot' => $depot, 'kind' => $kind]" :clear="route('trips.unassigned', array_filter(['depot' => $depot, 'kind' => $kind]))">
                <x-slot:tabs>
                    <nav data-chip-row aria-label="{{ __('Depot') }}" class="flex gap-1 overflow-x-auto lg:flex-wrap">
                        <x-work.chip :href="route('trips.unassigned', $kept)" :active="! $depot" :count="$ofKind($depots, $kind)">{{ __('All depots') }}</x-work.chip>
                        @foreach ($depots as $one)
                            <x-work.chip :href="route('trips.unassigned', $kept + ['depot' => $one->id])" :active="$depot === (int) $one->id" :count="$ofKind(collect([$one]), $kind)">{{ $one->name }}</x-work.chip>
                        @endforeach
                    </nav>
                    <nav data-chip-row aria-label="{{ __('Why it is waiting') }}" class="mt-1 flex gap-1 overflow-x-auto border-t border-gray-100 pt-1 lg:flex-wrap dark:border-gray-700">
                        <x-work.chip :href="route('trips.unassigned', $keptKind)" :active="! $kind" :count="$ofKind($chosen, null)">{{ __('All stops') }}</x-work.chip>
                        @foreach (\App\Models\Trip::WAITING as $value => $label)
                            <x-work.chip :href="route('trips.unassigned', $keptKind + ['kind' => $value])" :active="$kind === $value" :count="$ofKind($chosen, $value)">{{ __($label) }}</x-work.chip>
                        @endforeach
                    </nav>
                </x-slot:tabs>
                <x-slot:actions>
                    @if ($selectable->isNotEmpty())
                        <x-work.select-toggle />
                    @endif
                </x-slot:actions>
            </x-work.filters>
        @endif

        @if ($stops->isEmpty())
            @if ($search || $depot || $kind)
                <x-work.empty :message="__('No waiting stop matches.')">
                    <x-work.button variant="secondary" :href="route('trips.unassigned')">{{ __('Show all') }}</x-work.button>
                </x-work.empty>
            @else
                <x-work.empty :message="__('Nothing is waiting.')" />
            @endif
        @else
            @if ($mapPins)
                <x-waiting-map :pins="$mapPins" :maps="$maps" />
            @endif

            <ul data-stagger class="space-y-2.5">
                @foreach ($stops as $stop)
                    <li data-stop="{{ $stop->id }}" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-white px-4 py-3.5 shadow-card has-[[data-pick]:checked]:ring-2 has-[[data-pick]:checked]:ring-indigo-500 sm:px-5 dark:bg-gray-800">
                        <div class="flex min-w-0 flex-1 items-center gap-3">
                            @if ($choices->has($stop->depot_id))
                                {{-- The row has a form of its own: `form` ties the box to the bar. --}}
                                <label data-pick-only class="-m-3 flex hidden shrink-0 cursor-pointer p-3">
                                    <input type="checkbox" name="stops[]" value="{{ $stop->id }}" form="bulk-assign" data-pick
                                           data-depot="{{ $stop->depot_id }}" data-depot-name="{{ $stop->depot_name }}"
                                           aria-label="{{ __('Choose :store', ['store' => $stop->store_name]) }}"
                                           class="h-5 w-5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-700">
                                </label>
                            @endif
                            <div class="min-w-0">
                                <p class="font-medium text-gray-900 dark:text-white">{{ $stop->store_name }}</p>
                                <p class="text-sm text-gray-500 dark:text-gray-400">
                                    {{ $stop->store_code }} · {{ $stop->depot_name }} · {{ \Illuminate\Support\Carbon::parse($stop->delivery_date)->format('M j') }}{{ $stop->remarks ? ' · ' . $stop->remarks : '' }}
                                </p>
                            </div>
                        </div>

                        @if (! $choices->has($stop->depot_id))
                            <span class="text-sm text-gray-500 dark:text-gray-400">{{ __('No open trip at this depot') }}</span>
                        @else
                            <form method="POST" action="{{ route('stops.assign', $stop->id) }}" class="flex w-full flex-wrap gap-2 sm:w-auto" data-browse-only>
                                @csrf
                                <div class="min-w-0 flex-1 sm:w-56 sm:flex-none">
                                    <select name="trip_id" required aria-label="{{ __('Trip') }}" class="work-input pr-10">
                                        @foreach ($choices[$stop->depot_id] as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <x-work.button variant="secondary">{{ __('Assign') }}</x-work.button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($selectable->isNotEmpty())
                {{-- Shown while selecting (pages/waiting-stops.js). The same bar as on the Trips list. --}}
                <form id="bulk-assign" method="POST" action="{{ route('stops.assign-many') }}" data-unsaved="off"
                      data-confirm="{{ __('Put the chosen stops on this trip?') }}" data-confirm-title="{{ __('Assign stops?') }}" data-confirm-yes="{{ __('Assign stops') }}" data-pick-only
                      class="nav-lift sticky bottom-[calc(6.25rem+env(safe-area-inset-bottom))] z-30 flex hidden flex-wrap items-center justify-end gap-2 rounded-2xl border border-gray-200 bg-white/95 px-4 py-3 shadow-card-lift backdrop-blur sm:gap-3 lg:bottom-4 dark:border-gray-700 dark:bg-gray-800/95">
                    @csrf
                    <label class="mr-auto flex min-h-11 cursor-pointer items-center gap-3 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" data-pick-all class="h-5 w-5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 disabled:opacity-40 dark:border-gray-600 dark:bg-gray-700">
                        <span>
                            {{ __('Select all') }} <span data-pick-all-count>{{ $onlyDepot ? '(' . $selectable->count() . ')' : '' }}</span>
                            <span data-pick-depot data-empty="{{ __('Tick a store first') }}" class="block text-xs text-gray-500 dark:text-gray-400"></span>
                        </span>
                    </label>
                    @foreach ($choices as $depotId => $trips)
                        <div data-assign-trips="{{ $depotId }}" class="order-first hidden w-full sm:order-none sm:w-56">
                            <select name="trip_id" required disabled data-menu-placement="top" aria-label="{{ __('Trip for the chosen stops') }}" class="work-input pr-10">
                                @foreach ($trips as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <x-work.button type="button" variant="secondary" class="shrink-0 !px-3 sm:!px-5" data-pick-cancel>{{ __('Cancel') }}</x-work.button>
                    <x-work.button class="shrink-0 !px-4 sm:!px-5" data-pick-send disabled><span>{{ __('Assign') }}<span class="hidden sm:inline"> {{ __('selected') }}</span> (<span data-pick-count>0</span>)</span></x-work.button>
                </form>
            @endif
        @endif
    </div>

    @push('scripts')
        <x-page-module name="waiting-stops" />
        @if ($mapPins && count($mapPins['stores']) > 0)
            <x-page-module name="waiting-map" />
        @endif
    @endpush
</x-app-layout>
