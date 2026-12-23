<?php

// Maps. Every value an admin can change is a setting (System Configuration, Maps tab; App\Models\Setting::maps());
// what is here is what it falls back to, and what only the server needs.
return [

    // The map style the browser draws (MapLibre style JSON). OpenFreeMap: OpenStreetMap data, no key, no account.
    // Swap it in System Configuration for a self-hosted Protomaps style or another provider; never type it in a view.
    'style' => env('MAPS_STYLE_URL', 'https://tiles.openfreemap.org/styles/liberty'),

    // Road routes between the stops of a trip: an OSRM compatible address (`/route/v1/driving`), asked by the visitor's
    // browser with the stops' coordinates only. The public OSRM demo server is for light use; for a busy company set
    // MAPS_ROUTER_URL, or the address in System Configuration, to a server of your own (OSRM, or a provider with the
    // same shape).
    'router' => env('MAPS_ROUTER_URL', 'https://router.project-osrm.org/route/v1/driving'),

    // Where an empty map looks first: the middle of the Philippines.
    'center' => ['lat' => 12.8797, 'lng' => 121.7740, 'zoom' => 5],

    // `truckrbill:geocode`: Nominatim (OpenStreetMap), about one request a second is its rule. A self-hosted
    // Nominatim has the same shape, so only this address changes.
    'geocoder' => [
        'url' => env('MAPS_GEOCODER_URL', 'https://nominatim.openstreetmap.org/search'),
        'countries' => env('MAPS_GEOCODER_COUNTRIES', 'ph'),
        'pause_ms' => 1100,
    ],

];
