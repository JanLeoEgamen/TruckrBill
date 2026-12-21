{{-- Who drives this trip (an outside trucker's). It starts as the truck's usual driver; the trucker or Logistics can pick
     another driver of the company for this trip only. That driver then sees the trip on their phone. --}}
<x-work.card :title="__('Driver for this trip')">
    <form method="POST" action="{{ route('trips.driver', $trip->id) }}" class="space-y-2">
        @csrf
        <label for="trip-driver" class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Driver') }}</label>
        <div class="flex flex-wrap gap-2">
            <div class="min-w-[8rem] flex-1">
                <select id="trip-driver" name="driver_id" class="work-input pr-10">
                    <option value="">{{ __('No driver named') }}</option>
                    @foreach ($driverChoices as $driverId => $name)
                        <option value="{{ $driverId }}" @selected((int) $driverId === (int) $trip->driver_id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <x-work.button variant="secondary">{{ __('Save driver') }}</x-work.button>
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400">
            {{ __('A trip starts with its truck\'s usual driver. Pick someone else if another driver takes this trip: they see it on their phone.') }}
            @if ($driverChoices->isEmpty())
                {{ __('There is no driver yet.') }}
                @if ($user->can('manage drivers') && (int) $user->trucker_id === (int) $trip->trucker_id)
                    <a href="{{ route('my-drivers.index') }}" class="font-semibold text-indigo-700 underline dark:text-indigo-300">{{ __('Add one in My Drivers') }}</a>
                @endif
            @endif
        </p>
    </form>
</x-work.card>
