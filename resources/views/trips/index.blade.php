<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Trips') }}">
            @can('manage trips')
                <x-work.button variant="secondary" :href="route('trips.unassigned')">{{ __('Waiting stops') }}@if ($waitingStops > 0)<span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-bold tabular-nums text-gray-700 dark:bg-gray-600 dark:text-gray-100">{{ $waitingStops }}</span>@endif</x-work.button>
            @endcan
            @can('upload trips')
                {{-- From sm up the two actions sit in the header; on a phone they fold into the round plus below. --}}
                <x-work.button variant="secondary" class="max-sm:hidden" :href="route('trips.create')">{{ __('Add trip') }}</x-work.button>
                <x-work.button class="max-sm:hidden" :href="route('schedule.create')">{{ __('Upload schedule') }}</x-work.button>

                {{-- The page's floating round plus (data-fab: app.css lifts it above the menu bar and leaves room under the
                     list). The wrapper is the fixed element so the two choices open right above the button. --}}
                <div data-fab x-data="{ open: false }" x-on:keydown.escape.window="open = false" x-on:click.outside="open = false"
                     class="fixed bottom-[calc(1.25rem+env(safe-area-inset-bottom))] right-5 z-40 sm:hidden">
                    <div id="trip-add-menu" x-show="open" x-cloak
                         x-transition:enter="transition duration-150 ease-out" x-transition:enter-start="translate-y-2 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
                         x-transition:leave="transition duration-100 ease-in" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                         class="absolute bottom-full right-0 mb-3 flex flex-col items-end gap-2 whitespace-nowrap">
                        <x-work.button variant="secondary" class="shadow-card-lift" :href="route('trips.create')">{{ __('Add trip') }}</x-work.button>
                        <x-work.button class="shadow-card-lift" :href="route('schedule.create')">{{ __('Upload schedule') }}</x-work.button>
                    </div>
                    <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-controls="trip-add-menu"
                            aria-label="{{ __('Add trip or upload schedule') }}" title="{{ __('Add trip or upload schedule') }}"
                            class="inline-flex h-14 w-14 animate-pop items-center justify-center rounded-full border border-accent bg-accent text-accent-on shadow-card-lift transition duration-200 hover:bg-accent-hover focus:outline-none focus:ring-4 focus:ring-gray-300 dark:focus:ring-gray-600">
                        <svg class="h-6 w-6 transition-transform duration-200" x-bind:class="open && 'rotate-45'" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.25" d="M12 4v16m8-8H4" />
                        </svg>
                    </button>
                </div>
            @endcan
        </x-page-header>
    </x-slot>

    @php
        // The depot does not see what a trip pays ("view rates"): no rate on a card and no rate filter. The controller
        // has already emptied the amounts for them; this keeps "No rate" from showing in their place.
        $showRates = auth()->user()->can('view rates');
        // A status chip keeps the search and the filters; a pill takes one filter off.
        // The dates are always sent, empty when off: a Trips link with no query string opens on this week (TripController::index).
        $dates = ['from' => (string) $filters['from'], 'to' => (string) $filters['to']];
        $kept = array_filter(\Illuminate\Support\Arr::except($filters, ['status', 'from', 'to'])) + $dates;
        // The Archived chip is a view of its own: the status chips of it stay inside it, "All" goes back to the live list.
        $viewing = $filters['archived'] ? ['archived' => 1] : [];
        $query = array_filter($filters);
        $short = fn (string $date) => \Illuminate\Support\Carbon::parse($date)->format('M j');
        $words = array_filter([
            'from' => $filters['from'] ? __('From :date', ['date' => $short($filters['from'])]) : null,
            'to' => $filters['to'] ? __('Until :date', ['date' => $short($filters['to'])]) : null,
            'depot' => $filters['depot'] ? ($depots[$filters['depot']] ?? __('Depot')) : null,
            'trucker' => $filters['trucker'] ? ($truckers[$filters['trucker']] ?? __('Trucker')) : null,
            'rate' => $filters['rate'] ? ($filters['rate'] === 'asked' ? __('Rate requested') : __('Without a rate')) : null,
        ]);
        $applied = [];
        // Trips that can be ticked and confirmed together: those on this page, plus the other pages'.
        $selectable = $canPick ? $trips->getCollection()->where('status', 'pending')->where('stops_count', '>', 0)->count() + $elsewhere->count() : 0;

        foreach ($words as $key => $text) {
            // Taking a filter off keeps the other filters and both dates (a date taken off is sent empty).
            $applied[] = [$text, route('trips.index', array_filter(\Illuminate\Support\Arr::except($filters, [$key, 'from', 'to'])) + array_merge($dates, in_array($key, ['from', 'to'], true) ? [$key => ''] : []))];
        }
    @endphp

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.filters :action="route('trips.index')" :placeholder="__('Search plate number or trucker…')" :search="$filters['search']"
                        :keep="['status' => $filters['status'], 'archived' => $filters['archived'] ? 1 : null]" :applied="$applied"
                        :clear="route('trips.index', array_filter(['status' => $filters['status']] + $viewing) + ['from' => '', 'to' => ''])">
            <x-slot:tabs>
                <nav data-chip-row aria-label="{{ __('Trip status') }}" class="-m-1 flex gap-1 overflow-x-auto p-1 lg:flex-wrap">
                    <x-work.chip :href="route('trips.index', \Illuminate\Support\Arr::except($kept, 'archived'))" :active="! $filters['status'] && ! $filters['archived']" :count="$filters['archived'] ? null : (int) array_sum($counts)">{{ __('All') }}</x-work.chip>
                    @foreach (\App\Models\Trip::STATUSES as $value => $label)
                        <x-work.chip hide-empty :href="route('trips.index', $kept + ['status' => $value])" :active="$filters['status'] === $value" :count="(int) ($counts[$value] ?? 0)">{{ __($label) }}</x-work.chip>
                    @endforeach
                    {{-- Finished trips that were archived (Trip::archivable): out of the list above, never out of reach. --}}
                    <x-work.chip hide-empty :href="route('trips.index', \Illuminate\Support\Arr::except($kept, 'status') + ['archived' => 1])" :active="$filters['archived'] && ! $filters['status']" :count="$archivedCount">{{ __('Archived') }}</x-work.chip>
                </nav>
            </x-slot:tabs>
            <x-slot:actions>
                @if ($selectable)
                    <x-work.select-toggle />
                @endif
            </x-slot:actions>
            <x-work.field :label="__('Delivered from')">
                <input type="date" name="from" value="{{ $filters['from'] }}" class="work-input">
            </x-work.field>
            <x-work.field :label="__('Delivered until')">
                <input type="date" name="to" value="{{ $filters['to'] }}" class="work-input">
            </x-work.field>
            <x-work.field :label="__('Depot')">
                <select name="depot" class="work-input pr-10">
                    <option value="">{{ __('All depots') }}</option>
                    @foreach ($depots as $id => $name)
                        <option value="{{ $id }}" @selected($filters['depot'] === (int) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </x-work.field>
            @if ($truckers)
                <x-work.field :label="__('Trucker')">
                    <select name="trucker" class="work-input pr-10">
                        <option value="">{{ __('All truckers') }}</option>
                        @foreach ($truckers as $id => $name)
                            <option value="{{ $id }}" @selected($filters['trucker'] === (int) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </x-work.field>
            @endif
            @if ($showRates)
                <x-work.field :label="__('Rate')">
                    <select name="rate" class="work-input pr-10">
                        <option value="">{{ __('Any') }}</option>
                        <option value="none" @selected($filters['rate'] === 'none')>{{ __('Without a rate') }}</option>
                        <option value="asked" @selected($filters['rate'] === 'asked')>{{ __('Rate requested') }}</option>
                    </select>
                </x-work.field>
            @endif
        </x-work.filters>

        @if ($trips->isEmpty())
            @if (array_filter(\Illuminate\Support\Arr::except($filters, ['from', 'to'])) || (! $weekDefault && $query))
                <x-work.empty :message="__('No trips match.')">
                    <x-work.button variant="secondary" :href="route('trips.index', ['from' => '', 'to' => ''])">{{ __('Show all trips') }}</x-work.button>
                </x-work.empty>
            @elseif (! auth()->user()->can('view trips') && ! auth()->user()->trucker_id)
                <x-work.empty :message="__('Your account is not linked to a trucking company yet, so there is nothing to show. Ask your administrator to link it.')" />
            @elseif ($weekDefault)
                {{-- Only the week we filled in is on: there may be trips on other days. --}}
                <x-work.empty :message="__('No trips this week.')">
                    <x-work.button variant="secondary" :href="route('trips.index', ['from' => '', 'to' => ''])">{{ __('Show all trips') }}</x-work.button>
                    @can('upload trips')
                        <x-work.button :href="route('schedule.create')">{{ __('Upload schedule') }}</x-work.button>
                    @endcan
                </x-work.empty>
            @else
                <x-work.empty :message="auth()->user()->can('upload trips') ? __('No trips yet. They appear here after you upload a schedule.') : __('No trips yet.')">
                    @can('upload trips')
                        <x-work.button :href="route('schedule.create')">{{ __('Upload schedule') }}</x-work.button>
                        <x-work.button variant="secondary" :href="route('trips.create')">{{ __('Add trip') }}</x-work.button>
                    @endcan
                </x-work.empty>
            @endif
        @else
            @foreach ($trips->getCollection()->groupBy(fn ($trip) => substr($trip->delivery_date, 0, 10)) as $date => $day)
                @php($when = \Illuminate\Support\Carbon::parse($date))
                <section class="space-y-3 pt-4">
                    <h3 class="flex items-center gap-2 text-base font-bold text-gray-900 dark:text-white">
                        {{ $when->translatedFormat('l, M j') }}
                        @if ($when->isToday() || $when->isTomorrow())
                            <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-800 dark:bg-indigo-400/20 dark:text-indigo-200">{{ $when->isToday() ? __('Today') : __('Tomorrow') }}</span>
                        @endif
                        <span class="h-px flex-1 bg-gray-200 dark:bg-gray-700" aria-hidden="true"></span>
                    </h3>

                    <ul data-stagger class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                        @foreach ($day as $trip)
                            {{-- The whole card opens the trip: the plate's link is stretched over it. --}}
                            <li class="lift group relative flex flex-col rounded-2xl bg-white p-4 shadow-card hover:shadow-card-lift has-[[data-pick]:checked]:ring-2 has-[[data-pick]:checked]:ring-indigo-500 dark:bg-gray-800" @if (! ($canPick && $trip->status === 'pending' && $trip->stops_count > 0)) data-unpickable @endif>
                                <div class="flex items-center gap-3">
                                    @if ($canPick && $trip->status === 'pending' && $trip->stops_count > 0)
                                        {{-- Outside the bulk form (a card has a form of its own): `form` ties the box to it. --}}
                                        <label data-pick-only class="relative z-10 -m-3 flex hidden shrink-0 cursor-pointer p-3">
                                            <input type="checkbox" name="trips[]" value="{{ $trip->id }}" form="bulk-confirm" data-pick data-rate="{{ $trip->rate }}"
                                                   aria-label="{{ __('Choose :plate on :date', ['plate' => $trip->plate_number, 'date' => $when->format('M j')]) }}"
                                                   class="h-5 w-5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-700">
                                        </label>
                                    @endif
                                    <a href="{{ route('trips.show', $trip->id) }}" class="text-lg font-semibold text-gray-900 after:absolute after:inset-0 after:rounded-2xl focus:outline-none focus-visible:after:ring-4 focus-visible:after:ring-indigo-300 dark:text-white">{{ $trip->plate_number }}</a>
                                    <span class="ml-auto flex items-center gap-1.5">
                                        @if ($trip->archived_at ?? null)
                                            <span class="rounded-full border border-gray-300 px-2 py-0.5 text-[11px] font-medium text-gray-600 dark:border-gray-600 dark:text-gray-300">{{ __('Archived') }}</span>
                                        @endif
                                        <x-work.status :status="$trip->status" :label="\App\Models\Trip::STATUSES[$trip->status]" />
                                    </span>
                                </div>
                                <p class="mt-1 truncate text-sm text-gray-700 dark:text-gray-300">{{ $trip->company_name }}</p>
                                @if (\App\Models\Trip::awaitsConfirmation($trip))
                                    <p class="mt-1"><x-work.unconfirmed-tag /></p>
                                @endif
                                <p class="truncate text-sm text-gray-500 dark:text-gray-400">
                                    {{ $trip->call_time ? $trip->call_time . ' · ' : '' }}{{ $trip->depot_name }} · {{ trans_choice(':count stop|:count stops', $trip->stops_count) }}
                                </p>

                                <div class="mt-3 flex min-h-11 flex-1 items-end justify-between gap-3">
                                    <div class="min-w-0 self-center">
                                        @if ($showRates)
                                            <span class="block text-base font-semibold tabular-nums {{ $trip->rate === null ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white' }}">
                                                {{ $trip->rate === null ? __('No rate') : '₱' . number_format((float) $trip->rate, 2) }}
                                            </span>
                                            {{-- Where the rate came from: the price list's place, the salary matrix, or the person who set it. --}}
                                            @if ($trip->rate !== null && $trip->rate_basis)
                                                <span class="block truncate text-xs text-gray-500 dark:text-gray-400" title="{{ __('Basis of the rate') }}: {{ $trip->rate_basis }}">{{ $trip->rate_basis }}</span>
                                            @endif
                                        @endif
                                    </div>
                                    @if ($trip->status === 'pending' && auth()->user()->can('confirm trips'))
                                        <form method="POST" action="{{ route('trips.confirm', $trip->id) }}" class="relative z-10" data-browse-only
                                              data-confirm="{{ __(':plate on :date, :rate.', ['plate' => $trip->plate_number, 'date' => $when->format('M j'), 'rate' => $trip->rate === null ? __('no rate yet') : '₱' . number_format((float) $trip->rate, 2)]) }}"
                                              data-confirm-title="{{ __('Confirm this trip?') }}" data-confirm-yes="{{ __('Confirm trip') }}">
                                            @csrf
                                            {{-- A trip with no stores cannot be confirmed (the server refuses it too). --}}
                                            <x-work.button :disabled="$trip->stops_count < 1" :title="$trip->stops_count < 1 ? __('This trip has no stores yet.') : null">{{ __('Confirm') }}</x-work.button>
                                        </form>
                                    @else
                                        <svg data-browse-only class="h-5 w-5 self-center text-gray-400 transition duration-200 group-hover:translate-x-1 group-hover:text-indigo-600 dark:group-hover:text-indigo-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6" /></svg>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach

            @if ($selectable)
                {{-- Shown while selecting (pages/trips.js). Sits and looks like the save bar of System Configuration. --}}
                <form id="bulk-confirm" method="POST" action="{{ route('trips.confirm-many') }}" data-unsaved="off"
                      data-confirm="{{ __('Confirm the chosen trips?') }}" data-confirm-title="{{ __('Confirm trips?') }}" data-confirm-yes="{{ __('Confirm trips') }}" data-pick-only
                      class="nav-lift sticky bottom-[calc(6.25rem+env(safe-area-inset-bottom))] z-30 flex hidden items-center justify-end gap-2 rounded-2xl border border-gray-200 bg-white/95 px-4 py-3 shadow-card-lift backdrop-blur sm:gap-3 lg:bottom-4 dark:border-gray-700 dark:bg-gray-800/95">
                    @csrf
                    {{-- The other pages' trips: off (not sent) until "Select all". --}}
                    @foreach ($elsewhere as $other)
                        <input type="hidden" name="trips[]" value="{{ $other->id }}" data-pick-other data-rate="{{ $other->rate }}" disabled>
                    @endforeach
                    <label class="mr-auto flex min-h-11 cursor-pointer items-center gap-3 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" data-pick-all class="h-5 w-5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-700">
                        <span>
                            {{ __('Select all (:count)', ['count' => $selectable]) }}
                            @if ($elsewhere->isNotEmpty())
                                <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __(':count on other pages', ['count' => $elsewhere->count()]) }}</span>
                            @endif
                        </span>
                    </label>
                    <x-work.button type="button" variant="secondary" class="shrink-0 !px-3 sm:!px-5" data-pick-cancel>{{ __('Cancel') }}</x-work.button>
                    <x-work.button class="shrink-0 !px-4 sm:!px-5" data-pick-send disabled><span>{{ __('Confirm') }}<span class="hidden sm:inline"> {{ __('selected') }}</span> (<span data-pick-count>0</span>)</span></x-work.button>
                </form>
            @endif

            {{ $trips->links('pagination.numbered') }}
        @endif
    </div>

    @push('scripts')
        <x-page-module name="trips" />
    @endpush
</x-app-layout>
