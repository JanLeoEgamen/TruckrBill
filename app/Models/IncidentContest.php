<?php

namespace App\Models;

use App\Support\RuleViolation;
use Illuminate\Support\Facades\DB;

// The company's dispute of the charges put on it by an incident report. One per incident (a unique key),
// filed while the charges are approved but not yet on a bill, decided once by someone who holds
// `approve incident charges`. Static query builder methods; both writes lock and re-check inside the transaction.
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

    // File the contest. Throws RuleViolation (once only, and only while the charges can still be held back).
    public static function file(int $incidentId, int $userId, string $reason, array $photos): void
    {
        DB::transaction(function () use ($incidentId, $userId, $reason, $photos) {
            // The incident's row is the lock: two clicks cannot both pass the checks below.
            DB::table('incidents')->where('id', $incidentId)->lockForUpdate()->first();

            if (DB::table('incident_contests')->where('incident_id', $incidentId)->exists()) {
                throw new RuleViolation('This incident was already contested. There is one contest for each incident.');
            }

            if (! Bill::contestWindowOpen($incidentId)) {
                throw new RuleViolation('There is nothing to contest: the charges are not approved yet, or the time to contest them is over.');
            }

            DB::table('incident_contests')->insert([
                'incident_id' => $incidentId, 'filed_by' => $userId, 'reason' => $reason,
                'photos' => $photos ? json_encode($photos) : null, 'status' => 'open',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    // Accept the contest (the charges are turned down) or deny it (they may go on). Whoever proposed one of the charges
    // cannot decide. Returns the charges it was about. Throws RuleViolation.
    public static function decide(int $incidentId, bool $accept, int $userId, string $note): \Illuminate\Support\Collection
    {
        return DB::transaction(function () use ($incidentId, $accept, $userId, $note) {
            $contest = DB::table('incident_contests')->where('incident_id', $incidentId)->lockForUpdate()->first();

            if (! $contest || $contest->status !== 'open') {
                throw new RuleViolation('This contest was already decided. Reload the page to see the outcome.');
            }

            $held = DB::table('bill_charges')->where('incident_id', $incidentId)->where('approval', 'approved')->whereNull('bill_id')->orderBy('id')->lockForUpdate()->get();

            if ($held->contains(fn (object $charge) => (int) $charge->user_id === $userId) || (int) $contest->filed_by === $userId) {
                throw new RuleViolation('You proposed one of these charges, so someone else has to decide on the contest.');
            }

            // Denied: the wait is over now, the charges go on. Accepted: they never will.
            DB::table('bill_charges')->whereIn('id', $held->pluck('id')->all())->update($accept
                ? ['approval' => 'rejected', 'reject_reason' => mb_substr('Contested by the company: ' . $note, 0, 500)]
                : ['apply_after' => now()]);

            DB::table('incident_contests')->where('id', $contest->id)->update([
                'status' => $accept ? 'accepted' : 'denied', 'decided_by' => $userId, 'decided_at' => now(),
                'decision_note' => $note, 'updated_at' => now(),
            ]);

            return $held;
        });
    }
}
