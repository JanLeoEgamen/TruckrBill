@props(['pins', 'maps', 'public' => false, 'liveUrl' => null, 'liveEvery' => 60, 'flush' => false])

{{--
    The map of a trip (resources/js/pages/trip-map.js draws it). `pins` is App\Support\MapPins::forTrip(): only a
    number, a name, a place and a result per store, and the depot when the viewer may see it.
    `flush` (the driver's page): a map the width of its card with no border and no key, that a sheet slides over. The page that
    uses this must name the module itself: <x-page-module name="trip-map" /> (inside @push('scripts') on a
    signed-in page; anywhere on the public tracking page).
--}}
@php
    $drawn = count($pins['stops']) + ($pins['depot'] ? 1 : 0) + ($pins['truck'] ? 1 : 0) + (count($pins['trail']) > 1 ? 1 : 0) + ($liveUrl ? 1 : 0);
@endphp

@if ($drawn > 0)
    <div data-trip-map data-style="{{ $maps['style'] }}" @if ($maps['routing']) data-router="{{ $maps['router'] }}" @endif data-lat="{{ $maps['lat'] }}" data-lng="{{ $maps['lng'] }}" data-map-zoom="{{ $maps['zoom'] }}"
         data-failed="{{ __('The map could not load.') }}" data-start="{{ __('Starting point') }}" data-rough="{{ __('approximate place') }}" data-pins="{{ json_encode($pins) }}"
         @if ($liveUrl) data-live-url="{{ $liveUrl }}" data-live-every="{{ $liveEvery }}" @endif
         data-seen="{{ __('Truck last seen :ago') }}" data-seen-now="{{ __('just now') }}" data-seen-min="{{ __(':count min ago') }}" data-seen-hour="{{ __(':count h ago') }}">
        <div data-map-canvas @class(['map-canvas w-full overflow-hidden', 'map-flush h-72 sm:h-80' => $flush, 'h-64 rounded-2xl border border-gray-200 sm:h-96 dark:border-gray-600' => ! $flush])
             role="application" aria-label="{{ __('Map of the stores of this trip') }}"></div>

        {{-- Only the kinds of pin that are on this map; a lone kind needs no key (the numbers explain themselves). --}}
        @php
            $kinds = collect($pins['stops'])->pluck('result')->unique();
            $keys = ($pins['depot'] ? 1 : 0) + ($pins['truck'] || $liveUrl ? 1 : 0) + $kinds->count();
        @endphp
        @if ($keys > 1 && ! $flush)
            <ul class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-gray-500 dark:text-gray-400" aria-label="{{ __('Map key') }}">
                @if ($pins['depot'])
                    <li class="flex items-center gap-1.5"><span class="map-pin map-pin--depot map-pin--key" aria-hidden="true"></span>{{ __('Starting point (depot)') }}</li>
                @endif
                @if ($pins['truck'] || $liveUrl)
                    <li class="flex items-center gap-1.5"><span class="map-pin map-pin--truck map-pin--key" aria-hidden="true"></span>{{ __('Truck') }}</li>
                @endif
                @if ($kinds->contains('pending'))
                    <li class="flex items-center gap-1.5"><span class="map-pin map-pin--pending map-pin--key" aria-hidden="true">1</span>{{ __('Waiting') }}</li>
                @endif
                @if ($kinds->contains('served'))
                    <li class="flex items-center gap-1.5"><span class="map-pin map-pin--served map-pin--key" aria-hidden="true">✓</span>{{ $public ? __('Delivered') : __('Served') }}</li>
                @endif
                @if ($kinds->contains('backload'))
                    <li class="flex items-center gap-1.5"><span class="map-pin map-pin--backload map-pin--key" aria-hidden="true">✕</span>{{ $public ? __('Not delivered') : __('Backload') }}</li>
                @endif
                @if ($kinds->contains('cancelled'))
                    <li class="flex items-center gap-1.5"><span class="map-pin map-pin--cancelled map-pin--key" aria-hidden="true">–</span>{{ __('Cancelled') }}</li>
                @endif
            </ul>
        @endif

        {{-- Filled by pages/trip-map.js from the truck's time; empty while there is no truck. --}}
        <p data-truck-seen class="mt-2 text-xs font-semibold text-gray-600 empty:hidden dark:text-gray-300"></p>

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

        @if ($pins['depotMissing'])
            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                {{ __('The starting point (the depot) is not on the map yet.') }}
                @can('edit masterlists')
                    <a href="{{ route('depots.index') }}" class="font-semibold text-indigo-700 underline dark:text-indigo-300">{{ __('Place it in Master Data') }}</a>
                @endcan
            </p>
        @endif
    </div>
@elseif (! $public && ($pins['missing'] > 0 || $pins['depotMissing']))
    <div class="space-y-1 text-sm text-gray-500 dark:text-gray-400">
        @if ($pins['missing'] > 0)
            <p>
                {{ __('None of the stores of this trip is on the map yet.') }}
                @can('edit masterlists')
                    <a href="{{ route('stores.index') }}" class="font-semibold text-indigo-700 underline dark:text-indigo-300">{{ __('Place them in Master Data') }}</a>
                @endcan
            </p>
        @endif
        @if ($pins['depotMissing'])
            <p>
                {{ __('The starting point (the depot) is not on the map yet.') }}
                @can('edit masterlists')
                    <a href="{{ route('depots.index') }}" class="font-semibold text-indigo-700 underline dark:text-indigo-300">{{ __('Place it in Master Data') }}</a>
                @endcan
            </p>
        @endif
    </div>
@endif
