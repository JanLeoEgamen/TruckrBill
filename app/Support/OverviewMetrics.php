<?php

namespace App\Support;

use App\Models\Incident;
use App\Models\Masterlist;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// What a group overview page (OverviewController) shows besides its page cards, read from the pages in
// $links only:
//
//   figures  route => [['label', 'value', 'url'], ...]   the stat cards of a page (the url is the page, filtered
//                                                        where the number is a status)
//   summary  [['page', 'label', 'value', 'url'], ...]     stat cards of the group as a whole (Master Data: ten
//                                                        lists would be ten identical cards, so two totals)
//   charts   [['title', 'note', 'type' => rows|columns, 'bars' => [['label', 'value', 'url'?, 'share']]]]
//
// One query per table, and the charts reuse the counts the figures were made from (Master Data: ONE query
// for all its lists). Nothing is cached on purpose: it is a page about what is waiting NOW, and a number
// a minute old would mislead. A chart with nothing to show is left out.
//
// A trucker account only counts its own company, exactly as the lists do (`view trips` / `view bills` /
// `view incidents` mean every company). A page with no useful number (Upload Schedule, System
// Configuration, Crew Pay, which is a period) has no entry.
class OverviewMetrics
{
    // Trip statuses worth a stat card: what is still on its way.
    private const TRIPS = ['pending', 'confirmed', 'dispatched'];

    // A bill in none of these is still being worked on.
    private const FINISHED_BILLS = ['closed', 'returned', 'archived'];

    public static function for(User $user, array $links): array
    {
        $routes = array_column($links, 'route');
        $labels = array_column($links, 'label', 'route');
        $figures = [];
        $charts = [];

        if (in_array('trips.index', $routes, true)) {
            $counts = self::statusCounts('trips', $user->can('view trips') ? null : (int) ($user->trucker_id ?? 0));

            $figures['trips.index'] = array_map(fn (string $status) => ['label' => __(Trip::STATUSES[$status]), 'value' => (int) ($counts[$status] ?? 0), 'url' => route('trips.index', ['status' => $status])], self::TRIPS);
            $charts[] = self::rows(__('Trips by status'), '', self::byStatus($counts, Trip::STATUSES, 'trips.index'));
        }

        if (in_array('bills.index', $routes, true)) {
            $counts = self::statusCounts('bills', $user->can('view bills') ? null : (int) ($user->trucker_id ?? 0));
            $open = array_sum(array_diff_key($counts, array_flip(self::FINISHED_BILLS)));

            $figures['bills.index'] = [
                ['label' => __('In progress'), 'value' => (int) $open, 'url' => route('bills.index')],
                ['label' => __('Returned'), 'value' => (int) ($counts['returned'] ?? 0), 'url' => route('bills.index', ['status' => 'returned'])],
            ];
            $charts[] = self::rows(__('Bills by stage'), '', self::byStatus($counts, BillFlow::STATUSES, 'bills.index'));
        }

        if (in_array('incidents.index', $routes, true)) {
            $counts = self::statusCounts('incidents', $user->can('view incidents') ? null : (int) ($user->trucker_id ?? 0));

            $figures['incidents.index'] = [['label' => __(Incident::STATUSES['open']), 'value' => (int) ($counts['open'] ?? 0), 'url' => route('incidents.index', ['status' => 'open'])]];
        }

        [$summary, $moreCharts] = self::masterData($links, $labels);
        [$access, $accessCharts] = self::access($routes);

        return [
            'summary' => $summary,
            'figures' => $figures + $access,
            'charts' => array_values(array_filter(array_merge($charts, $moreCharts, $accessCharts))),
        ];
    }

    // Rows per status: one grouped query, the company's own when $truckerId is given.
    private static function statusCounts(string $table, ?int $truckerId): array
    {
        return DB::table($table)
            ->when($truckerId !== null, fn ($query) => $query->where('trucker_id', $truckerId))
            ->groupBy('status')
            ->selectRaw('status, count(*) as total')
            ->pluck('total', 'status')
            ->all();
    }

    // One bar for each status, in the order of the list of statuses, each leading to that status of the page.
    private static function byStatus(array $counts, array $statuses, string $route): array
    {
        $bars = [];

        foreach ($statuses as $status => $label) {
            $bars[] = ['label' => __($label), 'value' => (int) ($counts[$status] ?? 0), 'url' => route($route, ['status' => $status])];
        }

        return $bars;
    }

    // A chart of horizontal bars, longest bar = 100%. Null when every bar is empty.
    private static function rows(string $title, string $note, array $bars): ?array
    {
        return self::chart('rows', $title, $note, $bars);
    }

    private static function chart(string $type, string $title, string $note, array $bars): ?array
    {
        $max = max(array_column($bars, 'value') ?: [0]);

        if ($max === 0) {
            return null;
        }

        foreach ($bars as &$bar) {
            // A bar that has something is never invisible.
            $bar['share'] = $bar['value'] > 0 ? max(2, round($bar['value'] / $max * 100, 1)) : 0;
        }

        unset($bar);

        return ['type' => $type, 'title' => $title, 'note' => $note, 'bars' => $bars];
    }

