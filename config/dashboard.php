<?php

// The dashboard's widgets: ONE entry per graph, list or number card, each behind its own permission.
// App\Support\Dashboard decides who gets which widget (and reads the data of those only), and the
// Roles page uses `row` / `label` to draw the widgets' permissions as chips on a few rows.
//
//   permission  the widget's own permission
//   requires    optional: drawn only for someone who ALSO holds at least one of these (the pages
//               whose rows the widget is made of)
//   row, label  its chip on the Roles page
//   view, data  the partial, and the method that reads its data (null = nothing to show)
//
// A new widget = an entry here + its permission in Role::PERMISSIONS (and docs/security.md) + the
// view + the data method (a class under App\Support\Dashboard\) + tests. A new `row` also goes in
// Role::PERMISSION_SECTIONS. `view` is included by dashboard.blade.php as it is, with the data
// method's array as its variables. No closures: `php artisan config:cache` cannot store them.
// The order here is the order of the chips and of the cards.
//
//   'orders-today' => [
//       'permission' => 'view dashboard-orders-today',
//       'row' => 'dashboard',
//       'label' => 'Orders today',
//       'view' => 'dashboard.widgets.orders-today',
//       'data' => [\App\Support\Dashboard\CounterWidgets::class, 'ordersToday'],
//   ],
return [

    'widgets' => [
        // Today's deliveries, or the next day that has some.
        'today' => [
            'permission' => 'view dashboard-today',
            'requires' => ['view trips', 'confirm trips'],
            'row' => 'work-queue',
            'label' => 'Deliveries today',
            'view' => 'dashboard.widgets.today',
            'data' => [\App\Support\Dashboard\Today::class, 'forUser'],
        ],
        // The trips and bills waiting for this person.
        'work-queue' => [
            'permission' => 'view work-queue',
            'row' => 'work-queue',
            'label' => 'Waiting for me',
            'view' => 'dashboard.widgets.work-queue',
            'data' => [\App\Support\Dashboard\WorkQueue::class, 'forUser'],
        ],
        // Things that will be a problem later: no trips tomorrow, no rate, stores without a truck.
        'reminders' => [
            'permission' => 'view dashboard-reminders',
            'requires' => ['view trips'],
            'row' => 'work-queue',
            'label' => 'Worth a look',
            'view' => 'dashboard.widgets.reminders',
            'data' => [\App\Support\Dashboard\Reminders::class, 'forUser'],
        ],
        // A month of deliveries, counted per day.
        'calendar' => [
            'permission' => 'view dashboard-calendar',
            'requires' => ['view trips', 'confirm trips'],
            'row' => 'work-queue',
            'label' => 'Delivery calendar',
            'view' => 'dashboard.widgets.calendar',
            'data' => [\App\Support\Dashboard\TripCalendar::class, 'forUser'],
        ],
        // Owed, paid and delivered, in pesos, for every company.
        'money' => [
            'permission' => 'view dashboard-money',
            'requires' => ['view bills'],
            'row' => 'work-queue',
            'label' => 'Money summary',
            'view' => 'dashboard.widgets.money',
            'data' => [\App\Support\Dashboard\Money::class, 'forUser'],
        ],
        // The unfinished bills by stage, and how long they have waited there.
        'pipeline' => [
            'permission' => 'view dashboard-pipeline',
            'requires' => ['view bills'],
            'row' => 'work-queue',
            'label' => 'Bill pipeline',
            'view' => 'dashboard.widgets.pipeline',
            'data' => [\App\Support\Dashboard\BillPipeline::class, 'forUser'],
        ],
        // Closed trips and their cost, week by week.
        'trend' => [
            'permission' => 'view dashboard-trend',
            'requires' => ['view bills'],
            'row' => 'work-queue',
            'label' => 'Weekly trend',
            'view' => 'dashboard.widgets.trend',
            'data' => [\App\Support\Dashboard\WeeklyTrend::class, 'forUser'],
        ],
        // Stores served against stores that came back.
        'delivery' => [
            'permission' => 'view dashboard-delivery',
            'requires' => ['view trips'],
            'row' => 'work-queue',
            'label' => 'Delivery success',
            'view' => 'dashboard.widgets.delivery',
            'data' => [\App\Support\Dashboard\DeliverySuccess::class, 'forUser'],
        ],
        // Trips, cost, backloads and declines of each trucking company.
        'truckers' => [
            'permission' => 'view dashboard-truckers',
            'requires' => ['view bills'],
            'row' => 'work-queue',
            'label' => 'Trucker comparison',
            'view' => 'dashboard.widgets.truckers',
            'data' => [\App\Support\Dashboard\TruckerComparison::class, 'forUser'],
        ],
    ],

];
