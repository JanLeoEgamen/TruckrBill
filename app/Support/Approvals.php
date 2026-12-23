<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

// The approval matrix: for each approval of the app, the NAMED PEOPLE who give it (table approval_assignments, edited on
// the Approval matrix page). Two keys, both needed (a Super Admin passes without them, the admin override):
//
//   1. ELIGIBILITY, a permission of a role (or given straight to a person): "<level> approvals", e.g. "bill-first approvals",
//      together with the permission to see what is approved ("view bills", "view incidents", "view adjustments").
//      It says this person MAY be an approver. Take the permission away and they stop approving at once.
//   2. ASSIGNMENT, a line of the matrix: this person IS an approver of this level. Only an eligible person can be picked.
//
// Each level is also a Gate ability under the old name ("approve-first bills", ...), answered by both keys, so
// `$user->can(...)`, `@can`, `canAny` and the `can:` middleware read it as before. The ability names are NOT permission
// names (a permission with the same name would let spatie answer the Gate by itself and skip the matrix): never
// `givePermissionTo('approve-first bills')`, give `permissionOf($level)`. To find the people use holders() (the
// effective list), not `User::permission()`.
//
// The rule that a person cannot approve what they made themselves is NOT here: for an incident report it is
// Incident::decide / validate, for a bill it is blockedOnBill().
class Approvals
{
    // level => the Gate ability it answers, the flow it belongs to and what it is. The order is the order of the page.
    public const LEVELS = [
        'bill_first' => ['ability' => 'approve-first bills', 'flow' => 'Bills', 'label' => '1st approval of a bill', 'about' => 'Checks each trip and its rate. The bill then goes to the 2nd approval.'],
        'bill_final' => ['ability' => 'approve-final bills', 'flow' => 'Bills', 'label' => '2nd approval of a bill', 'about' => 'Checks the total. The bill then goes to Finance to be checked.'],
        'bill_check' => ['ability' => 'check bills', 'flow' => 'Bills', 'label' => 'Check of a bill', 'about' => 'Checks the approved bill. The trucker is then asked for the sales invoice. (The BOS file, the RFP number and the release stay with whoever has Process bills.)'],
        'incident_approve' => ['ability' => 'approve incidents', 'flow' => 'Incident reports', 'label' => 'Approve an incident report', 'about' => 'Approves or turns down a report the depot filed, never the person who filed it. Approving tells the company, which can then contest it.'],
        'incident_validate' => ['ability' => 'validate incidents', 'flow' => 'Incident reports', 'label' => 'Validate an incident report', 'about' => 'Weighs the depot report and the company contest: validates it or withdraws it. Never the person who filed it.'],
        'incident_charge' => ['ability' => 'charge incidents', 'flow' => 'Incident reports', 'label' => 'Charge an incident report', 'about' => 'Adds the bill charges of a validated report. A validated report stays on this list until a charge is entered.'],
        'adjustment_first' => ['ability' => 'approve-first adjustments', 'flow' => 'Billing adjustments', 'label' => 'Approver 01 of a billing adjustment', 'about' => 'Reviews the request of a trucker for a positive or negative adjustment. If it stands, it goes to Approver 02.'],
        'adjustment_final' => ['ability' => 'approve-final adjustments', 'flow' => 'Billing adjustments', 'label' => 'Approver 02 of a billing adjustment', 'about' => 'Sets the final amount (it may differ from the one requested) or turns the request down. The approved amount goes on the next bill of the trucker.'],
    ];

    // The permission to see what a flow approves: an approver needs it as well as the approval permission.
    public const FLOW_REQUIRES = ['Bills' => 'view bills', 'Incident reports' => 'view incidents', 'Billing adjustments' => 'view adjustments'];

    // The bill pages these levels act on, by the status of the bill. An edit of the bill by a person (below) keeps that person
    // from giving these approvals on it.
    public const BILL_LEVEL_BY_STATUS = ['for_logistics' => 'bill_first', 'for_manager' => 'bill_final', 'for_check' => 'bill_check'];

