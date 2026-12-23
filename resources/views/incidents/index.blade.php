<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Incidents') }}">
            @canany(['view trips', 'confirm trips'])
                <x-work.button variant="secondary" :href="route('trips.index')">{{ __('Trips') }}</x-work.button>
            @endcanany
        </x-page-header>
    </x-slot>

    <x-approvals-empty flow="Incident reports" />

    @php
        $types = \App\Models\Incident::TYPES;
        // A status chip keeps the search and the filters; a pill takes one filter off.
        $kept = array_filter(\Illuminate\Support\Arr::except($filters, 'status'));
        $query = array_filter($filters);
        $short = fn (string $date) => \Illuminate\Support\Carbon::parse($date)->format('M j');
        $words = array_filter([
            'from' => $filters['from'] ? __('From :date', ['date' => $short($filters['from'])]) : null,
            'to' => $filters['to'] ? __('Until :date', ['date' => $short($filters['to'])]) : null,
            'type' => $filters['type'] ? __($types[$filters['type']]) : null,
            'trucker' => $filters['trucker'] ? ($truckers[$filters['trucker']] ?? __('Trucker')) : null,
        ]);
        $applied = [];

        foreach ($words as $key => $text) {
            $applied[] = [$text, route('incidents.index', \Illuminate\Support\Arr::except($query, $key))];
        }
    @endphp

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.filters :action="route('incidents.index')" :placeholder="__('Search plate number or trucker…')" :search="$filters['search']"
                        :keep="['status' => $filters['status']]" :applied="$applied"
                        :clear="route('incidents.index', array_filter(['status' => $filters['status']]))">
            <x-slot:tabs>
                <nav data-chip-row aria-label="{{ __('Incident status') }}" class="flex gap-1 overflow-x-auto lg:flex-wrap">
                    <x-work.chip :href="route('incidents.index', $kept)" :active="! $filters['status']" :count="(int) array_sum($counts)">{{ __('All') }}</x-work.chip>
                    @foreach (\App\Models\Incident::STATUSES as $value => $label)
                        <x-work.chip :href="route('incidents.index', $kept + ['status' => $value])" :active="$filters['status'] === $value" :count="(int) ($counts[$value] ?? 0)">{{ __($label) }}</x-work.chip>
                    @endforeach
                </nav>
            </x-slot:tabs>
            <x-work.field :label="__('Happened from')">
                <input type="date" name="from" value="{{ $filters['from'] }}" class="work-input">
            </x-work.field>
            <x-work.field :label="__('Happened until')">
                <input type="date" name="to" value="{{ $filters['to'] }}" class="work-input">
            </x-work.field>
            <x-work.field :label="__('Type')">
                <select name="type" class="work-input pr-10">
                    <option value="">{{ __('All types') }}</option>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}" @selected($filters['type'] === $value)>{{ __($label) }}</option>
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
        </x-work.filters>

        @if ($incidents->isEmpty())
            @if ($query)
                <x-work.empty icon="incidents" :message="__('No incidents match.')">
                    <x-work.button variant="secondary" :href="route('incidents.index')">{{ __('Show all incidents') }}</x-work.button>
                </x-work.empty>
            @else
                <x-work.empty icon="incidents" :message="auth()->user()->can('report incidents') ? __('No incidents. To report one, open the trip it happened on.') : __('No incidents.')" />
            @endif
        @else
            <ul data-stagger class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($incidents as $incident)
                    {{-- The whole card opens the incident: the type's link is stretched over it. --}}
                    <li class="lift group relative flex flex-col rounded-2xl bg-white p-4 shadow-card hover:shadow-card-lift dark:bg-gray-800">
                        <div class="flex items-center justify-between gap-3">
                            <a href="{{ route('incidents.show', $incident->id) }}" class="text-lg font-semibold text-gray-900 after:absolute after:inset-0 after:rounded-2xl focus:outline-none focus-visible:after:ring-4 focus-visible:after:ring-indigo-300 dark:text-white">{{ __($types[$incident->type]) }}</a>
                            <x-work.status :status="$incident->status" :label="\App\Models\Incident::STATUSES[$incident->status]" />
                        </div>
                        <p class="mt-1 truncate text-sm text-gray-700 dark:text-gray-300">{{ $incident->plate_number }} · {{ $incident->company_name }}</p>
                        <p class="truncate text-sm text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Carbon::parse($incident->happened_at)->format('M j, g:i A') }}{{ $incident->store_name ? ' · ' . $incident->store_name : '' }}</p>
                        <p class="mt-2 line-clamp-2 break-words text-sm text-gray-600 dark:text-gray-300">{{ $incident->description }}</p>
                    </li>
                @endforeach
            </ul>

            {{ $incidents->links('pagination.numbered') }}
        @endif
    </div>
</x-app-layout>
