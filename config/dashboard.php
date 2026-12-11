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
        // The trips and bills waiting for this person.
        'work-queue' => [
            'permission' => 'view work-queue',
            'row' => 'work-queue',
            'label' => 'Waiting for me',
            'view' => 'dashboard.widgets.work-queue',
            'data' => [\App\Support\Dashboard\WorkQueue::class, 'forUser'],
        ],
    ],

];
