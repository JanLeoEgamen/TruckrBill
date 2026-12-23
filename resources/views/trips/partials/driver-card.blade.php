{{-- Who drives this trip (an outside trucker's). It starts as the truck's usual driver; the trucker or Logistics can pick
     another driver of the company for this trip only. That driver then sees the trip on their phone. The card shows the
     driver; the choice is made in a modal. --}}
@php $currentDriver = $trip->driver_id ? ($driverChoices[(int) $trip->driver_id] ?? $driverChoices[$trip->driver_id] ?? null) : null; @endphp
<x-work.card :title="__('Driver for this trip')">
    <p class="mb-3 text-sm {{ $currentDriver ? 'font-medium text-gray-900 dark:text-white' : 'text-gray-500 dark:text-gray-400' }}">
        {{ $currentDriver ?? __('No driver named') }}
    </p>

    @if ($driverChoices->isEmpty())
        <p class="text-xs text-gray-500 dark:text-gray-400">
            {{ __('There is no driver yet.') }}
            @if ($user->can('manage drivers') && \App\Support\CompanyScope::owns($user, (int) $trip->trucker_id))
                <a href="{{ route('my-drivers.index') }}" class="font-semibold text-indigo-700 underline dark:text-indigo-300">{{ __('Add one in My Drivers') }}</a>
            @endif
        </p>
    @else
        <x-work.dialog name="trip-driver" :title="__('Driver for this trip')" :trigger="__('Change driver')" :submit="__('Save driver')"
                       :action="route('trips.driver', $trip->id)"
                       :intro="__('A trip starts with its truck\'s usual driver. Pick someone else if another driver takes this trip: they see it on their phone.')">
            <x-work.field :label="__('Driver')">
                <select id="trip-driver" name="driver_id" class="work-input pr-10">
                    <option value="">{{ __('No driver named') }}</option>
                    @foreach ($driverChoices as $driverId => $name)
                        <option value="{{ $driverId }}" @selected((int) $driverId === (int) $trip->driver_id)>{{ $name }}</option>
                    @endforeach
                </select>
            </x-work.field>
        </x-work.dialog>
    @endif
</x-work.card>
