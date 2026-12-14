<?php

// The master data pages. One controller, one view and one script (resources/js/pages/masterlists.js)
// draw them all from this file.
//
//   table    its table; title / singular = the words on the page
//   order    the column the list is sorted by
//   paged    true = the server sends one page at a time (a list that can reach thousands)
//   fields   column => label, type, rules, list
//            type: text, email, number, date, select
//            list: true = also a table column
//            options (select): a fixed list, or from: [table, label column]
//            unique: true = no two records may share the value
//            filter: true = a dropdown in the list's Filter (a text field offers the values in use)
//
// No closures: `php artisan config:cache` cannot store them.

$truckTypes = ['L300', 'ELF', 'CLOSE VAN', 'SEMI-CLOSED'];

return [

    'truck_types' => $truckTypes,

    'types' => [

        'truckers' => [
            'table' => 'truckers', 'title' => 'Truckers', 'singular' => 'Trucker', 'order' => 'company_name',
            'fields' => [
                'code' => ['label' => 'Code', 'type' => 'text', 'rules' => 'required|alpha_num|max:20', 'list' => true, 'unique' => true],
                'company_name' => ['label' => 'Company name', 'type' => 'text', 'rules' => 'required|string|max:150', 'list' => true],
                'contact_name' => ['label' => 'Contact person', 'type' => 'text', 'rules' => 'nullable|string|max:120', 'list' => true],
                'contact_email' => ['label' => 'Contact email', 'type' => 'email', 'rules' => 'nullable|email|max:150'],
                'address' => ['label' => 'Address', 'type' => 'text', 'rules' => 'nullable|string|max:255'],
                'bos_code' => ['label' => 'BOS code', 'type' => 'text', 'rules' => 'nullable|string|max:40'],
                'vat_code' => ['label' => 'VAT code', 'type' => 'text', 'rules' => 'nullable|string|max:20'],
                'vat_code_name' => ['label' => 'VAT code name', 'type' => 'text', 'rules' => 'nullable|string|max:100'],
                'wtax_code' => ['label' => 'Withholding tax code', 'type' => 'text', 'rules' => 'nullable|string|max:20'],
                'wtax_name' => ['label' => 'Withholding tax name', 'type' => 'text', 'rules' => 'nullable|string|max:100'],
                'gl_account_number' => ['label' => 'GL account number', 'type' => 'text', 'rules' => 'nullable|string|max:30'],
                'gl_account_description' => ['label' => 'GL account name', 'type' => 'text', 'rules' => 'nullable|string|max:100'],
            ],
        ],

        'trucks' => [
            'table' => 'trucks', 'title' => 'Trucks', 'singular' => 'Truck', 'order' => 'plate_number',
            'fields' => [
                'plate_number' => ['label' => 'Plate number', 'type' => 'text', 'rules' => 'required|string|max:20', 'list' => true, 'unique' => true],
                'trucker_id' => ['label' => 'Trucker', 'type' => 'select', 'rules' => 'required|integer', 'list' => true, 'filter' => true, 'from' => ['truckers', 'company_name']],
                'truck_type' => ['label' => 'Truck type', 'type' => 'select', 'rules' => 'required', 'list' => true, 'filter' => true, 'options' => $truckTypes],
                'driver_id' => ['label' => 'Usual driver', 'type' => 'select', 'rules' => 'nullable|integer', 'list' => true, 'from' => ['drivers', 'name']],
                'capacity_box' => ['label' => 'Capacity (boxes)', 'type' => 'number', 'rules' => 'nullable|integer|min:0|max:1000000', 'list' => true],
                'capacity_pcs' => ['label' => 'Capacity (pieces)', 'type' => 'number', 'rules' => 'nullable|integer|min:0|max:100000000', 'list' => true],
            ],
        ],

        'drivers' => [
            'table' => 'drivers', 'title' => 'Drivers and crew', 'singular' => 'Driver', 'order' => 'name',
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
            'table' => 'stores', 'title' => 'Stores', 'singular' => 'Store', 'order' => 'name', 'paged' => true,
            'fields' => [
                'code' => ['label' => 'Store code', 'type' => 'text', 'rules' => 'required|string|max:30', 'list' => true, 'unique' => true],
                'name' => ['label' => 'Name', 'type' => 'text', 'rules' => 'required|string|max:200', 'list' => true],
                'address' => ['label' => 'Address', 'type' => 'text', 'rules' => 'nullable|string|max:500'],
                'city' => ['label' => 'City', 'type' => 'text', 'rules' => 'nullable|string|max:100', 'list' => true],
                'province' => ['label' => 'Province', 'type' => 'text', 'rules' => 'nullable|string|max:100', 'list' => true, 'filter' => true],
                'location' => ['label' => 'Area', 'type' => 'text', 'rules' => 'nullable|string|max:100', 'list' => true],
                'sale_type' => ['label' => 'Sale type', 'type' => 'text', 'rules' => 'nullable|string|max:30', 'list' => true, 'filter' => true],
            ],
        ],

        'rates' => [
            'table' => 'rates', 'title' => 'Rates', 'singular' => 'Rate', 'order' => 'province', 'paged' => true,
            'fields' => [
                'depot_id' => ['label' => 'Depot', 'type' => 'select', 'rules' => 'required|integer', 'list' => true, 'filter' => true, 'from' => ['depots', 'name']],
                'truck_type' => ['label' => 'Truck type', 'type' => 'select', 'rules' => 'required', 'list' => true, 'filter' => true, 'options' => $truckTypes],
                'location' => ['label' => 'Area', 'type' => 'text', 'rules' => 'nullable|string|max:100', 'list' => true],
                'province' => ['label' => 'Province', 'type' => 'text', 'rules' => 'nullable|string|max:100', 'list' => true, 'filter' => true],
                'city' => ['label' => 'City (empty = whole province)', 'column' => 'City', 'type' => 'text', 'rules' => 'nullable|string|max:100', 'list' => true],
                'amount' => ['label' => 'Price per trip', 'type' => 'number', 'rules' => 'required|numeric|min:1|max:99999999', 'list' => true],
                'effective_date' => ['label' => 'Starts on', 'type' => 'date', 'rules' => 'required|date', 'list' => true],
            ],
        ],

        'depots' => [
            'table' => 'depots', 'title' => 'Depots', 'singular' => 'Depot', 'order' => 'name',
            'fields' => [
                'name' => ['label' => 'Name', 'type' => 'text', 'rules' => 'required|string|max:60', 'list' => true, 'unique' => true],
                'profit_center' => ['label' => 'Profit center', 'type' => 'text', 'rules' => 'nullable|string|max:40', 'list' => true],
            ],
        ],
    ],

    // A record that others point at cannot be deleted: type => [[table, column, what it is], ...].
    'in_use' => [
        'truckers' => [['trucks', 'trucker_id', 'trucks'], ['drivers', 'trucker_id', 'drivers'], ['trips', 'trucker_id', 'trips']],
        'trucks' => [['trips', 'truck_id', 'trips']],
        'drivers' => [['trucks', 'driver_id', 'trucks']],
        'stores' => [['trip_stops', 'store_id', 'deliveries']],
        'depots' => [['rates', 'depot_id', 'rates'], ['trips', 'depot_id', 'trips']],
    ],

];
