{{-- The map under the Latitude and Longitude boxes of a store or depot form (resources/js/ui/pin-picker.js).
     $mode = create | edit (the ids of the two boxes), $pin = [latitude column, longitude column], $maps = Setting::maps().
     Left out when maps are switched off in System Configuration; the two boxes still work. --}}
<div data-pin-picker data-lat="{{ $mode }}-{{ $pin[0] }}" data-lng="{{ $mode }}-{{ $pin[1] }}"
     data-style="{{ $maps['style'] }}" data-center-lat="{{ $maps['lat'] }}" data-center-lng="{{ $maps['lng'] }}" data-map-zoom="{{ $maps['zoom'] }}"
     data-title="{{ __('The pin. Drag it to move it.') }}" data-failed="{{ __('The map could not load. You can still type the coordinates.') }}"
     data-placed="{{ __('Click the map or drag the pin to move it.') }}" data-empty="{{ __('No pin yet. Click the map where it is.') }}"
     class="space-y-2">
    <div data-map-canvas class="map-canvas h-64 w-full overflow-hidden rounded-xl border border-gray-200 dark:border-gray-600" role="application" aria-label="{{ __('Map to place the pin') }}"></div>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <p data-pin-note class="text-xs text-gray-500 dark:text-gray-400">{{ __('No pin yet. Click the map where it is.') }}</p>
        <button type="button" data-pin-clear hidden class="rounded-full border border-gray-200 px-3 py-1 text-xs font-medium text-gray-600 transition hover:bg-gray-100 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700">{{ __('Clear pin') }}</button>
    </div>
</div>
