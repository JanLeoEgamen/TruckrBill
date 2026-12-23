<?php

// The master data pages. One controller, one view and one script (resources/js/pages/masterlists.js)
// draw them all from this file.
//
//   table    its table; title / singular = the words on the page
//   order    the column the list is sorted by
//   split    [column, value, true = only the rows with it / false = all the others]: two pages over one table
//   paged    true = the server sends one page at a time (a list that can reach thousands)
//   fields   column => label, type, rules, list
//            type: text, email, number, date, select
//            list: true = also a table column
//            options (select): a fixed list, or from: [table, label column]
//            where (with from): only the rows with these values; with: a second column in the dropdown
//            unique: true = no two records may share the value
//            default: chosen in the add form, and stored when the field is left empty
//            min / max (number): the least and most the form takes
//   upper    columns kept in upper case, besides plate_number and code
//   pin      [latitude column, longitude column]: the form draws a map to drop the pin on (App\Support\MapPins).
//            The table also needs a geo_source column: it says whether a person placed the pin.
//            The list gets a Map pin filter (No pin, ...). geocoded: true = truckrbill:geocode fills this list too, so
//            the filter also offers the sources it writes (address, city)
//   revive   a unique column: adding the value of a deleted record brings that record back
//   history  true = price history (App\Models\RateHistory, rates only): the list shows one row per place
//            (the price in effect) with a History button for the other dates, and every change is kept
//   import   the App\Support\ExcelImport of the list: it gets an Import (from Excel) button
//            filter: true = a dropdown in the list's Filter (a text field offers the values in use)
//
// No closures: `php artisan config:cache` cannot store them.

use App\Support\DriverImport;
use App\Support\InternalTruckerImport;
use App\Support\RateImport;
use App\Support\SalaryRateImport;
use App\Support\TruckerImport;
use App\Support\TruckImport;

// The fields of a trucking company, outside or our own.
$trucker = [
    'code' => ['label' => 'Code', 'type' => 'text', 'rules' => 'required|alpha_num|max:20', 'list' => true, 'unique' => true],
    'company_name' => ['label' => 'Company name', 'type' => 'text', 'rules' => 'required|string|max:150', 'list' => true],
    'contact_name' => ['label' => 'Contact person', 'type' => 'text', 'rules' => 'nullable|string|max:120', 'list' => true],
    'contact_email' => ['label' => 'Contact email', 'type' => 'email', 'rules' => 'nullable|email|max:150'],
    'address' => ['label' => 'Address', 'type' => 'text', 'rules' => 'nullable|string|max:255'],
    'bos_code' => ['label' => 'BOS code', 'type' => 'text', 'rules' => 'nullable|string|max:40'],
    'vat_code_id' => ['label' => 'VAT code', 'type' => 'select', 'rules' => 'nullable|integer', 'from' => ['tax_codes', 'code'], 'where' => ['type' => 'VAT'], 'with' => 'description'],
    'wtax_code_id' => ['label' => 'Withholding tax code', 'type' => 'select', 'rules' => 'nullable|integer', 'from' => ['tax_codes', 'code'], 'where' => ['type' => 'Withholding'], 'with' => 'description'],
    'gl_account_id' => ['label' => 'GL account', 'type' => 'select', 'rules' => 'nullable|integer', 'from' => ['gl_accounts', 'account_number'], 'with' => 'name'],
];

// Which of the two pages lists it. Changing it moves the company to the other.
$fleet = ['label' => 'Fleet', 'type' => 'select', 'rules' => 'nullable', 'options' => ['Outside', 'Internal']];

