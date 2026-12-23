<?php

namespace App\Models;

use App\Support\RuleViolation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;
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

    // pending -> open (approved) | rejected; open <-> resolved; open -> withdrawn when the company's contest is accepted.
    public const STATUSES = [
        'pending' => 'Awaiting approval', 'open' => 'Open', 'resolved' => 'Resolved',
        'rejected' => 'Turned down', 'withdrawn' => 'Withdrawn',
    ];

    // What the company never sees: a report nobody approved yet, or one that was turned down, is staff's business.
    public const HIDDEN_FROM_COMPANY = ['pending', 'rejected'];

    // The statuses of an APPROVED report (by the depot head). Its bill charges can be added only once Logistics also
    // VALIDATED it (`validated_at`), and put on a bill once the company's time to contest is over.
    public const APPROVED = ['open', 'resolved'];

    // The trip statuses an incident can be reported in: from dispatch onwards, the truck is out or is back (decided 2026-12-23).
    public const TRIP_STATUSES = ['dispatched', 'closed'];

    // Filters of the list that are not a status of the report but where it is in the flow. The work queue links to them:
    // `to_validate` (Logistics' turn), `to_charge` (a manager's turn), `contestable` (the company's turn).
    public const FLOW_FILTERS = ['to_validate', 'to_charge', 'contestable'];

    public const PHOTOS_MAX = 5;

    // Files Logistics attaches to an approved report (photos or PDFs), all together.
    public const FILES_MAX = 10;

    protected static function query(): Builder
    {
        return DB::table('incidents')
            ->join('trips', 'trips.id', '=', 'incidents.trip_id')
            ->join('trucks', 'trucks.id', '=', 'incidents.truck_id')
            ->join('truckers', 'truckers.id', '=', 'incidents.trucker_id')
            ->leftJoin('stores', 'stores.id', '=', 'incidents.store_id')
            ->leftJoin('users as reporter', 'reporter.id', '=', 'incidents.reported_by')
            ->leftJoin('users as resolver', 'resolver.id', '=', 'incidents.resolved_by')
            ->leftJoin('users as validator', 'validator.id', '=', 'incidents.validated_by')
            ->select([
                'incidents.*', 'trucks.plate_number', 'truckers.company_name', 'stores.name as store_name',
                'trips.trucker_id as trip_trucker_id', 'trips.status as trip_status', 'trips.bill_id as trip_bill_id',
                DB::raw(User::fullNameSql('reporter') . ' as reporter_name'),
                DB::raw(User::fullNameSql('resolver') . ' as resolver_name'),
                DB::raw(User::fullNameSql('validator') . ' as validator_name'),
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
                // Not statuses of the report: whose turn it is (the work queue links here).
                'to_validate' => self::toValidate($q),
                'to_charge' => $q->whereIn('incidents.status', self::APPROVED)->whereNotNull('incidents.validated_at')->whereNull('incidents.charged_at'),
                'contestable' => $q->whereIn('incidents.status', self::APPROVED)->whereNull('incidents.validated_at')->where('incidents.contest_until', '>', now())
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
            ->when($truckerId !== null, fn (Builder $q) => \App\Support\CompanyScope::apply($q, 'incidents.trucker_id', $truckerId)->whereNotIn('incidents.status', self::HIDDEN_FROM_COMPANY))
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
            ->when($truckerId !== null, fn (Builder $q) => \App\Support\CompanyScope::apply($q, 'incidents.trucker_id', $truckerId)->whereNotIn('incidents.status', self::HIDDEN_FROM_COMPANY))
            ->orderByDesc('incidents.happened_at')
            ->get();
    }

    public static function photos(object $incident): array
    {
        return json_decode($incident->photos ?? '[]', true) ?: [];
    }

    // A new report is PENDING: nobody but staff sees it until a manager approves it.
    // The files Logistics attached: a list of ['path' => ..., 'name' => ...].
    public static function files(object $incident): array
    {
        return json_decode($incident->files ?? '[]', true) ?: [];
    }

    // The existing files plus the new ones (each ['path', 'name']); refuses more than FILES_MAX in all. Throws RuleViolation.
    private static function withFiles(object $incident, array $new): string
    {
        $all = array_merge(self::files($incident), $new);

        if (count($all) > self::FILES_MAX) {
            throw new RuleViolation('A report takes up to ' . self::FILES_MAX . ' attached files. This one has ' . count(self::files($incident)) . '.');
        }

        return json_encode(array_values($all));
    }

    // Logistics attaches files to an approved report that was not withdrawn. Locked, so two uploads cannot pass the limit together.
    public static function attachFiles(int $id, array $files): void
    {
        DB::transaction(function () use ($id, $files) {
            $incident = DB::table('incidents')->where('id', $id)->lockForUpdate()->first();

            if (! $incident || ! in_array($incident->status, self::APPROVED, true)) {
                throw new RuleViolation('Files can be attached to an approved report. Reload the page to see where it is now.');
            }

            DB::table('incidents')->where('id', $id)->update(['files' => self::withFiles($incident, $files), 'updated_at' => now()]);
        });
    }

    public static function create(array $attributes): int
    {
        return (int) DB::table('incidents')->insertGetId($attributes + ['status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
    }

    // Approved, not validated yet, and ready for Logistics: the company contested it, or its time to contest is over.
    public static function toValidate(Builder $query): Builder
    {
        return $query->whereIn('incidents.status', self::APPROVED)->whereNull('incidents.validated_at')
            ->where(fn (Builder $ready) => $ready
                ->whereNull('incidents.contest_until')->orWhere('incidents.contest_until', '<=', now())
                ->orWhereExists(fn (Builder $any) => $any->from('incident_contests')->whereColumn('incident_contests.incident_id', 'incidents.id')->where('incident_contests.status', 'open')));
    }

    // Can the company still contest this report? Approved, not validated, inside its window, and not contested yet.
    public static function contestable(object $incident): bool
    {
        return in_array($incident->status, self::APPROVED, true) && $incident->validated_at === null
            && $incident->contest_until !== null && $incident->contest_until > now()->toDateTimeString()
            && ! DB::table('incident_contests')->where('incident_id', $incident->id)->exists();
    }

    // Has Logistics validated it? Only then can a manager add bill charges.
    public static function validated(object $incident): bool
    {
        return in_array($incident->status, self::APPROVED, true) && $incident->validated_at !== null;
    }

    // Approve or turn down a PENDING report. Whoever filed it cannot decide on it. An approval opens the company's
    // time to contest ($days, 0 = none). Returns the report as it was. Throws RuleViolation.
    public static function decide(int $id, bool $approve, int $userId, ?string $reason, int $days): object
    {
        return DB::transaction(function () use ($id, $approve, $userId, $reason, $days) {
            $incident = DB::table('incidents')->where('id', $id)->lockForUpdate()->first();

            if (! $incident || $incident->status !== 'pending') {
                throw new RuleViolation('This report was already decided. Reload the page to see where it is now.');
            }

            if ((int) $incident->reported_by === $userId) {
                throw new RuleViolation('You filed this report, so someone else has to approve it.');
            }

            $now = now();

            DB::table('incidents')->where('id', $id)->update($approve
                ? ['status' => 'open', 'approved_by' => $userId, 'approved_at' => $now, 'contest_until' => $days > 0 ? $now->copy()->addDays($days) : null, 'updated_at' => $now]
                : ['status' => 'rejected', 'approved_by' => $userId, 'approved_at' => $now, 'reject_reason' => $reason, 'updated_at' => $now]);

            return $incident;
        });
    }

    // Logistics' decision on an APPROVED report, weighing the depot's report and the company's contest (if any).
    // $uphold = true validates it (an open contest is denied); false withdraws it (an open contest is accepted, and the
    // report never reaches a bill). It cannot be decided while the company can still contest it. Whoever filed the report
    // cannot decide. Returns the report as it was. Throws RuleViolation.
    public static function validate(int $id, bool $uphold, int $userId, ?string $note, array $files = []): object
    {
        return DB::transaction(function () use ($id, $uphold, $userId, $note, $files) {
            $incident = DB::table('incidents')->where('id', $id)->lockForUpdate()->first();
            $contest = DB::table('incident_contests')->where('incident_id', $id)->lockForUpdate()->first();

            if (! $incident || ! in_array($incident->status, self::APPROVED, true) || $incident->validated_at !== null) {
                throw new RuleViolation('This report was already decided, or it is not approved. Reload the page to see where it is now.');
            }

            if ((int) $incident->reported_by === $userId) {
                throw new RuleViolation('You filed this report, so someone else has to validate it.');
            }

            $contested = $contest && $contest->status === 'open';

            if (! $contested && $incident->contest_until !== null && $incident->contest_until > now()->toDateTimeString()) {
                throw new RuleViolation('The company can still contest this report until ' . Carbon::parse($incident->contest_until)->format('M j, g:i A') . '. Validate it after that.');
            }

            $extra = $files ? ['files' => self::withFiles($incident, $files)] : [];
            $now = now();

            if ($contested) {
                DB::table('incident_contests')->where('id', $contest->id)->update([
                    'status' => $uphold ? 'denied' : 'accepted', 'decided_by' => $userId, 'decided_at' => $now,
                    'decision_note' => $note, 'updated_at' => $now,
                ]);
            }

            if ($uphold) {
                DB::table('incidents')->where('id', $id)->update(['validated_by' => $userId, 'validated_at' => $now, 'validation_note' => $note, 'contest_until' => $now, 'updated_at' => $now] + $extra);
            } else {
                // No charge was possible before validation, so there is nothing to take off a bill.
                DB::table('incidents')->where('id', $id)->update(['status' => 'withdrawn', 'validated_by' => $userId, 'validated_at' => $now, 'validation_note' => $note, 'updated_at' => $now] + $extra);
            }

            return $incident;
        });
    }

    // A manager has charged a validated report: set when its first charge is added.
    public static function markCharged(int $id, int $userId): void
    {
        DB::table('incidents')->where('id', $id)->whereNull('charged_at')->update(['charged_by' => $userId, 'charged_at' => now(), 'updated_at' => now()]);
    }

    // The last charge of a report was removed: it is the manager's to charge again.
    public static function markUncharged(int $id): void
    {
        DB::table('incidents')->where('id', $id)->update(['charged_by' => null, 'charged_at' => null, 'updated_at' => now()]);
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
