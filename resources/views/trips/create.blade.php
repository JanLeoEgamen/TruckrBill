<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Add trip') }}">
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

                <x-work.field :label="__('Stores')" :hint="__('Store codes, one per line or separated by commas. Each is one stop; the trip takes the highest rate of them.')">
                    <textarea name="store_codes" required rows="5" maxlength="5000" placeholder="10000675&#10;10000712" class="work-input font-mono">{{ old('store_codes') }}</textarea>
                </x-work.field>

                <details class="rounded-2xl border border-gray-200 px-4 py-3 dark:border-gray-700" @if (old('call_time') || old('group_number') || old('total_boxes') || old('total_pcs') || old('helper')) open @endif>
                    <summary class="cursor-pointer text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('More details (optional)') }}</summary>
                    <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-work.field :label="__('Call time')">
                            <input type="text" name="call_time" maxlength="20" value="{{ old('call_time') }}" placeholder="6:00 AM" class="work-input">
                        </x-work.field>
                        <x-work.field :label="__('Group number')" :hint="__('Needed only for a second trip of the same truck that day.')">
                            <input type="text" name="group_number" maxlength="20" value="{{ old('group_number') }}" class="work-input">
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
</x-app-layout>
