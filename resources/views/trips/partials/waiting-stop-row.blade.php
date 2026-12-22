{{-- One waiting stop: its store, the trip picker and Assign, Send elsewhere. Needs $stop and $choices (unassigned.blade.php). --}}
        <li data-stop="{{ $stop->id }}" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-white px-4 py-3.5 shadow-card has-[[data-pick]:checked]:ring-2 has-[[data-pick]:checked]:ring-indigo-500 sm:px-5 dark:bg-gray-800">
            <div class="flex min-w-0 flex-1 items-center gap-3">
                @if ($choices->has($stop->depot_id))
                    {{-- The row has a form of its own: `form` ties the box to the bar. --}}
                    <label data-pick-only class="-m-3 flex hidden shrink-0 cursor-pointer p-3">
                        <input type="checkbox" name="stops[]" value="{{ $stop->id }}" form="bulk-assign" data-pick
                               data-depot="{{ $stop->depot_id }}" data-depot-name="{{ $stop->depot_name }}"
                               aria-label="{{ __('Choose :store', ['store' => $stop->store_name]) }}"
                               class="h-5 w-5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-700">
                    </label>
                @endif
                <div class="min-w-0">
                    <p class="font-medium text-gray-900 dark:text-white">{{ $stop->store_name }}</p>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ $stop->store_code }} · {{ $stop->depot_name }} · {{ \Illuminate\Support\Carbon::parse($stop->delivery_date)->format('M j') }}{{ $stop->remarks ? ' · ' . $stop->remarks : '' }}
                    </p>
                </div>
            </div>

            <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:justify-end">
            @if (! $choices->has($stop->depot_id))
                <span class="text-sm text-gray-500 dark:text-gray-400">{{ __('No open trip at this depot') }}</span>
            @else
                <form method="POST" action="{{ route('stops.assign', $stop->id) }}" class="flex min-w-0 flex-1 flex-wrap gap-2 sm:flex-none" data-browse-only>
                    @csrf
                    <div class="min-w-0 flex-1 sm:w-56 sm:flex-none">
                        <select name="trip_id" required aria-label="{{ __('Trip') }}" class="work-input pr-10">
                            @foreach ($choices[$stop->depot_id] as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-work.button variant="secondary">{{ __('Assign') }}</x-work.button>
                </form>
            @endif

            <x-work.button type="button" variant="secondary" aria-haspopup="dialog" data-browse-only
                           data-send-stop="{{ $stop->id }}" data-depot="{{ $stop->depot_id }}" data-name="{{ $stop->store_name }}">{{ __('Send elsewhere') }}</x-work.button>
            </div>
        </li>
