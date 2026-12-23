<?php

namespace App\Support;

use App\Models\User;

// The sidebar's groups and pages, in one place: layouts/navigation.blade.php draws the menu from it and
// the group overview pages (OverviewController, one per group title) draw their cards from it, so a new
// page is ONE entry here and shows up in both.
//
// A group with a `key` is a folding group with its own overview page (`overview.show`); the first group
// (key null) is the Dashboard link on its own.
class Navigation
{
    // One line of what each page is for, shown on the overview cards. Keyed by route name.
    private const ABOUT = [
        'trips.index' => 'Every delivery: confirm, dispatch and close it.',
        'schedule.create' => 'Upload the delivery schedule (CSV) and check its rows.',
        'my-drivers.index' => 'The drivers and helpers of your company.',
        'bills.index' => 'The weekly bill of each trucker, from confirmation to payment.',
        'crew-pay.index' => 'What the drivers and crew of our own trucks are paid.',
        'incidents.index' => 'Problems reported on a trip, and what was done about them.',
        'adjustments.index' => 'A trucker asks to add or take off an amount on its next bill.',
        'announcements.index' => 'Messages to everyone or to chosen roles, now or later.',
        'roles.index' => 'What each role may see and do.',
        'users.index' => 'The people who sign in, their roles and invitations.',
        'approvals.index' => 'Who gives each approval of a bill, an incident report and a billing adjustment.',
        'settings.index' => 'Branding, billing days, notifications and the public pages.',
        'tax-codes.index' => 'The VAT and withholding codes, and their rates.',
        'stop-file-types.index' => 'The files the depot attaches to each stop, by sale type.',
        'audit-logs.index' => 'Who did what, and when.',
        'truckers.index' => 'The trucking companies we hire, with their tax codes.',
        'internal-truckers.index' => 'Our own trucking companies, paid by salary matrix.',
        'trucks.index' => 'Trucks by plate number and truck type.',
        'drivers.index' => 'Drivers and helpers of each company.',
        'stores.index' => 'Delivery stops, with the city and province that set the price.',
        'rates.index' => 'The price of a trip: depot, truck type and destination.',
        'salary-rates.index' => 'What our own drivers and crew are paid per trip.',
        'depots.index' => 'Where the trips start.',
        'gl-accounts.index' => 'The accounts that charges and trip lines are booked to.',
        'truck-types.index' => 'The kinds of truck a trip can be priced for.',
    ];

    private const GROUP_ABOUT = [
        'operations' => 'The day to day work, from the delivery schedule to payment.',
        'master-data' => 'The lists the other pages are built on. Keep them right and trips price themselves.',
        'access' => 'Who may sign in and do what, and how the system is set up.',
    ];