    // What counts as editing a bill (the `action` of bill_events). A charge is not here: charges are added in any status
    // without a new approval, and a manager who charged an incident report must still approve the bill it lands on.
    public const BILL_EDITS = ['Rate changed', 'Rate request kept', 'Trip removed', 'Adjustment set', 'Resubmit'];

    /* -------- Who -------- */

    public static function abilities(): array
    {
        return array_column(self::LEVELS, 'ability');
    }

    // The level an ability name stands for; null = not an approval.
    public static function levelOf(string $ability): ?string
    {
        foreach (self::LEVELS as $level => $definition) {
            if ($definition['ability'] === $ability) {
                return $level;
            }
        }

        return null;
    }

    // Registered once at boot (AppServiceProvider).
    public static function register(): void
    {
        foreach (self::LEVELS as $level => $definition) {
            Gate::define($definition['ability'], fn (User $user) => self::holds($user, $level));
        }
    }

    // The permission that makes a person ELIGIBLE for a level: 'bill_first' => 'bill-first approvals'.
    public static function permissionOf(string $level): string
    {
        return str_replace('_', '-', $level) . ' approvals';
    }

    // The permission to see what the level's flow approves.
    public static function requires(string $level): string
    {
        return self::FLOW_REQUIRES[self::LEVELS[$level]['flow']];
    }

    // May this person give this approval? A Super Admin, or on the list AND still eligible.
    public static function holds(User $user, string $level): bool
    {
        return $user->hasRole(Role::SUPER_ADMIN) || in_array((int) $user->id, self::effective()[$level] ?? [], true);
    }

    // level => [user id, ...] picked in the matrix and with an account (eligible or not: the page shows who lost the permission).
    public static function assigned(): array
    {
        return TableCache::remember(['approval_assignments', 'users'], 'approvals.assigned', function () {
            return DB::table('approval_assignments')
                ->join('users', 'users.id', '=', 'approval_assignments.user_id')
                ->whereNull('users.deleted_at')
                ->orderBy('approval_assignments.id')
                ->get(['approval_assignments.level', 'approval_assignments.user_id'])
                ->groupBy('level')
                ->map(fn ($rows) => $rows->pluck('user_id')->map(fn ($id) => (int) $id)->all())
                ->all();
        });
    }

    // level => [user id, ...] of the staff who may be picked: they hold the level's permission and the one to see its flow
    // (by a role or straight), and are not a trucker company account or a deleted one.
    public static function eligible(): array
    {
        return TableCache::remember(['permissions', 'role_has_permissions', 'model_has_roles', 'model_has_permissions', 'users'], 'approvals.eligible', function () {
            $names = [];

            foreach (array_keys(self::LEVELS) as $level) {
                $names[] = self::permissionOf($level);
                $names[] = self::requires($level);
            }

            $ids = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', array_unique($names))->pluck('id', 'name');
            $users = User::class;
            $byRole = DB::table('role_has_permissions')
                ->join('model_has_roles', 'model_has_roles.role_id', '=', 'role_has_permissions.role_id')
                ->where('model_has_roles.model_type', $users)->whereIn('role_has_permissions.permission_id', $ids->values())
                ->get(['role_has_permissions.permission_id', 'model_has_roles.model_id']);
            $direct = DB::table('model_has_permissions')->where('model_type', $users)->whereIn('permission_id', $ids->values())->get(['permission_id', 'model_id']);

            $holding = [];

            foreach ($byRole->concat($direct) as $row) {
                $holding[(int) $row->permission_id][(int) $row->model_id] = true;
            }

            $staff = DB::table('users')->whereNull('deleted_at')->whereNull('trucker_id')->pluck('id')->flip();
            $eligible = [];

            foreach (array_keys(self::LEVELS) as $level) {
                $have = $holding[$ids[self::permissionOf($level)] ?? 0] ?? [];
                $see = $holding[$ids[self::requires($level)] ?? 0] ?? [];
                $eligible[$level] = array_values(array_filter(array_keys(array_intersect_key($have, $see)), fn ($id) => $staff->has($id)));
            }

            return $eligible;
        });
    }

