<?php

namespace App\Models;

use App\Support\RuleViolation;
use Illuminate\Support\Facades\DB;

// The company's dispute of an incident report filed against it. One per incident (a unique key), filed after the
// report is approved and inside the time to contest it. It is decided by Logistics' validation of the report
// (`Incident::validate`: validating denies the contest, withdrawing the report accepts it). Static query builder methods;
// the write locks and re-checks inside the transaction.
class IncidentContest
{
    public const STATUSES = ['open' => 'Contested', 'accepted' => 'Contest accepted', 'denied' => 'Contest denied'];

    public static function forIncident(int $incidentId): ?object
    {
        return DB::table('incident_contests')
            ->leftJoin('users as filer', 'filer.id', '=', 'incident_contests.filed_by')
            ->leftJoin('users as decider', 'decider.id', '=', 'incident_contests.decided_by')
            ->where('incident_contests.incident_id', $incidentId)
            ->first(['incident_contests.*',
                DB::raw(User::fullNameSql('filer') . ' as filer_name'),
                DB::raw(User::fullNameSql('decider') . ' as decider_name')]);
    }

    public static function photos(object $contest): array
    {
        return json_decode($contest->photos ?? '[]', true) ?: [];
    }

    // File the contest of the REPORT. Throws RuleViolation (once only, and only inside the time the company has).
    public static function file(int $incidentId, int $userId, string $reason, array $photos): void
    {
        DB::transaction(function () use ($incidentId, $userId, $reason, $photos) {
            // The incident's row is the lock: two clicks cannot both pass the checks below.
            $incident = DB::table('incidents')->where('id', $incidentId)->lockForUpdate()->first();

            if (DB::table('incident_contests')->where('incident_id', $incidentId)->exists()) {
                throw new RuleViolation('This incident was already contested. There is one contest for each incident.');
            }

            if (! $incident || ! Incident::contestable($incident)) {
                throw new RuleViolation('There is nothing to contest: the report is not approved, or the time to contest it is over.');
            }

            DB::table('incident_contests')->insert([
                'incident_id' => $incidentId, 'filed_by' => $userId, 'reason' => $reason,
                'photos' => $photos ? json_encode($photos) : null, 'status' => 'open',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }
}
