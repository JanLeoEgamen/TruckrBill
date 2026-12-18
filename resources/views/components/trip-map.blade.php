@props(['pins', 'maps', 'public' => false])

{{--
    The map of a trip (resources/js/pages/trip-map.js draws it). `pins` is App\Support\MapPins::forTrip(): only a
    number, a name, a place and a result per store, and the depot when the viewer may see it. The page that
    uses this must name the module itself: <x-page-module name="trip-map" /> (inside @push('scripts') on a
    signed-in page; anywhere on the public tracking page).
--}}
@php($drawn = count($pins['stops']) + ($pins['depot'] ? 1 : 0))

@if ($drawn > 0)
    <div data-trip-map data-style="{{ $maps['style'] }}" data-lat="{{ $maps['lat'] }}" data-lng="{{ $maps['lng'] }}" data-map-zoom="{{ $maps['zoom'] }}"
         data-failed="{{ __('The map could not load.') }}" data-rough="{{ __('approximate place') }}" data-pins="{{ json_encode($pins) }}">
        <div data-map-canvas class="map-canvas h-72 w-full overflow-hidden rounded-xl border border-gray-200 sm:h-96 dark:border-gray-600"
             role="application" aria-label="{{ __('Map of the stores of this trip') }}"></div>

        <ul class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-gray-500 dark:text-gray-400" aria-label="{{ __('Map key') }}">
            @if ($pins['depot'])
                <li class="flex items-center gap-1.5"><span class="map-pin map-pin--depot map-pin--key" aria-hidden="true"></span>{{ __('Depot') }}</li>
            @endif
            <li class="flex items-center gap-1.5"><span class="map-pin map-pin--pending map-pin--key" aria-hidden="true">1</span>{{ __('Waiting') }}</li>
            <li class="flex items-center gap-1.5"><span class="map-pin map-pin--served map-pin--key" aria-hidden="true">✓</span>{{ $public ? __('Delivered') : __('Served') }}</li>
            <li class="flex items-center gap-1.5"><span class="map-pin map-pin--backload map-pin--key" aria-hidden="true">✕</span>{{ $public ? __('Not delivered') : __('Backload') }}</li>
        </ul>

        @if ($pins['missing'] > 0)
            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                {{ trans_choice(':count store is not on the map yet.|:count stores are not on the map yet.', $pins['missing'], ['count' => $pins['missing']]) }}
                @unless ($public)
                    @can('edit masterlists')
                        <a href="{{ route('stores.index') }}" class="font-semibold text-indigo-700 underline dark:text-indigo-300">{{ __('Place them in Master Data') }}</a>
                    @endcan
                @endunless
            </p>
        @endif
    </div>
@elseif (! $public && $pins['missing'] > 0)
    <p class="text-sm text-gray-500 dark:text-gray-400">
        {{ __('None of the stores of this trip is on the map yet.') }}
        @can('edit masterlists')
            <a href="{{ route('stores.index') }}" class="font-semibold text-indigo-700 underline dark:text-indigo-300">{{ __('Place them in Master Data') }}</a>
        @endcan
    </p>
@endif
