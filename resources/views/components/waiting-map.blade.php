@props(['pins', 'maps'])

{{--
    The map of the waiting stops (resources/js/pages/waiting-map.js draws it). `pins` is App\Support\MapPins::forWaiting():
    a name, a place, a depot, and the ids of the stop rows, one pin per store. The page that uses this names the module
    itself: <x-page-module name="waiting-map" /> inside @push('scripts').
--}}
@if (count($pins['stores']) > 0)
    <section data-waiting-map data-style="{{ $maps['style'] }}" data-lat="{{ $maps['lat'] }}" data-lng="{{ $maps['lng'] }}" data-map-zoom="{{ $maps['zoom'] }}"
             data-failed="{{ __('The map could not load.') }}" data-rough="{{ __('approximate place') }}" data-pins="{{ json_encode($pins['stores']) }}"
             class="rounded-2xl bg-white p-3 shadow-card sm:p-4 dark:bg-gray-800">
        <div data-map-canvas class="map-canvas h-64 w-full overflow-hidden rounded-xl border border-gray-200 sm:h-80 dark:border-gray-600"
             role="application" aria-label="{{ __('Map of the stores waiting for a truck') }}"></div>

        <ul class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-gray-500 dark:text-gray-400" aria-label="{{ __('Map key') }}">
            <li class="flex items-center gap-1.5"><span class="map-pin map-pin--pending map-pin--key" aria-hidden="true"></span>{{ __('Unassigned') }}</li>
            <li class="flex items-center gap-1.5"><span class="map-pin map-pin--backload map-pin--key" aria-hidden="true">✕</span>{{ __('Backload') }}</li>
            <li class="flex hidden items-center gap-1.5" data-pick-only><span class="map-pin map-pin--chosen map-pin--key" aria-hidden="true">✓</span>{{ __('Chosen') }}</li>
        </ul>

        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
            <span data-pick-only class="hidden">{{ __('Press a pin to choose or drop that store.') }}</span>
            <span data-browse-only>{{ __('Press a pin to find its stop in the list.') }}</span>
            @if ($pins['missing'] > 0)
                {{ trans_choice(':count store is not on the map yet.|:count stores are not on the map yet.', $pins['missing'], ['count' => $pins['missing']]) }}
                @can('edit masterlists')
                    <a href="{{ route('stores.index') }}" class="font-semibold text-indigo-700 underline dark:text-indigo-300">{{ __('Place them in Master Data') }}</a>
                @endcan
            @endif
        </p>
    </section>
@elseif ($pins['missing'] > 0)
    <p class="text-sm text-gray-500 dark:text-gray-400">
        {{ __('None of the waiting stores is on the map yet.') }}
        @can('edit masterlists')
            <a href="{{ route('stores.index') }}" class="font-semibold text-indigo-700 underline dark:text-indigo-300">{{ __('Place them in Master Data') }}</a>
        @endcan
    </p>
@endif