    /**
     * Every group with every page, for nobody in particular (the permissions are on the links).
     *
     * @return list<array{key: ?string, label?: string, icon?: string, about?: string, links: list<array>}>
     */
    public static function all(): array
    {
        // Master Data: one link per list of config/masterlists.php, so a new list shows up by itself.
        $masterData = [];

        foreach (config('masterlists.types') as $slug => $list) {
            // A list of prices needs "view rates" as well (`requires`): the depot may open the other lists, not these.
            $masterData[] = ['route' => $slug . '.index', 'active' => $slug . '.*', 'permission' => 'view masterlists', 'requires' => ($list['priced'] ?? false) ? 'view rates' : null, 'icon' => $slug, 'label' => __($list['title']), 'short' => __($list['title'])];
        }

        $groups = [
            ['key' => null, 'links' => [
                ['route' => 'dashboard', 'active' => 'dashboard', 'permission' => null, 'icon' => 'dashboard', 'label' => __('Dashboard'), 'short' => __('Home')],
            ]],
            ['key' => 'operations', 'label' => __('Operations'), 'icon' => 'operations', 'links' => [
                ['route' => 'trips.index', 'active' => 'trips.*', 'permission' => ['view trips', 'confirm trips'], 'icon' => 'trips', 'label' => __('Trips'), 'short' => __('Trips')],
                ['route' => 'schedule.create', 'active' => 'schedule.*', 'permission' => 'upload trips', 'icon' => 'upload', 'label' => __('Upload Schedule'), 'short' => __('Upload')],
                ['route' => 'bills.index', 'active' => 'bills.*', 'permission' => ['view bills', 'confirm bills'], 'icon' => 'bills', 'label' => __('Bills'), 'short' => __('Bills')],
                ['route' => 'crew-pay.index', 'active' => 'crew-pay.*', 'permission' => 'view crew-pay', 'icon' => 'crew-pay', 'label' => __('Crew Pay'), 'short' => __('Pay')],
                ['route' => 'adjustments.index', 'active' => 'adjustments.*', 'permission' => ['view adjustments', 'request adjustments', 'approve-first adjustments', 'approve-final adjustments'], 'icon' => 'bills', 'label' => __('Billing Adjustments'), 'short' => __('Adjust')],
                ['route' => 'incidents.index', 'active' => 'incidents.*', 'permission' => ['view incidents', 'report incidents', 'approve incidents', 'contest incidents', 'validate incidents', 'resolve incidents', 'charge incidents'], 'icon' => 'incidents', 'label' => __('Incidents'), 'short' => __('Issues')],
                ['route' => 'my-drivers.index', 'active' => 'my-drivers.*', 'permission' => 'manage drivers', 'company' => true, 'icon' => 'drivers', 'label' => __('My Drivers'), 'short' => __('Drivers')],
                ['route' => 'announcements.index', 'active' => 'announcements.*', 'permission' => 'send announcements', 'icon' => 'announcements', 'label' => __('Announcements'), 'short' => __('News')],
            ]],
            ['key' => 'master-data', 'label' => __('Master Data'), 'icon' => 'masterlists', 'links' => $masterData],
            ['key' => 'access', 'label' => __('Access'), 'icon' => 'access', 'links' => [
                ['route' => 'roles.index', 'active' => 'roles.*', 'permission' => 'view roles', 'icon' => 'roles', 'label' => __('Roles'), 'short' => __('Roles')],
                ['route' => 'users.index', 'active' => 'users.*', 'permission' => 'view users', 'icon' => 'users', 'label' => __('Users'), 'short' => __('Users')],
                ['route' => 'approvals.index', 'active' => 'approvals.*', 'permission' => 'manage approvals', 'icon' => 'roles', 'label' => __('Approval Matrix'), 'short' => __('Approvals')],
                ['route' => 'settings.index', 'active' => 'settings.*', 'permission' => 'view settings', 'icon' => 'settings', 'label' => __('System Configuration'), 'short' => __('Settings')],
                ['route' => 'tax-codes.index', 'active' => 'tax-codes.*', 'permission' => 'view settings', 'icon' => 'tax-codes', 'label' => __('Tax Codes'), 'short' => __('Tax')],
                ['route' => 'stop-file-types.index', 'active' => 'stop-file-types.*', 'permission' => 'view settings', 'icon' => 'stop-files', 'label' => __('Stop Files'), 'short' => __('Files')],
                ['route' => 'audit-logs.index', 'active' => 'audit-logs.*', 'permission' => 'view audit-logs', 'icon' => 'audit-logs', 'label' => __('Audit Trail'), 'short' => __('Audit')],
            ]],
        ];

        foreach ($groups as &$group) {
            if ($group['key']) {
                $group['about'] = __(self::GROUP_ABOUT[$group['key']] ?? '');
            }

            foreach ($group['links'] as &$link) {
                $link['about'] = __(self::ABOUT[$link['route']] ?? '');
            }

            unset($link);
        }

        unset($group);

        return $groups;
    }

    /**
     * The groups with only the pages this person may open. A group left with no page is still returned
     * (empty), so the caller decides what to do with it. A `company` page is about the account's own
     * trucking company, so it is left out for an account linked to none.
     */
    public static function for(User $user): array
    {
        $groups = self::all();

        foreach ($groups as &$group) {
            $group['links'] = array_values(array_filter($group['links'], fn (array $link) => ($link['permission'] === null || $user->canAny((array) $link['permission']))
                && (empty($link['requires']) || $user->can($link['requires']))
                && (empty($link['company']) || $user->trucker_id)));
        }

        unset($group);

        return $groups;
    }

    /** One folding group by its key, with only the pages this person may open; null = no such group. */
    public static function group(User $user, string $key): ?array
    {
        foreach (self::for($user) as $group) {
            if ($group['key'] !== null && $group['key'] === $key) {
                return $group;
            }
        }

        return null;
    }
}
