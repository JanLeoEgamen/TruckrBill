<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Add trip') }}">
            <x-work.button variant="secondary" :href="route('trips.index')">{{ __('Back to trips') }}</x-work.button>
            <x-work.button variant="secondary" :href="route('schedule.create')">{{ __('Upload schedule') }}</x-work.button>
        </x-page-header>
    </x-slot>

    <div class="container mx-auto max-w-3xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.card>
            <form method="POST" action="{{ route('trips.store') }}" class="space-y-5">
                @csrf

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-work.field :label="__('Delivery date')">
                        <input type="date" name="delivery_date" required value="{{ old('delivery_date', now()->addDay()->toDateString()) }}" class="work-input">
                    </x-work.field>
                    <x-work.field :label="__('Depot')">
                        <select name="depot_id" required class="work-input pr-10">
                            <option value="" disabled @selected(! old('depot_id'))>{{ __('Choose a depot') }}</option>
                            @foreach ($depots as $id => $name)
                                <option value="{{ $id }}" @selected((int) old('depot_id') === (int) $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </x-work.field>
                    <x-work.field :label="__('Truck')" class="sm:col-span-2"
                                  :hint="__('The trucking company and the driver come from the truck. Our own trucks need no confirmation.')">
                        <select name="truck_id" required class="work-input pr-10">
                            <option value="" disabled @selected(! old('truck_id'))>{{ __('Choose a truck') }}</option>
                            @foreach ($trucks as $truck)
                                <option value="{{ $truck->id }}" @selected((int) old('truck_id') === (int) $truck->id)>
                                    {{ $truck->plate_number }} · {{ $truck->company_name }}{{ $truck->type_name ? ' · ' . $truck->type_name : '' }}{{ $truck->fleet === 'Internal' ? ' · ' . __('Our own') : '' }}
                                </option>
                            @endforeach
                        </select>
                    </x-work.field>
                </div>

                {{-- One box per store, like the invite rows of the Users page (resources/js/pages/trip-create.js).
                     The boxes have no name: the script keeps the hidden store_codes in step, one code per line,
                     which is what the server has always read. Not a <label>: it would hold only the first box. --}}
                <div id="trip-stores" data-max="{{ \App\Http\Controllers\ScheduleController::MAX_STOPS }}"
                     data-search-url="{{ route('trips.stores') }}" data-unknown="{{ __('Not in the store list') }}" data-empty="{{ __('No store matches. Press Enter to use what you typed.') }}"
                     data-initial="{{ json_encode(preg_split('/[\s,;]+/', trim((string) old('store_codes')), -1, PREG_SPLIT_NO_EMPTY)) }}">
                    <div class="mb-1 flex items-baseline justify-between gap-2">
                        <span id="trip-stores-label" class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Stores') }}</span>
                        <span data-stores-count class="text-xs text-gray-500 dark:text-gray-400" aria-live="polite"></span>
                    </div>

                    <input type="hidden" name="store_codes" value="{{ old('store_codes') }}">

                    <div data-stores-rows class="space-y-2" role="group" aria-labelledby="trip-stores-label"></div>

                    <template data-stores-row>
                        <div class="flex items-center gap-2">
                            {{-- The suggestion list is drawn into the wrapper of the box being typed in. --}}
                            <div data-store-wrap class="relative min-w-0 flex-1">
                                <input type="text" data-field="store" maxlength="50" autocomplete="off" autocapitalize="off" spellcheck="false"
                                       role="combobox" aria-autocomplete="list" aria-expanded="false"
                                       aria-label="{{ __('Store code') }}" placeholder="{{ __('Search a store, or type its code, e.g. 10000675') }}" class="work-input font-mono">
                                {{-- The name of the store whose code is in the box (filled and placed by trip-create.js): drawn over the box at the left, and the script pushes the code to the right of it, so a row never changes height. --}}
                                <p data-store-name hidden class="pointer-events-none absolute left-3.5 top-1/2 max-w-[60%] -translate-y-1/2 truncate text-sm leading-5 text-gray-500 dark:text-gray-400"></p>
                            </div>
                            <button type="button" data-remove-row
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-gray-400 transition hover:bg-red-50 hover:text-red-600 focus:outline-none focus:ring-4 focus:ring-indigo-300 disabled:invisible dark:hover:bg-red-900/30 dark:focus:ring-indigo-400/30">
                                <span class="sr-only">{{ __('Remove this store') }}</span>
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 6L6 18M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </template>

                    <button type="button" data-stores-add
                            class="mt-3 flex w-full items-center justify-center gap-2 rounded-xl border border-dashed border-gray-300 py-2.5 text-sm font-medium text-gray-600 transition hover:bg-gray-50 focus:outline-none focus:ring-4 focus:ring-indigo-300 disabled:cursor-not-allowed disabled:opacity-50 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700 dark:focus:ring-indigo-400/30">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.25" d="M12 4v16m8-8H4" />
                        </svg>
                        {{ __('Add another store') }}
                    </button>

                    <p class="mt-1 block text-xs text-gray-500 dark:text-gray-400">{{ __('Search by code, name or city and pick a store (arrows and Enter), or type a code. Enter adds the next box. Paste a list (one per line or separated by commas) and it fills the boxes. Each is one stop; the trip takes the highest rate of them.') }}</p>
                </div>

                <details class="rounded-2xl border border-gray-200 px-4 py-3 dark:border-gray-700" @if (old('call_time') || old('trip_number') || old('total_boxes') || old('total_pcs') || old('helper')) open @endif>
                    <summary class="cursor-pointer text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('More details (optional)') }}</summary>
                    <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-work.field :label="__('Call time')">
                            <input type="text" name="call_time" maxlength="20" value="{{ old('call_time') }}" placeholder="6:00 AM" class="work-input">
                        </x-work.field>
                        <x-work.field :label="__('Trip number')" :hint="__('Leave empty: the first trip of a truck that day is 1, the next one 2, then 3.')">
                            <input type="text" name="trip_number" maxlength="20" value="{{ old('trip_number') }}" class="work-input">
                        </x-work.field>
                        <x-work.field :label="__('Total boxes')">
                            <input type="number" name="total_boxes" min="0" max="1000000" inputmode="numeric" value="{{ old('total_boxes') }}" class="work-input">
                        </x-work.field>
                        <x-work.field :label="__('Total pieces')">
                            <input type="number" name="total_pcs" min="0" max="1000000" inputmode="numeric" value="{{ old('total_pcs') }}" class="work-input">
                        </x-work.field>
                        <x-work.field :label="__('Helper')" class="sm:col-span-2" :hint="__('Our own trucks only pay a crew when there is a helper.')">
                            <input type="text" name="helper" maxlength="150" value="{{ old('helper') }}" class="work-input">
                        </x-work.field>
                    </div>
                </details>

                <div class="flex flex-wrap justify-end gap-2">
                    <x-work.button variant="secondary" :href="route('trips.index')">{{ __('Cancel') }}</x-work.button>
                    <x-work.button>{{ __('Add trip') }}</x-work.button>
                </div>
            </form>
        </x-work.card>
    </div>

    @push('scripts')
        <x-page-module name="trip-create" />
    @endpush
</x-app-layout>
