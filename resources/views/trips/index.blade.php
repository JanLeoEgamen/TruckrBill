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

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <form method="GET" action="{{ route('trips.index') }}" class="flex flex-wrap items-end gap-3">
            <label class="min-w-[10rem] flex-1 sm:flex-none">
                <span class="sr-only">{{ __('Search plate or trucker') }}</span>
                <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="{{ __('Plate or trucker') }}" class="work-input">
            </label>
            <label>
                <span class="sr-only">{{ __('Delivery date') }}</span>
                <input type="date" name="date" value="{{ $filters['date'] }}" class="work-input">
            </label>
            <label>
                <span class="sr-only">{{ __('Status') }}</span>
                <select name="status" class="work-input pr-10">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach (\App\Models\Trip::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ __($label) }}</option>
                    @endforeach
                </select>
            </label>
            <x-work.button variant="secondary">{{ __('Show') }}</x-work.button>
        </form>

        @if ($trips->isEmpty())
            <x-work.card class="text-center text-sm text-gray-500 dark:text-gray-400">{{ __('No trips here.') }}</x-work.card>
        @else
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($trips as $trip)
                    <x-work.card class="flex flex-col gap-3">
                        <a href="{{ route('trips.show', $trip->id) }}" class="block rounded-xl focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-200">
                            <span class="flex items-center justify-between gap-3">
                                <span class="text-lg font-semibold text-gray-900 dark:text-white">{{ $trip->plate_number }}</span>
                                <x-work.status :status="$trip->status" :label="\App\Models\Trip::STATUSES[$trip->status]" />
                            </span>
                            <span class="mt-1 block text-sm text-gray-500 dark:text-gray-400">
                                {{ \Illuminate\Support\Carbon::parse($trip->delivery_date)->format('D, M j') }}{{ $trip->call_time ? ' · ' . $trip->call_time : '' }}
                                · {{ $trip->depot_name }} · {{ trans_choice(':count stop|:count stops', $trip->stops_count) }}
                            </span>
                            <span class="mt-0.5 block truncate text-sm text-gray-500 dark:text-gray-400">{{ $trip->company_name }}</span>
                            <span class="mt-2 block text-base font-semibold tabular-nums {{ $trip->rate === null ? 'text-red-600 dark:text-red-400' : 'text-gray-900 dark:text-white' }}">
                                {{ $trip->rate === null ? __('No rate') : '₱' . number_format((float) $trip->rate, 2) }}
                            </span>
                        </a>

                        <div class="mt-auto flex gap-2">
                            @if ($trip->status === 'pending' && auth()->user()->can('confirm trips'))
                                <form method="POST" action="{{ route('trips.confirm', $trip->id) }}" class="flex-1">
                                    @csrf
                                    <x-work.button class="w-full">{{ __('Confirm') }}</x-work.button>
                                </form>
                            @endif
                            <x-work.button variant="secondary" :href="route('trips.show', $trip->id)" class="flex-1">{{ __('Open') }}</x-work.button>
                        </div>
                    </x-work.card>
                @endforeach
            </div>

            {{ $trips->links() }}
        @endif
    </div>
</x-app-layout>
