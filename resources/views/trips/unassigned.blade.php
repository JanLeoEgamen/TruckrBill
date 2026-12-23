<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Waiting stops') }}">
            <x-work.button variant="secondary" :href="route('trips.index')">{{ __('Back to trips') }}</x-work.button>
        </x-page-header>
    </x-slot>

    @php
        // Each row of chips keeps the search and the other row's choice, and counts within it.
        $kept = array_filter(['search' => $search, 'kind' => $kind]);
        $keptKind = array_filter(['search' => $search, 'depot' => $depot]);
        $chosen = $depot ? $depots->where('id', $depot) : $depots;
        $ofKind = fn ($rows, ?string $one) => (int) match ($one) {
            'backload' => $rows->sum('backload'),
            'unassigned' => $rows->sum('total') - $rows->sum('backload'),
            default => $rows->sum('total'),
        };
        // Stops that can be ticked: those of a depot with an open trip. A trip takes its own depot's
        // stores only, so the bar has one list of trips per depot.
        $selectable = $stops->filter(fn ($stop) => $tripsByDepot[$stop->depot_id]->isNotEmpty());
        $choices = $tripsByDepot->filter->isNotEmpty()->map(fn ($trips) => $trips->mapWithKeys(fn ($trip) => [
            $trip->id => $trip->plate_number . ' · ' . \Illuminate\Support\Carbon::parse($trip->delivery_date)->format('M j'),
        ]));
        $onlyDepot = $choices->count() === 1;
    @endphp

    <div class="container mx-auto max-w-7xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        <x-work.hint :title="__('How this works.')">
            {{ __('Stores with no truck: removed from a trip, or came back as a backload. Three ways to clear one: put it on a trip of the same depot (pick the trip, press Assign), move it to Transpotify, or return it to the farm (Send elsewhere). To do several at once, press Select and tick them.') }}
        </x-work.hint>

        <nav data-chip-row aria-label="{{ __('Waiting or sent away') }}" class="flex gap-1 overflow-x-auto lg:flex-wrap">
            <x-work.chip :href="route('trips.unassigned')" :active="! $handled" :count="$depots->sum('total')">{{ __('Waiting') }}</x-work.chip>
            <x-work.chip :href="route('trips.unassigned', ['view' => 'sent'])" :active="$handled" :count="$sentCount">{{ __('Sent away') }}</x-work.chip>
        </nav>

        @if ($depots->isNotEmpty() && ! $handled)
            <x-work.filters :action="route('trips.unassigned')" :placeholder="__('Search store name or code…')" :search="$search"
                            :keep="['depot' => $depot, 'kind' => $kind]" :clear="route('trips.unassigned', array_filter(['depot' => $depot, 'kind' => $kind]))">
                <x-slot:tabs>
                    <nav data-chip-row aria-label="{{ __('Depot') }}" class="flex gap-1 overflow-x-auto lg:flex-wrap">
                        <x-work.chip :href="route('trips.unassigned', $kept)" :active="! $depot" :count="$ofKind($depots, $kind)">{{ __('All depots') }}</x-work.chip>
                        @foreach ($depots as $one)
                            <x-work.chip :href="route('trips.unassigned', $kept + ['depot' => $one->id])" :active="$depot === (int) $one->id" :count="$ofKind(collect([$one]), $kind)">{{ $one->name }}</x-work.chip>
                        @endforeach
                    </nav>
                    <nav data-chip-row aria-label="{{ __('Why it is waiting') }}" class="mt-1 flex gap-1 overflow-x-auto border-t border-gray-100 pt-1 lg:flex-wrap dark:border-gray-700">
                        <x-work.chip :href="route('trips.unassigned', $keptKind)" :active="! $kind" :count="$ofKind($chosen, null)">{{ __('All stops') }}</x-work.chip>
                        @foreach (\App\Models\Trip::WAITING as $value => $label)
                            <x-work.chip :href="route('trips.unassigned', $keptKind + ['kind' => $value])" :active="$kind === $value" :count="$ofKind($chosen, $value)">{{ __($label) }}</x-work.chip>
                        @endforeach
                    </nav>
                </x-slot:tabs>
                <x-slot:actions>
                    @if ($selectable->isNotEmpty())
                        <x-work.select-toggle />
                    @endif
                </x-slot:actions>
            </x-work.filters>
        @endif

        @if ($stops->isEmpty())
            @if ($handled)
                <x-work.empty :message="__('Nothing has been sent away.')" />
            @elseif ($search || $depot || $kind)
                <x-work.empty :message="__('No waiting stop matches.')">
                    <x-work.button variant="secondary" :href="route('trips.unassigned')">{{ __('Show all') }}</x-work.button>
                </x-work.empty>
            @else
                <x-work.empty :message="__('Nothing is waiting.')" />
            @endif
        @elseif ($handled)
            {{-- Sent away: kept on record. A mistake is one press: Put back. --}}
            <ul data-stagger class="space-y-2.5">
                @foreach ($stops as $stop)
                    <li data-stop="{{ $stop->id }}" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-white px-4 py-3.5 shadow-card sm:px-5 dark:bg-gray-800">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-gray-900 dark:text-white">{{ $stop->store_name }}</p>
                            <p class="text-sm text-gray-500 dark:text-gray-400">
                                {{ $stop->store_code }} · {{ $stop->depot_name }} · {{ \Illuminate\Support\Carbon::parse($stop->delivery_date)->format('M j') }}
                            </p>
                            <p class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-gray-500 dark:text-gray-400">
                                <span @class([
                                    'inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold',
                                    'border-indigo-300 bg-indigo-50 text-indigo-800 dark:border-indigo-400/40 dark:bg-indigo-400/10 dark:text-indigo-200' => $stop->disposition === 'transpotify',
                                    'border-gray-300 bg-gray-50 text-gray-700 dark:border-gray-500/40 dark:bg-gray-400/10 dark:text-gray-200' => $stop->disposition === \App\Models\Trip::REMOVED,
                                    'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-400/40 dark:bg-amber-400/10 dark:text-amber-200' => ! in_array($stop->disposition, ['transpotify', \App\Models\Trip::REMOVED], true),
                                ])>{{ __(\App\Models\Trip::DISPOSITION_LABELS[$stop->disposition] ?? $stop->disposition) }}{{ $stop->disposition === 'returned' && $stop->disposition_depot_name ? ' → ' . $stop->disposition_depot_name : '' }}</span>
                                <span>{{ $stop->disposed_by_name }}{{ $stop->disposed_at ? ' · ' . \Illuminate\Support\Carbon::parse($stop->disposed_at)->format('M j, g:i A') : '' }}</span>
                            </p>
                            @if ($stop->disposition_note)
                                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">“{{ $stop->disposition_note }}”</p>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('stops.undispose') }}" data-confirm="{{ __('Put this stop back in the waiting list?') }}" data-confirm-title="{{ __('Put it back?') }}" data-confirm-yes="{{ __('Put back') }}">
                            @csrf
                            <input type="hidden" name="stops[]" value="{{ $stop->id }}">
                            <x-work.button variant="secondary">{{ __('Put back') }}</x-work.button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @else
            <div class="space-y-2.5">
                @foreach ($blocks as $block)
                    @if ($block->trip)
                        @include('trips.partials.waiting-group', ['trip' => $block->trip, 'stops' => $block->stops])
                    @else
                        <ul data-stagger class="space-y-2.5">
                            @include('trips.partials.waiting-stop-row', ['stop' => $block->stops->first()])
                        </ul>
                    @endif
                @endforeach
            </div>

            @if ($selectable->isNotEmpty())
                {{-- Shown while selecting (pages/waiting-stops.js). The same bar as on the Trips list. --}}
                <form id="bulk-assign" method="POST" action="{{ route('stops.assign-many') }}" data-unsaved="off"
                      data-confirm="{{ __('Put the chosen stops on this trip?') }}" data-confirm-title="{{ __('Assign stops?') }}" data-confirm-yes="{{ __('Assign stops') }}" data-pick-only
                      class="nav-lift sticky bottom-[calc(6.25rem+env(safe-area-inset-bottom))] z-30 flex hidden flex-wrap items-center justify-end gap-2 rounded-2xl border border-gray-200 bg-white/95 px-4 py-3 shadow-card-lift backdrop-blur sm:gap-3 lg:bottom-4 dark:border-gray-700 dark:bg-gray-800/95">
                    @csrf
                    <label class="mr-auto flex min-h-11 cursor-pointer items-center gap-3 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" data-pick-all class="h-5 w-5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 disabled:opacity-40 dark:border-gray-600 dark:bg-gray-700">
                        <span>
                            {{ __('Select all') }} <span data-pick-all-count>{{ $onlyDepot ? '(' . $selectable->count() . ')' : '' }}</span>
                            <span data-pick-depot data-empty="{{ __('Tick a store first') }}" class="block text-xs text-gray-500 dark:text-gray-400"></span>
                        </span>
                    </label>
                    @foreach ($choices as $depotId => $trips)
                        <div data-assign-trips="{{ $depotId }}" class="order-first hidden w-full sm:order-none sm:w-56">
                            <select name="trip_id" required disabled data-menu-placement="top" aria-label="{{ __('Trip for the chosen stops') }}" class="work-input pr-10">
                                @foreach ($trips as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <x-work.button type="button" variant="secondary" class="shrink-0 !px-3 sm:!px-5" aria-haspopup="dialog" data-send-picked disabled>{{ __('Send elsewhere') }}</x-work.button>
                    <x-work.button type="button" variant="secondary" class="shrink-0 !px-3 sm:!px-5" data-pick-cancel>{{ __('Cancel') }}</x-work.button>
                    <x-work.button class="shrink-0 !px-4 sm:!px-5" data-pick-send disabled><span>{{ __('Assign') }}<span class="hidden sm:inline"> {{ __('selected') }}</span> (<span data-pick-count>0</span>)</span></x-work.button>
                </form>
            @endif
        @endif
    </div>

    @if (! $handled && $stops->isNotEmpty())
        {{-- ONE dialog for every row and for the ticked stops: the page script puts their ids in [data-send-stops]. --}}
        <x-work.dialog part="modal" name="send-elsewhere" :title="__('Send elsewhere')" :submit="__('Send')" :action="route('stops.dispose')"
                       :intro="__('It leaves the waiting list and stays under Sent away, where you can put it back. Nothing is sent to Transpotify from here: this only records where the stop went.')">
            <div data-send-stops>
                @foreach ((array) old('stops', []) as $oldStop)
                    <input type="hidden" name="stops[]" value="{{ (int) $oldStop }}">
                @endforeach
            </div>
            <p class="rounded-xl bg-gray-50 px-3 py-2 text-sm text-gray-600 dark:bg-gray-900/40 dark:text-gray-300">
                {{ __('Sending:') }} <span data-send-summary class="font-semibold text-gray-900 dark:text-white"></span>
            </p>
            <fieldset class="space-y-2.5">
                <legend class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('Where does it go?') }}</legend>
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-3.5 transition has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-50 dark:border-gray-600 dark:has-[:checked]:border-indigo-400 dark:has-[:checked]:bg-indigo-400/10">
                    <input type="radio" name="how" value="transpotify" data-send-how class="mt-1" @checked(old('how', 'transpotify') === 'transpotify')>
                    <span class="min-w-0 flex-1 text-sm text-gray-900 dark:text-white">
                        <span class="block font-semibold">{{ __('Move to Transpotify') }}</span>
                        <span class="block text-gray-500 dark:text-gray-400">{{ __('Another logistics app delivers this stop.') }}</span>
                    </span>
                </label>
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-3.5 transition has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-50 dark:border-gray-600 dark:has-[:checked]:border-indigo-400 dark:has-[:checked]:bg-indigo-400/10">
                    <input type="radio" name="how" value="returned" data-send-how class="mt-1" @checked(old('how') === 'returned')>
                    <span class="min-w-0 flex-1 text-sm text-gray-900 dark:text-white">
                        <span class="block font-semibold">{{ __('Return to farm') }}</span>
                        <span class="block text-gray-500 dark:text-gray-400">{{ __('The goods go back to a depot you choose.') }}</span>
                        <span data-send-depot class="hidden"><span class="mt-2.5 block">
                            <span class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Return to which depot?') }}</span>
                            <select name="depot_id" aria-label="{{ __('Return to which depot?') }}" class="work-input pr-10">
                                @foreach ($allDepots as $depotId => $depotName)
                                    <option value="{{ $depotId }}" @selected((int) old('depot_id') === (int) $depotId)>{{ $depotName }}</option>
                                @endforeach
                            </select>
                            </span>
                        </span>
                    </span>
                </label>
            </fieldset>
            <x-work.field :label="__('Note (optional)')">
                <textarea name="note" maxlength="500" rows="2" class="work-input">{{ old('note') }}</textarea>
            </x-work.field>
        </x-work.dialog>
    @endif

    @push('scripts')
        <x-page-module name="waiting-stops" />
    @endpush
</x-app-layout>
