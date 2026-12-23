<?php

namespace App\Models;

use App\Support\CompanyScope;
use App\Support\RuleViolation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// A trucker's request to add or take off an amount on its NEXT bill because of an earlier bill or trip. Static query builder
// methods. It goes for_first (Approver 01) -> for_final (Approver 02, who sets the final amount) -> approved | rejected. An
// approved one becomes a bill charge with no bill yet (bill_charges.adjustment_id), which the weekly run puts on a bill of the
// trucker (Bill::takeAdjustmentCharges): once, because a charge is on one bill and a request makes one charge. Every change
// of status locks the row and re-checks it inside the transaction.
class BillingAdjustment
{
    public const TYPES = ['positive' => 'Add to the next bill', 'negative' => 'Take off the next bill'];

    public const STATUSES = ['for_first' => 'For Approver 01', 'for_final' => 'For Approver 02', 'approved' => 'Approved', 'rejected' => 'Turned down'];

    // The statuses where a person still has to answer.
    public const OPEN = ['for_first', 'for_final'];

    public const EXPLANATION_MAX = 2000;

    protected static function query(): Builder
    {
        return DB::table('billing_adjustments')
            ->join('truckers', 'truckers.id', '=', 'billing_adjustments.trucker_id')
            ->join('bills', 'bills.id', '=', 'billing_adjustments.bill_id')
            ->leftJoin('trips', 'trips.id', '=', 'billing_adjustments.trip_id')
            ->leftJoin('users as requester', 'requester.id', '=', 'billing_adjustments.requested_by')
            ->leftJoin('users as first_approver', 'first_approver.id', '=', 'billing_adjustments.first_by')
            ->leftJoin('users as final_approver', 'final_approver.id', '=', 'billing_adjustments.final_by')
            ->select([
                'billing_adjustments.*', 'truckers.company_name', 'bills.number as bill_number', 'bills.charging_company as bill_company',
                'trips.delivery_date as trip_date',
                DB::raw(User::fullNameSql('requester') . ' as requester_name'),
                DB::raw(User::fullNameSql('first_approver') . ' as first_name_of'),
                DB::raw(User::fullNameSql('final_approver') . ' as final_name_of'),
            ]);
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('billing_adjustments.id', $id)->first();
    }

    // What the request asks for, with its sign: above zero adds to the bill, below zero takes off.
    public static function signed(string $type, float|string $amount): float
    {
        return round($type === 'negative' ? -abs((float) $amount) : abs((float) $amount), 2);
    }

