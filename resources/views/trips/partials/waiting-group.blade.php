{{-- The stores of a trip that was backloaded whole, together under that trip. Needs $trip (the trip they came back from),
     $stops (the ones still waiting) and $choices (unassigned.blade.php). Each row is still its own stop: it can be ticked,
     assigned or sent away alone, and the header does the same for all of them. --}}
@php
    $depotId = $stops->first()->depot_id;
    $options = $choices->get($depotId);
@endphp
<section data-stop-group="{{ $trip->id }}" class="space-y-2.5 rounded-3xl border border-amber-300 bg-amber-50/40 p-2.5 dark:border-amber-400/30 dark:bg-amber-400/5">
    <header class="flex flex-wrap items-center justify-between gap-3 px-2.5 pt-1.5 sm:px-3">
        <div class="min-w-0 flex-1">
            <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <a href="{{ route('trips.show', $trip->id) }}" class="font-semibold text-gray-900 hover:underline dark:text-white">{{ $trip->plate_number }}</a>
                <span class="inline-flex items-center rounded-full border border-amber-300 bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-800 dark:border-amber-400/40 dark:bg-amber-400/10 dark:text-amber-200">{{ __('Whole trip backloaded') }} · {{ trans_choice(':count store|:count stores', $stops->count()) }}</span>
            </p>
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $trip->company_name }} · {{ $trip->depot_name }} · {{ \Illuminate\Support\Carbon::parse($trip->delivery_date)->format('M j') }}</p>
        </div>

        <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:justify-end">
            @if ($options)
                <form method="POST" action="{{ route('stops.assign-many') }}" class="flex min-w-0 flex-1 flex-wrap gap-2 sm:flex-none" data-browse-only
                      data-confirm="{{ __('Put all :count stops on this trip?', ['count' => $stops->count()]) }}" data-confirm-title="{{ __('Assign stops?') }}" data-confirm-yes="{{ __('Assign stops') }}">
                    @csrf
                    @foreach ($stops as $stop)
                        <input type="hidden" name="stops[]" value="{{ $stop->id }}">
                    @endforeach
                    <div class="min-w-0 flex-1 sm:w-56 sm:flex-none">
                        <select name="trip_id" required aria-label="{{ __('Trip for all of them') }}" class="work-input pr-10">
                            @foreach ($options as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-work.button variant="secondary">{{ __('Assign all') }}</x-work.button>
                </form>
            @endif

            <x-work.button type="button" variant="secondary" aria-haspopup="dialog" data-browse-only
                           data-send-group="{{ $stops->pluck('id')->implode(',') }}" data-depot="{{ $depotId }}"
                           data-name="{{ trans_choice(':count store|:count stores', $stops->count()) }} · {{ $trip->plate_number }}">{{ __('Send all elsewhere') }}</x-work.button>
        </div>
    </header>

    <ul data-stagger class="space-y-2.5">
        @foreach ($stops as $stop)
            @include('trips.partials.waiting-stop-row')
        @endforeach
    </ul>
</section>
