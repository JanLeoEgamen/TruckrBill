<?php

namespace App\Models;

use App\Support\RuleViolation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Incidents reported on trips. Static query builder methods. A change of status goes through
// change(), which locks the incident and re-checks its status inside the transaction.
class Incident
{
    public const TYPES = [
        'accident' => 'Accident',
        'breakdown' => 'Truck breakdown',
        'delay' => 'Delay',
        'damaged' => 'Damaged goods',
        'missing' => 'Missing goods',
        'other' => 'Other',
    ];

    public const STATUSES = ['open' => 'Open', 'resolved' => 'Resolved'];

    // The trip statuses an incident can be reported in: the truck has been promised, is out, or is back.
    public const TRIP_STATUSES = ['confirmed', 'dispatched', 'closed'];

    // Filters of the list that are about the charges, not the report's own status. The work queue links to them.
    public const CHARGE_FILTERS = ['to_approve', 'contested', 'contestable'];

    public const PHOTOS_MAX = 5;

    protected static function query(): Builder
    {
        return DB::table('incidents')
            ->join('trips', 'trips.id', '=', 'incidents.trip_id')
            ->join('trucks', 'trucks.id', '=', 'incidents.truck_id')
            ->join('truckers', 'truckers.id', '=', 'incidents.trucker_id')
            ->leftJoin('stores', 'stores.id', '=', 'incidents.store_id')
            ->leftJoin('gl_accounts', 'gl_accounts.id', '=', 'incidents.gl_account_id')
            ->leftJoin('users as reporter', 'reporter.id', '=', 'incidents.reported_by')
            ->leftJoin('users as resolver', 'resolver.id', '=', 'incidents.resolved_by')
            ->select([
                'incidents.*', 'trucks.plate_number', 'truckers.company_name', 'stores.name as store_name',
                'gl_accounts.name as gl_account_name', 'gl_accounts.account_number as gl_account_number',
                'trips.trucker_id as trip_trucker_id', 'trips.status as trip_status', 'trips.bill_id as trip_bill_id',
                DB::raw(User::fullNameSql('reporter') . ' as reporter_name'),
                DB::raw(User::fullNameSql('resolver') . ' as resolver_name'),
            ]);
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('incidents.id', $id)->first();
    }

    // One page, newest first. $truckerId narrows to one company (a trucker account); null = everyone.
    public static function paginate(int|array|null $truckerId, array $filters): LengthAwarePaginator
    {
        return self::filtered(self::query(), $truckerId, $filters)
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => match ($status) {
                // Not statuses of the report: where its charges are (the work queue links here).
                'to_approve' => $q->whereExists(fn (Builder $any) => $any->from('bill_charges')->whereColumn('bill_charges.incident_id', 'incidents.id')->where('bill_charges.approval', 'proposed')),
                'contested' => $q->whereExists(fn (Builder $any) => $any->from('incident_contests')->whereColumn('incident_contests.incident_id', 'incidents.id')->where('incident_contests.status', 'open')),
                'contestable' => $q->whereExists(fn (Builder $any) => $any->from('bill_charges')->whereColumn('bill_charges.incident_id', 'incidents.id')->where('bill_charges.approval', 'approved')->whereNull('bill_charges.bill_id')->where('bill_charges.apply_after', '>', now()))
                    ->whereNotExists(fn (Builder $any) => $any->from('incident_contests')->whereColumn('incident_contests.incident_id', 'incidents.id')),
                default => $q->where('incidents.status', $status),
            })
            ->orderByDesc('incidents.happened_at')
            ->orderByDesc('incidents.id')
            ->paginate(20)
            ->withQueryString();
    }

    // status => how many match the other filters, for the numbers on the status chips.
    public static function countsByStatus(int|array|null $truckerId, array $filters): array
    {
        $query = DB::table('incidents')
            ->join('trucks', 'trucks.id', '=', 'incidents.truck_id')
            ->join('truckers', 'truckers.id', '=', 'incidents.trucker_id');

        return self::filtered($query, $truckerId, $filters)
            ->groupBy('incidents.status')
            ->selectRaw('incidents.status, count(*) as total')
            ->pluck('total', 'status')
            ->all();
    }

    private static function filtered(Builder $query, int|array|null $truckerId, array $filters): Builder
    {
        return $query
            ->when($truckerId !== null, fn (Builder $q) => \App\Support\CompanyScope::apply($q, 'incidents.trucker_id', $truckerId))
            ->when($filters['trucker'] ?? null, fn (Builder $q, $id) => $q->where('incidents.trucker_id', $id))
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('incidents.type', $type))
            ->when($filters['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('incidents.happened_at', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $q, $date) => $q->whereDate('incidents.happened_at', '<=', $date))
            ->when($filters['search'] ?? null, function (Builder $q, $search) {
                $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)) . '%';
                $q->where(fn (Builder $any) => $any
                    ->whereRaw("LOWER(trucks.plate_number) LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("LOWER(truckers.company_name) LIKE ? ESCAPE '!'", [$like]));
            });
    }

    // The incidents of one trip, for its page.
    public static function forTrip(int $tripId, int|array|null $truckerId): Collection
    {
        return self::query()
            ->where('incidents.trip_id', $tripId)
            ->when($truckerId !== null, fn (Builder $q) => \App\Support\CompanyScope::apply($q, 'incidents.trucker_id', $truckerId))
            ->orderByDesc('incidents.happened_at')
            ->get();
    }

    public static function photos(object $incident): array
    {
        return json_decode($incident->photos ?? '[]', true) ?: [];
    }

    public static function create(array $attributes): int
    {
        return (int) DB::table('incidents')->insertGetId($attributes + ['status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    }

    // Lock the incident, check it is still in $status, then write. Throws RuleViolation.
    public static function change(int $id, string $status, array $attributes): void
    {
        DB::transaction(function () use ($id, $status, $attributes) {
            $incident = DB::table('incidents')->where('id', $id)->lockForUpdate()->first();

            if (! $incident || $incident->status !== $status) {
                throw new RuleViolation('This incident has moved on. Reload the page to see where it is now.');
            }

            DB::table('incidents')->where('id', $id)->update($attributes + ['updated_at' => now()]);
        });
    }
}
