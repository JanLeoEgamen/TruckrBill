<?php

// A fresh temporary database with what the browser tests need, written once per run. The ids
// and names go to fixtures.json, which the specs read.

use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

$app = require __DIR__ . '/app.php';
$app->make(Kernel::class)->bootstrap();

Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);

$person = function (string $email, string $firstName, string $role) {
    $user = User::create([
        'first_name' => $firstName,
        'last_name' => 'Tester',
        'email' => $email,
        'password' => 'password',
        'profile_completed_at' => now(),
    ]);
    $user->assignRole($role);
};

$permissionIds = fn (array $names) => DB::table('permissions')->whereIn('name', $names)->pluck('id')->all();

Role::createRole(['name' => 'User manager'], $permissionIds([
    'view users', 'create users', 'edit users', 'delete users',
    'view roles', 'create roles', 'edit roles', 'delete roles',
    'view quick-links',
]));
// A role the user manager does not hold the access of: "stronger" than them.
Role::createRole(['name' => 'Auditor'], $permissionIds(['view audit-logs']));

$person('customer@example.com', 'Casey', Role::CUSTOMER);
$person('manager@example.com', 'Morgan', 'User manager');

// One trip waiting for an answer (toast-link.spec.js).
$trucker = DB::table('truckers')->insertGetId(['code' => 'BRW', 'company_name' => 'Browser Trucking']);
$type = DB::table('truck_types')->value('id');
$truck = DB::table('trucks')->insertGetId(['plate_number' => 'BRW 1000', 'trucker_id' => $trucker, 'truck_type_id' => $type]);
$trip = DB::table('trips')->insertGetId([
    'delivery_date' => now()->addDay()->toDateString(), 'depot_id' => DB::table('depots')->value('id') ?? DB::table('depots')->insertGetId(['name' => 'BROWSER DEPOT']),
    'truck_id' => $truck, 'trucker_id' => $trucker, 'truck_type_id' => $type, 'status' => 'pending', 'rate' => 3850,
    'created_at' => now(), 'updated_at' => now(),
]);

// A trucker account of that company (my-drivers.spec.js).
(new Database\Seeders\BusinessRoleSeeder)->run();
$person('trucker@example.com', 'Tracy', Role::TRUCKER);
DB::table('users')->where('email', 'trucker@example.com')->update(['trucker_id' => $trucker]);

// One price and one salary rate (rate-import.spec.js): downloaded and sent back.
DB::table('rates')->insert([
    'depot_id' => DB::table('trips')->where('id', $trip)->value('depot_id'), 'truck_type_id' => $type, 'province' => 'Cavite',
    'amount' => 4400, 'effective_date' => '2025-10-01', 'created_at' => now(), 'updated_at' => now(),
]);

DB::table('salary_rates')->insert([
    'depot_id' => DB::table('trips')->where('id', $trip)->value('depot_id'), 'truck_type_id' => $type, 'destination' => 'Cavite',
    'driver_pay' => 750, 'crew_pay' => 500, 'effective_date' => '2025-10-01', 'created_at' => now(), 'updated_at' => now(),
]);

