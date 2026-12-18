<?php

// Maps. Every value an admin can change is a setting (System Configuration, Maps tab; App\Models\Setting::maps());
// what is here is what it falls back to, and what only the server needs.
return [

    // The map style the browser draws (MapLibre style JSON). OpenFreeMap: OpenStreetMap data, no key, no account.
    // Swap it in System Configuration for a self-hosted Protomaps style or another provider; never type it in a view.
    'style' => env('MAPS_STYLE_URL', 'https://tiles.openfreemap.org/styles/liberty'),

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