    // One page, newest first. $truckerId narrows to one company (a trucker account); null = everyone.
    public static function paginate(int|array|null $truckerId, array $filters): LengthAwarePaginator
    {
        return self::filtered(self::query(), $truckerId, $filters)
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('billing_adjustments.status', $status))
            ->orderByDesc('billing_adjustments.id')
            ->paginate(20)
            ->withQueryString();
    }

    // status => how many match the other filters, for the numbers on the status chips.
    public static function countsByStatus(int|array|null $truckerId, array $filters): array
    {
        $query = DB::table('billing_adjustments')
            ->join('truckers', 'truckers.id', '=', 'billing_adjustments.trucker_id')
            ->join('bills', 'bills.id', '=', 'billing_adjustments.bill_id');

        return self::filtered($query, $truckerId, $filters)
            ->groupBy('billing_adjustments.status')
            ->selectRaw('billing_adjustments.status, count(*) as total')
            ->pluck('total', 'status')
            ->all();
    }

    private static function filtered(Builder $query, int|array|null $truckerId, array $filters): Builder
    {
        return $query
            ->when($truckerId !== null, fn (Builder $q) => CompanyScope::apply($q, 'billing_adjustments.trucker_id', $truckerId))
            ->when($filters['trucker'] ?? null, fn (Builder $q, $id) => $q->where('billing_adjustments.trucker_id', $id))
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('billing_adjustments.type', $type))
            ->when($filters['search'] ?? null, function (Builder $q, $search) {
                $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)) . '%';
                $q->where(fn (Builder $any) => $any
                    ->whereRaw("LOWER(bills.number) LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("LOWER(truckers.company_name) LIKE ? ESCAPE '!'", [$like]));
            });
    }

    // The bills a company may ask an adjustment on: its own, as far back as there are any, except a disapproved one (archived).
    public static function billOptions(int|array $truckerId): Collection
    {
        return CompanyScope::apply(DB::table('bills'), 'bills.trucker_id', $truckerId)
            ->where('bills.status', '!=', 'archived')
            ->orderByDesc('bills.id')
            ->limit(100)
            ->get(['bills.id', 'bills.number', 'bills.period_start', 'bills.period_end', 'bills.charging_company', 'bills.trucker_id']);
    }

    // The trips on these bills (one read), to point the request at one of them (optional).
    public static function tripsOfBills(array $billIds): Collection
    {
        return DB::table('trips')
            ->join('trucks', 'trucks.id', '=', 'trips.truck_id')
            ->whereIn('trips.bill_id', $billIds)
            ->orderBy('trips.delivery_date')->orderBy('trips.id')
            ->get(['trips.id', 'trips.bill_id', 'trips.delivery_date', 'trucks.plate_number']);
    }

    // The requests that point at one bill, for its page (a company only its own: the caller passes the scope).
    public static function forBill(int $billId, int|array|null $truckerId): Collection
    {
        return DB::table('billing_adjustments')
            ->where('bill_id', $billId)
            ->when($truckerId !== null, fn (Builder $q) => CompanyScope::apply($q, 'trucker_id', $truckerId))
            ->orderByDesc('id')
            ->get(['id', 'type', 'requested_amount', 'final_amount', 'status']);
    }

    // The charge an approved request became: with the bill it is on (null bill = it waits for the next run). The copy that a
    // disapproved bill keeps is not the live one, so a charge on an archived bill is left out.
    public static function charge(int $id): ?object
    {
        return DB::table('bill_charges')
            ->leftJoin('bills', 'bills.id', '=', 'bill_charges.bill_id')
            ->where('bill_charges.adjustment_id', $id)
            ->where(fn (Builder $q) => $q->whereNull('bills.id')->orWhere('bills.status', '!=', 'archived'))
            ->orderByDesc('bill_charges.id')
            ->first(['bill_charges.*', 'bills.number as bill_number']);
    }

    // File a request. The bill must be the company's own and not disapproved, and the trip (if any) on that bill; checked
    // under the bill's lock so a disapproval cannot slip in. Returns the new id. Throws RuleViolation.
    public static function create(int|array $scope, array $input, int $userId): int
    {
        return DB::transaction(function () use ($scope, $input, $userId) {
            $bill = DB::table('bills')->where('id', $input['bill_id'])->lockForUpdate()->first();

            if (! $bill || $bill->status === 'archived' || ! CompanyScope::allows($scope, (int) $bill->trucker_id)) {
                throw new RuleViolation('Pick one of your bills. A disapproved bill cannot take a request.');
            }

            $tripId = $input['trip_id'] ?? null;

            if ($tripId && ! DB::table('trips')->where('id', $tripId)->where('bill_id', $bill->id)->exists()) {
                throw new RuleViolation('That trip is not on bill ' . $bill->number . '. Pick a trip of the bill, or none.');
            }

            return (int) DB::table('billing_adjustments')->insertGetId([
                'trucker_id' => $bill->trucker_id, 'bill_id' => $bill->id, 'trip_id' => $tripId ?: null,
                'type' => $input['type'], 'requested_amount' => round(abs((float) $input['amount']), 2),
                'explanation' => $input['explanation'], 'status' => 'for_first', 'requested_by' => $userId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    // Approver 01: let it go on to Approver 02, or turn it down (with a note). Returns the request as it was. Throws RuleViolation.
    public static function decideFirst(int $id, bool $approve, int $userId, ?string $note): object
    {
        return DB::transaction(function () use ($id, $approve, $userId, $note) {
            $row = DB::table('billing_adjustments')->where('id', $id)->lockForUpdate()->first();

            if (! $row || $row->status !== 'for_first') {
                throw new RuleViolation('This request has moved on. Reload the page to see where it is now.');
            }

            DB::table('billing_adjustments')->where('id', $id)->update([
                'status' => $approve ? 'for_final' : 'rejected', 'rejected_level' => $approve ? null : 'first',
                'first_by' => $userId, 'first_at' => now(), 'first_note' => $note, 'updated_at' => now(),
            ]);

            return $row;
        });
    }

    // Approver 02: set the FINAL amount (it need not be the requested one) and approve, or turn it down (with a note). An
    // approved request becomes ONE waiting bill charge, in the same transaction, so it can never be applied twice. $account =
    // the GL account it is booked to. Returns the request as it was. Throws RuleViolation.
    public static function decideFinal(int $id, bool $approve, int $userId, ?float $amount, ?string $note, ?object $account): object
    {
        return DB::transaction(function () use ($id, $approve, $userId, $amount, $note, $account) {
            $row = DB::table('billing_adjustments')->where('id', $id)->lockForUpdate()->first();

            if (! $row || $row->status !== 'for_final') {
                throw new RuleViolation('This request has moved on. Reload the page to see where it is now.');
            }

            if (! $approve) {
                DB::table('billing_adjustments')->where('id', $id)->update([
                    'status' => 'rejected', 'rejected_level' => 'final',
                    'final_by' => $userId, 'final_at' => now(), 'final_note' => $note, 'updated_at' => now(),
                ]);

                return $row;
            }

            if (! $account) {
                throw new RuleViolation('No GL account is set for billing adjustments yet. An administrator picks it in System Configuration, Billing.');
            }

            $final = round(abs((float) $amount), 2);

            if ($final < 0.01) {
                throw new RuleViolation('The final amount has to be more than zero. Turn the request down instead.');
            }

            $number = (string) DB::table('bills')->where('id', $row->bill_id)->value('number');

            DB::table('billing_adjustments')->where('id', $id)->update([
                'status' => 'approved', 'final_amount' => $final,
                'final_by' => $userId, 'final_at' => now(), 'final_note' => $note, 'updated_at' => now(),
            ]);

            // No bill yet: the next weekly run takes it (Bill::takeAdjustmentCharges).
            DB::table('bill_charges')->insert([
                'bill_id' => null, 'incident_id' => null, 'adjustment_id' => $id, 'user_id' => $userId,
                'description' => $account->name, 'gl_account' => $account->account_number,
                'amount' => self::signed($row->type, $final), 'remarks' => 'Billing adjustment #' . $id . ' for bill ' . $number,
                'created_at' => now(),
            ]);

            return $row;
        });
    }
}