// Two more waiting trips, one without a rate, confirmed together (trips-bulk.spec.js).
foreach ([2 => 4400, 3 => null] as $days => $rate) {
    DB::table('trips')->insert([
        'delivery_date' => now()->addDays($days)->toDateString(), 'depot_id' => DB::table('trips')->where('id', $trip)->value('depot_id'),
        'truck_id' => $truck, 'trucker_id' => $trucker, 'truck_type_id' => $type, 'status' => 'pending', 'rate' => $rate,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

// More than a page of waiting trips, older than the rest, for "Select all" (trips-bulk.spec.js).
$paged = DB::table('trucks')->insertGetId(['plate_number' => 'PGE 2000', 'trucker_id' => $trucker, 'truck_type_id' => $type]);
foreach (range(1, 22) as $days) {
    DB::table('trips')->insert([
        'delivery_date' => now()->subDays($days + 7)->toDateString(), 'depot_id' => DB::table('trips')->where('id', $trip)->value('depot_id'),
        'truck_id' => $paged, 'trucker_id' => $trucker, 'truck_type_id' => $type, 'status' => 'pending', 'rate' => 1000,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

// Two bills waiting for their RFP number (bill-rfp.spec.js).
foreach (['BRW000001', 'BRW000002'] as $number) {
    DB::table('bills')->insert([
        'number' => $number, 'trucker_id' => $trucker, 'status' => 'for_process', 'total' => 4312,
        'period_start' => now()->toDateString(), 'period_end' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

// A returned bill with one trip, for fixing its rate (trip-rate.spec.js).
$returned = DB::table('bills')->insertGetId([
    'number' => 'BRW000003', 'trucker_id' => $trucker, 'status' => 'returned', 'total' => 4312,
    'period_start' => now()->toDateString(), 'period_end' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
]);
DB::table('trips')->insert([
    'delivery_date' => now()->subDays(3)->toDateString(), 'depot_id' => DB::table('trips')->where('id', $trip)->value('depot_id'),
    'truck_id' => $truck, 'trucker_id' => $trucker, 'truck_type_id' => $type, 'status' => 'closed', 'rate' => 3850, 'bill_id' => $returned,
    'created_at' => now(), 'updated_at' => now(),
]);

// A truck that is out, with one store (stop-documents.spec.js).
$out = DB::table('trucks')->insertGetId(['plate_number' => 'DOC 1000', 'trucker_id' => $trucker, 'truck_type_id' => $type]);
$outTrip = DB::table('trips')->insertGetId([
    'delivery_date' => now()->toDateString(), 'depot_id' => DB::table('trips')->where('id', $trip)->value('depot_id'),
    'truck_id' => $out, 'trucker_id' => $trucker, 'truck_type_id' => $type, 'status' => 'dispatched', 'rate' => 3850,
    'created_at' => now(), 'updated_at' => now(),
]);
DB::table('trip_stops')->insert([
    'trip_id' => $outTrip, 'depot_id' => DB::table('trips')->where('id', $trip)->value('depot_id'), 'delivery_date' => now()->toDateString(),
    'store_id' => DB::table('stores')->insertGetId(['code' => 'BRW1', 'name' => 'Browser Store']),
    'created_at' => now(), 'updated_at' => now(),
]);

// A truck that is out with a Consignment store whose stops carry named files (stop-file-types.spec.js).
$typed = DB::table('trucks')->insertGetId(['plate_number' => 'TYP 1000', 'trucker_id' => $trucker, 'truck_type_id' => $type]);
$typedTrip = DB::table('trips')->insertGetId([
    'delivery_date' => now()->toDateString(), 'depot_id' => DB::table('trips')->where('id', $trip)->value('depot_id'),
    'truck_id' => $typed, 'trucker_id' => $trucker, 'truck_type_id' => $type, 'status' => 'dispatched', 'rate' => 3850,
    'created_at' => now(), 'updated_at' => now(),
]);
DB::table('trip_stops')->insert([
    'trip_id' => $typedTrip, 'depot_id' => DB::table('trips')->where('id', $trip)->value('depot_id'), 'delivery_date' => now()->toDateString(),
    'store_id' => DB::table('stores')->insertGetId(['code' => 'TYP1', 'name' => 'Consignment Store', 'sale_type' => 'Consignment']),
    'created_at' => now(), 'updated_at' => now(),
]);
// The same kind of store on a trip of its own, for the cancelled store (files of any kind).
$cancelTrip = DB::table('trips')->insertGetId([
    'delivery_date' => now()->toDateString(), 'depot_id' => DB::table('trips')->where('id', $trip)->value('depot_id'),
    'truck_id' => DB::table('trucks')->insertGetId(['plate_number' => 'TYP 2000', 'trucker_id' => $trucker, 'truck_type_id' => $type]),
    'trucker_id' => $trucker, 'truck_type_id' => $type, 'status' => 'dispatched', 'rate' => 3850,
    'created_at' => now(), 'updated_at' => now(),
]);
DB::table('trip_stops')->insert([
    'trip_id' => $cancelTrip, 'depot_id' => DB::table('trips')->where('id', $trip)->value('depot_id'), 'delivery_date' => now()->toDateString(),
    'store_id' => DB::table('stores')->insertGetId(['code' => 'TYP2', 'name' => 'Closed Consignment Store', 'sale_type' => 'Consignment']),
    'created_at' => now(), 'updated_at' => now(),
]);
DB::table('stop_file_types')->insert([
    ['sale_type' => 'Consignment', 'name' => 'Delivery receipt', 'files' => 2, 'created_at' => now(), 'updated_at' => now()],
    ['sale_type' => 'Consignment', 'name' => 'Photo of the goods', 'files' => 1, 'created_at' => now(), 'updated_at' => now()],
]);

// Two stores waiting for a truck, and the one trip that can take them (stops-bulk.spec.js). Their
// own depot, so that putting them on it reprices no other spec's trip.
$bulkDepot = DB::table('depots')->insertGetId(['name' => 'BULK DEPOT']);
$confirmedTrip = DB::table('trips')->insertGetId([
    'delivery_date' => now()->addDays(5)->toDateString(), 'depot_id' => $bulkDepot,
    'truck_id' => DB::table('trucks')->insertGetId(['plate_number' => 'BLK 3000', 'trucker_id' => $trucker, 'truck_type_id' => $type]),
    'trucker_id' => $trucker, 'truck_type_id' => $type, 'status' => 'confirmed', 'rate' => 3850,
    'created_at' => now(), 'updated_at' => now(),
]);
foreach (['BLK1' => ['First Waiting Store', 14.6000000, 121.0000000], 'BLK2' => ['Second Waiting Store', null, null]] as $code => [$name, $lat, $lng]) {
    DB::table('trip_stops')->insert([
        'trip_id' => null, 'depot_id' => $bulkDepot, 'delivery_date' => now()->toDateString(),
        'store_id' => DB::table('stores')->insertGetId(['code' => $code, 'name' => $name, 'latitude' => $lat, 'longitude' => $lng, 'geo_source' => $lat ? 'manual' : null]),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

// A third one at another depot: it cannot go along with the two.
$otherDepot = DB::table('depots')->insertGetId(['name' => 'OTHER DEPOT']);
DB::table('trips')->insert([
    'delivery_date' => now()->addDays(6)->toDateString(), 'depot_id' => $otherDepot,
    'truck_id' => DB::table('trucks')->insertGetId(['plate_number' => 'OTH 4000', 'trucker_id' => $trucker, 'truck_type_id' => $type]),
    'trucker_id' => $trucker, 'truck_type_id' => $type, 'status' => 'confirmed', 'rate' => 3850,
    'created_at' => now(), 'updated_at' => now(),
]);
DB::table('trip_stops')->insert([
    'trip_id' => null, 'depot_id' => $otherDepot, 'delivery_date' => now()->toDateString(),
    'store_id' => DB::table('stores')->insertGetId(['code' => 'OTH1', 'name' => 'Other Depot Store', 'latitude' => 10.3000000, 'longitude' => 123.9000000, 'geo_source' => 'manual']),
    'created_at' => now(), 'updated_at' => now(),
]);

// A truck that is out with two pinned stores, a pinned depot and a tracking link (maps.spec.js). Its own depot
// and stores, so that no other spec's trip changes.
$mapDepot = DB::table('depots')->insertGetId(['name' => 'MAP DEPOT', 'latitude' => 14.2300000, 'longitude' => 121.1300000, 'geo_source' => 'manual']);
$mapShare = str_repeat('k', 40);
$mapTrip = DB::table('trips')->insertGetId([
    'delivery_date' => now()->toDateString(), 'depot_id' => $mapDepot,
    'truck_id' => DB::table('trucks')->insertGetId(['plate_number' => 'MAP 5000', 'trucker_id' => $trucker, 'truck_type_id' => $type]),
    'trucker_id' => $trucker, 'truck_type_id' => $type, 'status' => 'dispatched', 'rate' => 3850, 'share_token' => $mapShare,
    'created_at' => now(), 'updated_at' => now(),
]);
foreach (['MAP1' => ['Pinned Store One', 14.5500000, 121.0500000], 'MAP2' => ['Pinned Store Two', 14.1000000, 120.9600000], 'MAP3' => ['Unpinned Store', null, null]] as $code => [$name, $lat, $lng]) {
    DB::table('trip_stops')->insert([
        'trip_id' => $mapTrip, 'depot_id' => $mapDepot, 'delivery_date' => now()->toDateString(),
        'store_id' => DB::table('stores')->insertGetId(['code' => $code, 'name' => $name, 'latitude' => $lat, 'longitude' => $lng, 'geo_source' => $lat ? 'manual' : null]),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

// A driver who can sign in, with a truck on the road and one pinned store (live-position.spec.js). Its own depot and
// company, so that no other spec's trip, driver list or map changes.
$liveCompany = DB::table('truckers')->insertGetId(['code' => 'LIV', 'company_name' => 'Live Trucking']);
$liveLink = str_repeat('m', 40);
DB::table('driver_links')->insert(['trucker_id' => $liveCompany, 'token' => $liveLink, 'created_at' => now(), 'updated_at' => now()]);
$liveDriver = DB::table('drivers')->insertGetId(['code' => 'LIV-D01', 'trucker_id' => $liveCompany, 'name' => 'Lito Livecruz', 'role' => 'Driver']);
App\Models\DriverPass::setPin($liveDriver, '482916');
$liveDepot = DB::table('depots')->insertGetId(['name' => 'LIVE DEPOT', 'latitude' => 14.2300000, 'longitude' => 121.1300000, 'geo_source' => 'manual']);
$liveTrip = DB::table('trips')->insertGetId([
    'delivery_date' => now()->toDateString(), 'depot_id' => $liveDepot, 'driver_id' => $liveDriver,
    'truck_id' => DB::table('trucks')->insertGetId(['plate_number' => 'LIV 7000', 'trucker_id' => $liveCompany, 'truck_type_id' => $type]),
    'trucker_id' => $liveCompany, 'truck_type_id' => $type, 'status' => 'dispatched', 'rate' => 3850,
    'created_at' => now(), 'updated_at' => now(),
]);
DB::table('trip_stops')->insert([
    'trip_id' => $liveTrip, 'depot_id' => $liveDepot, 'delivery_date' => now()->toDateString(),
    'store_id' => DB::table('stores')->insertGetId(['code' => 'LIV1', 'name' => 'Live Store One', 'latitude' => 14.5500000, 'longitude' => 121.0500000, 'geo_source' => 'manual']),
    'created_at' => now(), 'updated_at' => now(),
]);

file_put_contents(getenv('BROWSER_TEST_DIR') . '/fixtures.json', json_encode([
    'liveTrip' => $liveTrip,
    'liveLink' => $liveLink,
    'trip' => $trip,
    'mapTrip' => $mapTrip,
    'mapShare' => $mapShare,
    'outTrip' => $outTrip,
    'typedTrip' => $typedTrip,
    'cancelTrip' => $cancelTrip,
    'confirmedTrip' => $confirmedTrip,
    'returnedBill' => $returned,
    'roles' => DB::table('roles')->pluck('id', 'name'),
    'users' => DB::table('users')->pluck('id', 'email'),
    'permissions' => DB::table('permissions')->pluck('id', 'name'),
], JSON_PRETTY_PRINT));

// This script ends without the app's usual shutdown, which is what finishes the cache versions.
App\Support\TableCache::settle();

fwrite(fopen('php://stdout', 'w'), "Browser test data is ready.\n");