    // How many records each Master Data list holds: the lists are sub selects of ONE query (a round trip
    // each would cost seconds against a remote database).
    private static function masterData(array $links, array $labels): array
    {
        $lists = [];

        foreach ($links as $link) {
            $slug = str_ends_with($link['route'], '.index') ? substr($link['route'], 0, -6) : null;

            if ($slug !== null && array_key_exists($slug, config('masterlists.types'))) {
                $lists[$link['route']] = $slug;
            }
        }

        if (! $lists) {
            return [[], []];
        }

        $query = DB::query();
        $aliases = [];

        foreach ($lists as $route => $slug) {
            $aliases[$route] = 'list_' . count($aliases);
            $query->selectSub(Masterlist::liveRows($slug)->selectRaw('count(*)'), $aliases[$route]);
        }

        $row = (array) $query->first();
        $bars = [];

        foreach ($aliases as $route => $alias) {
            $bars[] = ['label' => $labels[$route], 'value' => (int) ($row[$alias] ?? 0), 'url' => route($route)];
        }

        // An empty list is what to look at: the card leads to the first one.
        $empty = array_values(array_filter($bars, fn (array $bar) => $bar['value'] === 0));
        $summary = [
            ['page' => __('Master Data'), 'label' => __('Records in all lists'), 'value' => array_sum(array_column($bars, 'value')), 'url' => $bars[0]['url']],
            ['page' => __('Master Data'), 'label' => __('Empty lists'), 'value' => count($empty), 'url' => ($empty[0] ?? $bars[0])['url']],
        ];

        // The biggest list first: the chart answers "where is the data".
        usort($bars, fn (array $a, array $b) => $b['value'] <=> $a['value']);

        return [$summary, [self::rows(__('Records by list'), '', $bars)]];
    }

    // People, roles and tax codes in ONE query, then the audit trail by day and the people by role.
    private static function access(array $routes): array
    {
        $parts = [
            'users.index' => ['label' => 'Accounts', 'query' => fn () => DB::table('users')->whereNull('deleted_at')],
            'roles.index' => ['label' => 'Defined', 'query' => fn () => DB::table('roles')],
            'tax-codes.index' => ['label' => 'Codes', 'query' => fn () => DB::table('tax_codes')->whereNull('deleted_at')],
        ];

        $shown = array_intersect_key($parts, array_flip($routes));
        $figures = [];
        $charts = [];

        if ($shown) {
            $query = DB::query();
            $aliases = [];

            foreach ($shown as $route => $part) {
                $aliases[$route] = 'figure_' . count($aliases);
                $query->selectSub($part['query']()->selectRaw('count(*)'), $aliases[$route]);
            }

            $row = (array) $query->first();

            foreach ($shown as $route => $part) {
                $figures[$route] = [['label' => __($part['label']), 'value' => (int) ($row[$aliases[$route]] ?? 0), 'url' => route($route)]];
            }
        }

        if (in_array('audit-logs.index', $routes, true)) {
            // Today and the six days before it, the empty ones too: a quiet day is part of the picture.
            $first = Carbon::today()->subDays(6);
            $perDay = DB::table('audit_logs')
                ->where('created_at', '>=', $first)
                ->groupBy(DB::raw('DATE(created_at)'))
                ->selectRaw('DATE(created_at) as day, count(*) as total')
                ->pluck('total', 'day')
                ->all();

            $bars = [];

            for ($day = $first->copy(); $day->lte(Carbon::today()); $day->addDay()) {
                $bars[] = ['label' => $day->translatedFormat('D'), 'full' => $day->translatedFormat('D, M j'), 'value' => (int) ($perDay[$day->toDateString()] ?? 0)];
            }

            $figures['audit-logs.index'] = [['label' => __('Last 7 days'), 'value' => array_sum(array_column($bars, 'value')), 'url' => route('audit-logs.index')]];
            $charts[] = self::chart('columns', __('Activity, last 7 days'), __('Entries in the audit trail for each day.'), $bars);
        }

        if (in_array('users.index', $routes, true)) {
            $bars = DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->join('users', fn ($join) => $join->on('users.id', '=', 'model_has_roles.model_id')->whereNull('users.deleted_at'))
                ->where('model_has_roles.model_type', User::class)
                ->groupBy('roles.id', 'roles.name')
                ->orderByRaw('count(*) desc')
                ->orderBy('roles.name')
                ->selectRaw('roles.name as label, count(*) as value')
                ->get()
                ->map(fn ($role) => ['label' => $role->label, 'value' => (int) $role->value, 'url' => route('users.index')])
                ->all();

            $charts[] = self::rows(__('People by role'), '', $bars);
        }

        return [$figures, $charts];
    }
}
