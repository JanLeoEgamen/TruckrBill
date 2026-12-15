<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Trips') }}">
            @can('manage trips')
                <x-work.button variant="secondary" :href="route('trips.unassigned')">{{ __('Waiting stops') }}</x-work.button>
            @endcan
            @can('upload trips')
                <x-work.button :href="route('schedule.create')">{{ __('Upload schedule') }}</x-work.button>
            @endcan
        </x-page-header>
    </x-slot>

    @php
        // A status chip keeps the search and the filters; a pill takes one filter off.
        $kept = array_filter(\Illuminate\Support\Arr::except($filters, 'status'));
        $query = array_filter($filters);
        $short = fn (string $date) => \Illuminate\Support\Carbon::parse($date)->format('M j');
        $words = array_filter([
            'from' => $filters['from'] ? __('From :date', ['date' => $short($filters['from'])]) : null,
            'to' => $filters['to'] ? __('Until :date', ['date' => $short($filters['to'])]) : null,
            'depot' => $filters['depot'] ? ($depots[$filters['depot']] ?? __('Depot')) : null,
            'trucker' => $filters['trucker'] ? ($truckers[$filters['trucker']] ?? __('Trucker')) : null,
            'rate' => $filters['rate'] ? __('Without a rate') : null,
        ]);
        $applied = [];

        foreach ($words as $key => $text) {
            $applied[] = [$text, route('trips.index', \Illuminate\Support\Arr::except($query, $key))];
        }
    @endphp

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.filters :action="route('trips.index')" :placeholder="__('Plate or trucker')" :search="$filters['search']"
                        :keep="['status' => $filters['status']]" :applied="$applied"
                        :clear="route('trips.index', array_filter(['status' => $filters['status']]))">
            <x-slot:tabs>
                <nav data-chip-row aria-label="{{ __('Trip status') }}" class="-m-1 flex gap-1 overflow-x-auto p-1 lg:flex-wrap">
                    <x-work.chip :href="route('trips.index', $kept)" :active="! $filters['status']" :count="(int) array_sum($counts)">{{ __('All') }}</x-work.chip>
                    @foreach (\App\Models\Trip::STATUSES as $value => $label)
                        <x-work.chip hide-empty :href="route('trips.index', $kept + ['status' => $value])" :active="$filters['status'] === $value" :count="(int) ($counts[$value] ?? 0)">{{ __($label) }}</x-work.chip>
                    @endforeach
                </nav>
            </x-slot:tabs>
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
            <x-work.field :label="__('Rate')">
                <select name="rate" class="work-input pr-10">
                    <option value="">{{ __('Any') }}</option>
                    <option value="none" @selected($filters['rate'] === 'none')>{{ __('Without a rate') }}</option>
                </select>
            </x-work.field>
        </x-work.filters>

        @if ($trips->isEmpty())
            @if ($query)
                <x-work.empty :message="__('No trips match.')">
                    <x-work.button variant="secondary" :href="route('trips.index')">{{ __('Show all trips') }}</x-work.button>
                </x-work.empty>
            @elseif (! auth()->user()->can('view trips') && ! auth()->user()->trucker_id)
                <x-work.empty :message="__('Your account is not linked to a trucking company yet, so there is nothing to show. Ask your administrator to link it.')" />
            @else
                <x-work.empty :message="auth()->user()->can('upload trips') ? __('No trips yet. They appear here after you upload a schedule.') : __('No trips yet.')">
                    @can('upload trips')
                        <x-work.button :href="route('schedule.create')">{{ __('Upload schedule') }}</x-work.button>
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
                            <li class="lift group relative flex flex-col rounded-2xl bg-white p-4 shadow-card hover:shadow-card-lift dark:bg-gray-800">
                                <div class="flex items-center justify-between gap-3">
                                    <a href="{{ route('trips.show', $trip->id) }}" class="text-lg font-semibold text-gray-900 after:absolute after:inset-0 after:rounded-2xl focus:outline-none focus-visible:after:ring-4 focus-visible:after:ring-indigo-300 dark:text-white">{{ $trip->plate_number }}</a>
                                    <x-work.status :status="$trip->status" :label="\App\Models\Trip::STATUSES[$trip->status]" />
                                </div>
                                <p class="mt-1 truncate text-sm text-gray-700 dark:text-gray-300">{{ $trip->company_name }}</p>
                                <p class="truncate text-sm text-gray-500 dark:text-gray-400">
                                    {{ $trip->call_time ? $trip->call_time . ' · ' : '' }}{{ $trip->depot_name }} · {{ trans_choice(':count stop|:count stops', $trip->stops_count) }}
                                </p>

                                <div class="mt-3 flex min-h-11 flex-1 items-end justify-between gap-3">
                                    <span class="self-center text-base font-semibold tabular-nums {{ $trip->rate === null ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white' }}">
                                        {{ $trip->rate === null ? __('No rate') : '₱' . number_format((float) $trip->rate, 2) }}
                                    </span>
                                    @if ($trip->status === 'pending' && auth()->user()->can('confirm trips'))
                                        <form method="POST" action="{{ route('trips.confirm', $trip->id) }}" class="relative z-10"
                                              data-confirm="{{ __(':plate on :date, :rate.', ['plate' => $trip->plate_number, 'date' => $when->format('M j'), 'rate' => $trip->rate === null ? __('no rate yet') : '₱' . number_format((float) $trip->rate, 2)]) }}"
                                              data-confirm-title="{{ __('Confirm this trip?') }}" data-confirm-yes="{{ __('Confirm trip') }}">
                                            @csrf
                                            <x-work.button>{{ __('Confirm') }}</x-work.button>
                                        </form>
                                    @else
                                        <svg class="h-5 w-5 self-center text-gray-400 transition duration-200 group-hover:translate-x-1 group-hover:text-indigo-600 dark:group-hover:text-indigo-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6" /></svg>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach

            {{ $trips->links('pagination.numbered') }}
        @endif
    </div>
</x-app-layout>