    // level => [user id, ...] who give it now: picked AND still eligible. This is the list that acts and is told.
    public static function effective(): array
    {
        $eligible = self::eligible();

        return array_map(fn (string $level) => array_values(array_intersect(self::assigned()[$level] ?? [], $eligible[$level] ?? [])), array_combine(array_keys(self::LEVELS), array_keys(self::LEVELS)));
    }

    // The people to tell when something waits for this ability (Notifier). Not the Super Admin override.
    public static function holders(string $ability): array
    {
        $level = self::levelOf($ability);

        return $level === null ? [] : (self::effective()[$level] ?? []);
    }
    /* -------- Writing -------- */

    // Make $userIds the whole list of a level. Only eligible accounts are kept (see eligible()).
    public static function set(string $level, array $userIds, int $actorId): void
    {
        abort_unless(isset(self::LEVELS[$level]), 404);

        $wanted = array_values(array_intersect(array_map('intval', $userIds), self::eligible()[$level] ?? []));

        DB::transaction(function () use ($level, $wanted, $actorId) {
            $have = DB::table('approval_assignments')->where('level', $level)->lockForUpdate()->pluck('user_id')->map(fn ($id) => (int) $id)->all();

            $remove = array_diff($have, $wanted);
            $remove && DB::table('approval_assignments')->where('level', $level)->whereIn('user_id', $remove)->delete();

            $add = array_values(array_diff($wanted, $have));
            $add && DB::table('approval_assignments')->insert(array_map(
                fn ($id) => ['level' => $level, 'user_id' => $id, 'created_by' => $actorId, 'created_at' => now()],
                $add
            ));
        });
    }

    // Name and email of the staff accounts, by id (for the page). A trucker company account never approves for us.
    public static function people(): array
    {
        return TableCache::remember(['users'], 'approvals.people', fn () => DB::table('users')
            ->whereNull('deleted_at')->whereNull('trucker_id')
            ->orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'email'])
            ->mapWithKeys(fn ($u) => [(int) $u->id => ['id' => (int) $u->id, 'name' => trim($u->first_name . ' ' . $u->last_name), 'email' => $u->email]])
            ->all());
    }

    // The people picked on each level, for the page: level => [id, ...] (eligible or not).
    public static function matrix(): array
    {
        $assigned = self::assigned();

        return array_map(fn ($level) => $assigned[$level] ?? [], array_combine(array_keys(self::LEVELS), array_keys(self::LEVELS)));
    }

    // The levels nobody gives now (nobody picked, or the picked lost the permission): only a Super Admin can give them.
    public static function emptyLevels(): array
    {
        return array_values(array_filter(array_keys(self::LEVELS), fn (string $level) => (self::effective()[$level] ?? []) === []));
    }

    /* -------- The rule that nobody approves their own work -------- */

    // Has this person edited the bill? Their rate changes, trips taken off, adjustment or resubmission are in its history.
    public static function editedBill(int $billId, int $userId): bool
    {
        return DB::table('bill_events')->where('bill_id', $billId)->where('user_id', $userId)->whereIn('action', self::BILL_EDITS)->exists();
    }

    // Of these bills, the ones this person changed (so may not approve): one query for a whole list.
    public static function editedBillIds(int $userId, array $billIds): array
    {
        if ($billIds === []) {
            return [];
        }

        return DB::table('bill_events')->where('user_id', $userId)->whereIn('bill_id', $billIds)->whereIn('action', self::BILL_EDITS)
            ->distinct()->pluck('bill_id')->map(fn ($id) => (int) $id)->all();
    }

    // Why this person may not give the approval a step stands for on this bill; null = they may. The three approvals of a
    // bill and a disapproval at one of those stages are refused to whoever edited it.
    public static function blockedOnBill(object $bill, int $userId, string $step): ?string
    {
        $isApproval = in_array($step, ['approve', 'final-approve', 'check'], true)
            || ($step === 'disapprove' && isset(self::BILL_LEVEL_BY_STATUS[$bill->status]));

        if (! $isApproval || ! self::editedBill((int) $bill->id, $userId)) {
            return null;
        }

        return 'You changed this bill (a rate, its trips or its adjustment, or you sent it again), so someone else has to approve it.';
    }
}
