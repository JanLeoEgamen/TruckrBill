{{-- A trip on our own truck: what the driver and helpers get, and (while not billed) the form to say who they were. --}}
@php
    $canSet = $user->canAny(['manage trips', 'dispatch trips']) && ! $trip->bill_id && $trip->status !== 'cancelled';
@endphp

{{-- Without "view rates" (the depot) the amounts are left out: the form below, who drove and who helped, stays. --}}
<x-work.card :title="$showRates ? __('Driver and crew pay') : __('Driver and crew')">
    @if (! $showRates)
        {{-- nothing to show --}}
    @elseif ($pay === null)
        <p class="text-sm text-red-600 dark:text-red-400">
            {{ __('The salary matrix has no amount for these stores.') }}
            {{ $user->can('manage trips') ? __('Type both amounts below.') : __('Ask Logistics to set it.') }}
        </p>
    @else
        <dl class="space-y-1 text-sm text-gray-700 dark:text-gray-200">
            <div class="flex justify-between gap-3">
                <dt>{{ __('Driver') }}: {{ $trip->driver_name ?: __('not named') }}</dt>
                <dd class="font-semibold tabular-nums">{{ $money($pay['driver']) }}</dd>
            </div>
            @forelse ($pay['helpers'] as $helper)
                <div class="flex justify-between gap-3">
                    <dt>{{ __('Crew') }}: {{ $helper['name'] }}</dt>
                    <dd class="font-semibold tabular-nums">{{ $money($helper['amount']) }}</dd>
                </div>
            @empty
                <div class="flex justify-between gap-3 text-gray-500 dark:text-gray-400">
                    <dt>{{ __('No helper, so no crew pay') }}</dt>
                    <dd class="tabular-nums">{{ $money(0) }}</dd>
                </div>
            @endforelse
        </dl>
    @endif

    @if ($canSet)
        <form method="POST" action="{{ route('trips.pay', $trip->id) }}" class="mt-4 space-y-3 border-t border-gray-100 pt-4 dark:border-gray-700">
            @csrf
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="text-sm font-medium text-gray-700 dark:text-gray-300">
                    <span class="mb-1 block">{{ __('Driver') }}</span>
                    <select name="driver_id" class="work-input pr-10">
                        <option value="">{{ __('Choose…') }}</option>
                        @foreach ($drivers as $driverId => $name)
                            <option value="{{ $driverId }}" @selected($driverId === (int) $trip->driver_id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm font-medium text-gray-700 dark:text-gray-300">
                    <span class="mb-1 block">{{ __('Helpers (two: Ana / Ben)') }}</span>
                    <input type="text" name="helper" maxlength="150" value="{{ $trip->helper }}" class="work-input">
                </label>
                @if ($showRates && $user->can('manage trips'))
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">
                        <span class="mb-1 block">{{ __('Driver amount (₱)') }}</span>
                        <input type="number" step="0.01" min="0" name="driver_pay" value="{{ $trip->driver_pay }}" class="work-input">
                    </label>
                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">
                        <span class="mb-1 block">{{ __('Crew amount (₱)') }}</span>
                        <input type="number" step="0.01" min="0" name="crew_pay" value="{{ $trip->crew_pay }}" class="work-input">
                    </label>
                @endif
            </div>
            <x-work.button variant="secondary">{{ __('Save pay') }}</x-work.button>
        </form>
    @endif
</x-work.card>