return [

    'types' => [

        // Truckers and internal truckers are one table, split by `fleet`.
        'truckers' => [
            'table' => 'truckers', 'title' => 'Truckers', 'singular' => 'Trucker', 'order' => 'company_name', 'import' => TruckerImport::class,
            'split' => ['fleet', 'Internal', false],
            'fields' => $trucker + ['fleet' => $fleet + ['default' => 'Outside']],
        ],

        // Our own trucks: paid from the salary matrix, and their trips need no confirmation.
        'internal-truckers' => [
            'table' => 'truckers', 'title' => 'Internal truckers', 'singular' => 'Internal trucker', 'order' => 'company_name', 'import' => InternalTruckerImport::class,
            'split' => ['fleet', 'Internal', true],
            'fields' => $trucker + ['fleet' => $fleet + ['default' => 'Internal']],
        ],

        'trucks' => [
            'table' => 'trucks', 'title' => 'Trucks', 'singular' => 'Truck', 'order' => 'plate_number', 'import' => TruckImport::class,
            'fields' => [
                'plate_number' => ['label' => 'Plate number', 'type' => 'text', 'rules' => 'required|string|max:20', 'list' => true, 'unique' => true],
                'trucker_id' => ['label' => 'Trucker', 'type' => 'select', 'rules' => 'required|integer', 'list' => true, 'filter' => true, 'from' => ['truckers', 'company_name']],
                'truck_type_id' => ['label' => 'Truck type', 'type' => 'select', 'rules' => 'required|integer', 'list' => true, 'filter' => true, 'from' => ['truck_types', 'name']],
                'driver_id' => ['label' => 'Usual driver', 'type' => 'select', 'rules' => 'nullable|integer', 'list' => true, 'from' => ['drivers', 'name']],
                'capacity_box' => ['label' => 'Capacity (boxes)', 'type' => 'number', 'rules' => 'nullable|integer|min:0|max:1000000', 'list' => true],
                'capacity_pcs' => ['label' => 'Capacity (pieces)', 'type' => 'number', 'rules' => 'nullable|integer|min:0|max:100000000', 'list' => true],
            ],
        ],

        'drivers' => [
            'table' => 'drivers', 'title' => 'Drivers and crew', 'singular' => 'Driver', 'order' => 'name', 'import' => DriverImport::class,
            'fields' => [
                'code' => ['label' => 'Code', 'type' => 'text', 'rules' => 'required|string|max:30', 'list' => true, 'unique' => true],
                'name' => ['label' => 'Name', 'type' => 'text', 'rules' => 'required|string|max:150', 'list' => true],
                'trucker_id' => ['label' => 'Trucker', 'type' => 'select', 'rules' => 'required|integer', 'list' => true, 'filter' => true, 'from' => ['truckers', 'company_name']],
                'role' => ['label' => 'Role', 'type' => 'select', 'rules' => 'required', 'list' => true, 'filter' => true, 'options' => ['Driver', 'Crew']],
                'mobile' => ['label' => 'Mobile', 'type' => 'text', 'rules' => 'nullable|string|max:40', 'list' => true],
                'email' => ['label' => 'Email', 'type' => 'email', 'rules' => 'nullable|email|max:150'],
            ],
        ],

        'stores' => [
            'table' => 'stores', 'title' => 'Stores', 'singular' => 'Store', 'order' => 'name', 'paged' => true, 'pin' => ['latitude', 'longitude'], 'geocoded' => true,
            'fields' => [
                'code' => ['label' => 'Store code', 'type' => 'text', 'rules' => 'required|string|max:30', 'list' => true, 'unique' => true],
                'name' => ['label' => 'Name', 'type' => 'text', 'rules' => 'required|string|max:200', 'list' => true],
                'address' => ['label' => 'Address', 'type' => 'text', 'rules' => 'nullable|string|max:500'],
                'city' => ['label' => 'City', 'type' => 'text', 'rules' => 'nullable|string|max:100', 'list' => true],
                'province' => ['label' => 'Province', 'type' => 'text', 'rules' => 'nullable|string|max:100', 'list' => true, 'filter' => true],
                'location' => ['label' => 'Area', 'type' => 'text', 'rules' => 'nullable|string|max:100', 'list' => true],
                'sale_type' => ['label' => 'Sale type', 'type' => 'text', 'rules' => 'nullable|string|max:30', 'list' => true, 'filter' => true],
                'counter_type' => ['label' => 'Counter type', 'type' => 'select', 'rules' => 'nullable', 'list' => true, 'filter' => true, 'options' => ['Forecounter', 'Autocounter']],
                'is_mother_account' => ['label' => 'Mother account', 'type' => 'select', 'rules' => 'nullable', 'list' => true, 'filter' => true, 'options' => ['Yes', 'No']],
                'latitude' => ['label' => 'Latitude', 'type' => 'number', 'min' => -90, 'max' => 90, 'rules' => 'nullable|numeric|between:-90,90'],
                'longitude' => ['label' => 'Longitude', 'type' => 'number', 'min' => -180, 'max' => 180, 'rules' => 'nullable|numeric|between:-180,180'],
            ],
        ],

        'rates' => [
            'table' => 'rates', 'title' => 'Rates', 'singular' => 'Rate', 'order' => 'province', 'paged' => true, 'import' => RateImport::class, 'history' => true, 'priced' => true,
            'hint' => 'Each place is listed once, at the price in effect today. Its earlier and upcoming prices are under History.',
            'fields' => [
                'depot_id' => ['label' => 'Depot', 'type' => 'select', 'rules' => 'required|integer', 'list' => true, 'filter' => true, 'from' => ['depots', 'name']],
                'truck_type_id' => ['label' => 'Truck type', 'type' => 'select', 'rules' => 'required|integer', 'list' => true, 'filter' => true, 'from' => ['truck_types', 'name']],
                'location' => ['label' => 'Area', 'type' => 'text', 'rules' => 'nullable|string|max:100', 'list' => true],
                'province' => ['label' => 'Province', 'type' => 'text', 'rules' => 'nullable|string|max:100', 'list' => true, 'filter' => true],
                'city' => ['label' => 'City (empty = whole province)', 'column' => 'City', 'type' => 'text', 'rules' => 'nullable|string|max:100', 'list' => true],
                'amount' => ['label' => 'Price per trip', 'type' => 'number', 'rules' => 'required|numeric|min:1|max:99999999', 'list' => true],
                'effective_date' => ['label' => 'Starts on', 'type' => 'date', 'rules' => 'required|date', 'list' => true],
            ],
        ],

        // Driver and crew pay of our own trucks, per trip.
        'salary-rates' => [
            'table' => 'salary_rates', 'title' => 'Salary matrix', 'singular' => 'Salary rate', 'order' => 'destination', 'paged' => true, 'import' => SalaryRateImport::class, 'priced' => true,
            'fields' => [
                'depot_id' => ['label' => 'From (depot)', 'type' => 'select', 'rules' => 'required|integer', 'list' => true, 'filter' => true, 'from' => ['depots', 'name']],
                'truck_type_id' => ['label' => 'Truck type', 'type' => 'select', 'rules' => 'required|integer', 'list' => true, 'filter' => true, 'from' => ['truck_types', 'name']],
                'destination' => ['label' => 'To (store name, city, province or area)', 'column' => 'To', 'type' => 'text', 'rules' => 'required|string|max:100', 'list' => true],
                'driver_pay' => ['label' => 'Driver pay per trip', 'type' => 'number', 'rules' => 'required|numeric|min:0|max:99999999', 'list' => true],
                'crew_pay' => ['label' => 'Crew pay per trip', 'type' => 'number', 'rules' => 'required|numeric|min:0|max:99999999', 'list' => true],
                'effective_date' => ['label' => 'Starts on', 'type' => 'date', 'rules' => 'required|date', 'list' => true],
            ],
        ],

        'depots' => [
            'table' => 'depots', 'title' => 'Depots', 'singular' => 'Depot', 'order' => 'name', 'pin' => ['latitude', 'longitude'],
            'fields' => [
                'name' => ['label' => 'Name', 'type' => 'text', 'rules' => 'required|string|max:60', 'list' => true, 'unique' => true],
                'profit_center' => ['label' => 'Profit center', 'type' => 'text', 'rules' => 'nullable|string|max:40', 'list' => true],
                'charging_company' => ['label' => 'Charging company', 'type' => 'text', 'rules' => 'nullable|string|max:120', 'list' => true],
                'address' => ['label' => 'Address', 'type' => 'text', 'rules' => 'nullable|string|max:500', 'list' => true],
                'latitude' => ['label' => 'Latitude', 'type' => 'number', 'min' => -90, 'max' => 90, 'rules' => 'nullable|numeric|between:-90,90'],
                'longitude' => ['label' => 'Longitude', 'type' => 'number', 'min' => -180, 'max' => 180, 'rules' => 'nullable|numeric|between:-180,180'],
            ],
        ],

        // Picked by truckers, tax codes and bill charges ("What is it for?"). BOS gets the number.
        'gl-accounts' => [
            'table' => 'gl_accounts', 'title' => 'GL accounts', 'singular' => 'GL account', 'order' => 'account_number',
            'revive' => 'account_number',
            'fields' => [
                'account_number' => ['label' => 'GL account number', 'type' => 'text', 'rules' => 'required|string|max:30', 'list' => true, 'unique' => true],
                'name' => ['label' => 'GL account name', 'type' => 'text', 'rules' => 'required|string|max:150', 'list' => true],
            ],
        ],

        // Rates are priced per depot and truck type.
        'truck-types' => [
            'table' => 'truck_types', 'title' => 'Truck types', 'singular' => 'Truck type', 'order' => 'name',
            'upper' => ['name'], 'revive' => 'name',
            'fields' => [
                'name' => ['label' => 'Name', 'type' => 'text', 'rules' => 'required|string|max:30', 'list' => true, 'unique' => true],
            ],
        ],
    ],

    // Lists with a page, routes and permissions of their own: not a tab of Master Data.
    'standalone' => [

        // App\Http\Controllers\TaxCodeController, under the System Configuration permissions.
        'tax-codes' => [
            'table' => 'tax_codes', 'title' => 'Tax Codes', 'singular' => 'Tax code', 'order' => 'code',
            'hint' => 'Each trucker has a VAT code and a withholding tax code, and their bills take the rates of those codes. A change applies to bills made afterwards.',
            'fields' => [
                'type' => ['label' => 'Type', 'type' => 'select', 'rules' => 'required', 'list' => true, 'filter' => true, 'options' => ['VAT', 'Withholding']],
                'code' => ['label' => 'Code', 'type' => 'text', 'rules' => 'required|string|max:20', 'list' => true, 'unique' => true],
                'description' => ['label' => 'Description', 'type' => 'text', 'rules' => 'required|string|max:100', 'list' => true],
                'rate' => ['label' => 'Rate (%)', 'type' => 'number', 'rules' => 'required|numeric|between:0,100', 'list' => true],
                'gl_account_id' => ['label' => 'GL account', 'type' => 'select', 'rules' => 'nullable|integer', 'list' => true, 'from' => ['gl_accounts', 'account_number'], 'with' => 'name'],
                'vat_relief' => ['label' => 'VAT relief', 'type' => 'text', 'rules' => 'nullable|string|max:30'],
                'vat_relief_category' => ['label' => 'VAT relief category', 'type' => 'text', 'rules' => 'nullable|string|max:60'],
            ],
        ],
    ],

    // A record that others point at cannot be deleted: type => [[table, column, what it is], ...].
    'in_use' => [
        'gl-accounts' => [['truckers', 'gl_account_id', 'truckers using it'], ['tax_codes', 'gl_account_id', 'tax codes using it']],
        'tax-codes' => [['truckers', 'vat_code_id', 'truckers using it'], ['truckers', 'wtax_code_id', 'truckers using it']],
        'truckers' => [['trucks', 'trucker_id', 'trucks'], ['drivers', 'trucker_id', 'drivers'], ['trips', 'trucker_id', 'trips']],
        'internal-truckers' => [['trucks', 'trucker_id', 'trucks'], ['drivers', 'trucker_id', 'drivers'], ['trips', 'trucker_id', 'trips']],
        'trucks' => [['trips', 'truck_id', 'trips']],
        'truck-types' => [['trucks', 'truck_type_id', 'trucks'], ['rates', 'truck_type_id', 'rates'], ['salary_rates', 'truck_type_id', 'salary rates'], ['trips', 'truck_type_id', 'trips']],
        'drivers' => [['trucks', 'driver_id', 'trucks']],
        'stores' => [['trip_stops', 'store_id', 'deliveries']],
        'depots' => [['rates', 'depot_id', 'rates'], ['salary_rates', 'depot_id', 'salary rates'], ['trips', 'depot_id', 'trips']],
    ],

];
