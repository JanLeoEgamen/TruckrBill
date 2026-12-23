<?php

namespace App\Models;

use App\Support\BillFlow;
use App\Support\Notifier;
use App\Support\RuleViolation;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Bills and their history. Static query builder methods. A bill's trips are the trips whose
// bill_id points at it; every change of a bill locks its row and re-checks the status.
class Bill
{
    public const INVOICE_FILES_MAX = 10;

    // How many bills the RFP numbers page takes at once.
    public const RFP_PAGE_MAX = 200;

    protected static function query(): Builder
    {
        return DB::table('bills')
            ->join('truckers', 'truckers.id', '=', 'bills.trucker_id')
            ->select(['bills.*', 'truckers.company_name', 'truckers.contact_name']);
    }

    // The paths of the sales invoice's pictures / PDFs, in the order they were added.
    public static function invoiceFiles(object $bill): array
    {
        return json_decode($bill->si_files ?? '[]', true) ?: [];
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('bills.id', $id)->first();
    }

    public static function paginate(int|array|null $truckerId, ?string $status, array $filters = []): LengthAwarePaginator
    {
        return self::filtered(self::query(), $truckerId, $filters)
            ->selectSub(DB::table('trips')->selectRaw('count(*)')->whereColumn('bill_id', 'bills.id'), 'trips_count')
            ->when($status, fn (Builder $q) => $q->where('bills.status', $status))
            ->orderByDesc('bills.id')
            ->paginate(20)
            ->withQueryString();
    }

    // Bills still without an RFP number, in the order of the BOS file, so a copied column lines up.
    public static function missingRfp(): Collection
    {
        return self::withoutRfp(self::query())->orderBy('bills.number')->limit(self::RFP_PAGE_MAX)->get();
    }

    public static function countMissingRfp(): int
    {
        return self::withoutRfp(DB::table('bills'))->count();
    }

    private static function withoutRfp(Builder $query): Builder
    {
        return $query->whereNull('bills.rfp_number')->whereIn('bills.status', BillFlow::RFP_STATUSES);
    }

    // Many RFP numbers at once (bill id => number). A bill still "For process" is processed by it. A bill
    // that has a number meanwhile, or cannot take one, is left alone. Returns how many were saved and
    // which bills moved on to "For release".
    public static function saveRfpNumbers(array $numbers, int $userId): array
    {
        return DB::transaction(function () use ($numbers, $userId) {
            $bills = self::withoutRfp(DB::table('bills'))->whereIn('id', array_keys($numbers))->lockForUpdate()->get();
            $events = [];
            $moved = [];

            foreach ($bills as $bill) {
                $number = $numbers[$bill->id];
                $processed = $bill->status === 'for_process';

                self::update((int) $bill->id, ['rfp_number' => $number] + ($processed ? ['status' => 'for_release', 'reason' => null] : []));

                $events[] = [
                    'bill_id' => $bill->id, 'user_id' => $userId,
                    'action' => $processed ? BillFlow::STEPS['process']['label'] : 'RFP number added',
                    'status' => $processed ? 'for_release' : $bill->status,
                    'remarks' => 'RFP ' . $number, 'created_at' => now(),
                ];

                if ($processed) {
                    $moved[] = $bill;
                }
            }

            DB::table('bill_events')->insert($events);

            return ['saved' => count($events), 'moved' => $moved];
        });
    }

    // status => how many bills sit there, among those the filters leave.
    public static function countsByStatus(int|array|null $truckerId, array $filters = []): array
    {
        $query = DB::table('bills')->join('truckers', 'truckers.id', '=', 'bills.trucker_id');

        return self::filtered($query, $truckerId, $filters)
            ->groupBy('bills.status')
            ->selectRaw('bills.status, count(*) as total')
            ->pluck('total', 'status')
            ->all();
    }

    // Every filter but the status: search, trucker, and trips delivered inside the dates.
    private static function filtered(Builder $query, int|array|null $truckerId, array $filters): Builder
    {
        return $query
            ->when($truckerId !== null, fn (Builder $q) => \App\Support\CompanyScope::apply($q, 'bills.trucker_id', $truckerId))
            ->when($filters['trucker'] ?? null, fn (Builder $q, $id) => $q->where('bills.trucker_id', $id))
            ->when($filters['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('bills.period_end', '>=', $date))
            ->when($filters['to'] ?? null, fn (Builder $q, $date) => $q->whereDate('bills.period_start', '<=', $date))
            ->when($filters['search'] ?? null, function (Builder $q, $search) {
                $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)) . '%';
                $q->where(fn (Builder $any) => $any
                    ->whereRaw("LOWER(bills.number) LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("LOWER(truckers.company_name) LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("LOWER(bills.charging_company) LIKE ? ESCAPE '!'", [$like]));
            });
    }

    public static function trips(int $billId): Collection
    {
        return DB::table('trips')
            ->join('trucks', 'trucks.id', '=', 'trips.truck_id')
            ->join('depots', 'depots.id', '=', 'trips.depot_id')
            ->leftJoin('truck_types', 'truck_types.id', '=', 'trips.truck_type_id')
            ->where('trips.bill_id', $billId)
            ->orderBy('trips.delivery_date')
            ->orderBy('trips.id')
            ->select(['trips.id', 'trips.delivery_date', 'trips.rate', 'trips.requested_rate', 'trips.rate_request_reason', 'trucks.plate_number', 'depots.name as depot_name', 'depots.profit_center', 'truck_types.name as truck_type'])
            ->selectSub(DB::table('trip_stops')->selectRaw('count(*)')->whereColumn('trip_id', 'trips.id'), 'stops_count')
            ->get();
    }

    public static function events(int $billId): Collection
    {
        return DB::table('bill_events')
            ->leftJoin('users', 'users.id', '=', 'bill_events.user_id')
            ->where('bill_id', $billId)
            ->orderByDesc('bill_events.id')
            ->select(['bill_events.*'])
            ->selectRaw(User::fullNameSql('users') . ' as user_name')
            ->get();
    }

    public static function addEvent(int $billId, ?int $userId, string $action, string $status, ?string $remarks = null): void
    {
        DB::table('bill_events')->insert([
            'bill_id' => $billId, 'user_id' => $userId, 'action' => $action, 'status' => $status,
            'remarks' => $remarks, 'created_at' => now(),
        ]);
    }

    public static function update(int $id, array $attributes): void
    {
        DB::table('bills')->where('id', $id)->update($attributes + ['updated_at' => now()]);
    }

    // Lock the bill, check it is still in one of $statuses, run $change(bill). Throws RuleViolation.
    public static function change(int $id, array $statuses, Closure $change): void
    {
        DB::transaction(function () use ($id, $statuses, $change) {
            $bill = DB::table('bills')->where('id', $id)->lockForUpdate()->first();

            if (! $bill || ! in_array($bill->status, $statuses, true)) {
                throw new RuleViolation('This bill has moved on. Reload the page to see where it is now.');
            }

            $change($bill);
        });
    }

    // Charges typed onto the bill, oldest first. A deduction is below zero. One that came from an incident
    // report carries that report's type.
    public static function charges(int $billId): Collection
    {
        return DB::table('bill_charges')
            ->leftJoin('incidents', 'incidents.id', '=', 'bill_charges.incident_id')
            ->where('bill_charges.bill_id', $billId)
            ->orderBy('bill_charges.id')
            ->get(['bill_charges.*', 'incidents.type as incident_type']);
    }

    // The charges of an incident report, with the bill each is on (none yet = waiting). The copy a
    // disapproved bill keeps is not one of them.
    public static function incidentCharges(int $incidentId): Collection
    {
        return DB::table('bill_charges')
            ->leftJoin('bills', 'bills.id', '=', 'bill_charges.bill_id')
            ->leftJoin('users as proposer', 'proposer.id', '=', 'bill_charges.user_id')
            ->where('bill_charges.incident_id', $incidentId)
            ->where(fn (Builder $q) => $q->whereNull('bills.id')->orWhere('bills.status', '!=', 'archived'))
            ->orderBy('bill_charges.id')
            ->get(['bill_charges.*', 'bills.number as bill_number', DB::raw(User::fullNameSql('proposer') . ' as proposer_name')]);
    }

    // A charge nobody can hold against the company any more: its report was approved by the depot head, the company's time
    // to contest it is over and Logistics validated it (validating decides any contest, and is only possible after the
    // time is over or a contest is open). Only such a charge may go onto a bill.
    private static function applicable(Builder $query): Builder
    {
        return $query->whereExists(fn (Builder $q) => $q->from('incidents as gate')
            ->whereColumn('gate.id', 'bill_charges.incident_id')
            ->whereIn('gate.status', Incident::APPROVED)
            ->whereNotNull('gate.validated_at'));
    }

    // Put a charge on $bill (null = it waits for its trip to be billed). $charge = description, amount and
    // remarks. Call inside a transaction: a deduction that takes the total below zero throws
    // RuleViolation and must roll the row back.
    public static function insertCharge(?object $bill, array $charge, int $userId, ?int $incidentId = null): void
    {
        DB::table('bill_charges')->insert($charge + [
            'bill_id' => $bill?->id, 'incident_id' => $incidentId, 'user_id' => $userId, 'created_at' => now(),
        ]);

        if ($bill) {
            self::addEvent((int) $bill->id, $userId, 'Charge added', $bill->status,
                $charge['description'] . ': ' . number_format($charge['amount'], 2) . ($charge['remarks'] ? ' (' . $charge['remarks'] . ')' : ''));
            self::recalculate((int) $bill->id, false);
        }
    }

    // The reverse of insertCharge(), also inside a transaction.
    public static function deleteCharge(object $charge, ?object $bill, int $userId): void
    {
        DB::table('bill_charges')->where('id', $charge->id)->delete();

        if ($bill) {
            self::addEvent((int) $bill->id, $userId, 'Charge removed', $bill->status, $charge->description . ': ' . number_format((float) $charge->amount, 2));
            self::recalculate((int) $bill->id, false);
        }
    }

    // A charge from a VALIDATED incident report (a manager adds it). It is on no bill yet: the weekly run or
    // applyIncidentCharges() takes it (see applicable()). Throws RuleViolation.
    public static function addIncidentCharge(int $incidentId, array $charge, int $userId): void
    {
        DB::transaction(function () use ($incidentId, $charge, $userId) {
            // The report first, so a decision on it (a withdrawal, say) cannot slip in between.
            $incident = DB::table('incidents')->where('id', $incidentId)->lockForUpdate()->first();

            if (! $incident || ! Incident::validated($incident)) {
                throw new RuleViolation('Charges can only be added to a report that Logistics validated.');
            }

            $trip = DB::table('trips')->where('id', $incident->trip_id)->lockForUpdate()->first();

            if ((int) $trip->trucker_id !== (int) $incident->trucker_id) {
                throw new RuleViolation('The trip has since been given to another company, so no bill can take this charge.');
            }

            if ($trip->status === 'cancelled') {
                throw new RuleViolation('The trip was cancelled, so no bill can take this charge.');
            }

            DB::table('bill_charges')->insert($charge + ['bill_id' => null, 'incident_id' => $incidentId, 'user_id' => $userId, 'created_at' => now()]);
            Incident::markCharged($incidentId, $userId);
        });
    }

    // Put the charges that may go on a bill onto the bill their trip is already on, the ones of $incidentId or of every
    // incident. A trip not billed yet is not touched: generate() takes its charges. A charge that would take the total
    // below zero stays off. Returns how many went on.
    public static function applyIncidentCharges(?int $incidentId = null, ?int $userId = null): int
    {
        $due = self::applicable(DB::table('bill_charges')
            ->join('incidents', 'incidents.id', '=', 'bill_charges.incident_id')
            ->join('trips', 'trips.id', '=', 'incidents.trip_id')
            ->whereNull('bill_charges.bill_id')
            ->whereNotNull('trips.bill_id')
            ->whereColumn('trips.trucker_id', 'incidents.trucker_id')
            ->when($incidentId, fn (Builder $q) => $q->where('bill_charges.incident_id', $incidentId)))
            ->get(['bill_charges.incident_id', 'incidents.trip_id'])
            ->unique('incident_id');

        $attached = 0;

        foreach ($due as $row) {
            $attached += DB::transaction(function () use ($row, $userId) {
                // The bill first, then the trip: the order every other change of a bill takes them in.
                $billId = DB::table('trips')->where('id', $row->trip_id)->value('bill_id');
                $bill = $billId ? DB::table('bills')->where('id', $billId)->lockForUpdate()->first() : null;
                $trip = DB::table('trips')->where('id', $row->trip_id)->lockForUpdate()->first();

                if (! $bill || $bill->status === 'archived' || (int) $trip->bill_id !== (int) $bill->id) {
                    return 0;
                }

                $waiting = self::applicable(DB::table('bill_charges')->whereNull('bill_charges.bill_id')->where('bill_charges.incident_id', $row->incident_id))
                    ->orderByDesc('bill_charges.amount')
                    ->lockForUpdate()
                    ->get(['bill_charges.id', 'bill_charges.description', 'bill_charges.amount']);

                return self::attachCharges((int) $bill->id, $bill->status, $waiting, $userId);
            });
        }

        return $attached;
    }

    // Remove a charge from its incident report, and so from the bill it is on. Throws RuleViolation.
    public static function removeIncidentCharge(int $incidentId, int $chargeId, int $userId): void
    {
        DB::transaction(function () use ($incidentId, $chargeId, $userId) {
            $find = fn () => DB::table('bill_charges')->where('id', $chargeId)->where('incident_id', $incidentId);
            $billId = $find()->value('bill_id');
            $bill = $billId ? DB::table('bills')->where('id', $billId)->lockForUpdate()->first() : null;
            $charge = $find()->lockForUpdate()->first();

            if (! $charge || (int) $charge->bill_id !== (int) $billId || $bill?->status === 'archived') {
                throw new RuleViolation('That charge has changed. Reload the page.');
            }

            self::deleteCharge($charge, $bill, $userId);
        });
    }

    // A trip taken off a bill takes the charges of its incident reports with it. Returns how many.
    public static function releaseIncidentCharges(int $billId, int $tripId): int
    {
        return DB::table('bill_charges')->where('bill_id', $billId)
            ->whereIn('incident_id', DB::table('incidents')->where('trip_id', $tripId)->select('id'))
            ->update(['bill_id' => null]);
    }

    // A disapproved bill keeps its charges as they were. Those from incident reports are copied, so the
    // bill that takes the trips next gets them too.
    public static function carryIncidentCharges(int $billId): void
    {
        $copies = DB::table('bill_charges')->where('bill_id', $billId)->whereNotNull('incident_id')->orderBy('id')->get()
            ->map(fn (object $charge) => [
                'bill_id' => null, 'incident_id' => $charge->incident_id, 'user_id' => $charge->user_id,
                'description' => $charge->description, 'gl_account' => $charge->gl_account, 'amount' => $charge->amount, 'remarks' => $charge->remarks, 'created_at' => $charge->created_at,
            ]);

        DB::table('bill_charges')->insert($copies->all());
    }

    // A disapproved bill keeps its charges as they were; those that came from a billing adjustment are copied, as the incident
    // ones are, so the amount still reaches the trucker's next bill and the request is not lost with the archived one.
    public static function carryAdjustmentCharges(int $billId): void
    {
        $copies = DB::table('bill_charges')->where('bill_id', $billId)->whereNotNull('adjustment_id')->orderBy('id')->get()
            ->map(fn (object $charge) => [
                'bill_id' => null, 'adjustment_id' => $charge->adjustment_id, 'user_id' => $charge->user_id,
                'description' => $charge->description, 'gl_account' => $charge->gl_account, 'amount' => $charge->amount, 'remarks' => $charge->remarks, 'created_at' => $charge->created_at,
            ]);

        DB::table('bill_charges')->insert($copies->all());
    }

    // The approved billing adjustments of a trucker that wait for a bill, put on the bills this run just made for it. An
    // adjustment goes on the bill of the charging company of the bill it is about; when this run made none for that company it
    // goes on the first bill made for the trucker. Each charge is on one bill (its bill_id is set here and only here), so an
    // adjustment is never applied twice. $bills = [['id' => bill id, 'company' => name], ...], at least one.
    private static function takeAdjustmentCharges(int $truckerId, array $bills, ?int $userId): void
    {
        $waiting = DB::table('bill_charges')
            ->join('billing_adjustments', 'billing_adjustments.id', '=', 'bill_charges.adjustment_id')
            ->join('bills as origin', 'origin.id', '=', 'billing_adjustments.bill_id')
            ->whereNull('bill_charges.bill_id')
            ->where('billing_adjustments.trucker_id', $truckerId)
            ->where('billing_adjustments.status', 'approved')
            ->lockForUpdate()
            ->get(['bill_charges.id', 'bill_charges.description', 'bill_charges.amount', 'origin.charging_company as company']);

        if ($waiting->isEmpty() || $bills === []) {
            return;
        }

        $key = fn (?string $company) => mb_strtolower(trim((string) $company));
        $byCompany = [];

        foreach ($bills as $bill) {
            $byCompany[$key($bill['company'])] ??= (int) $bill['id'];
        }

        foreach ($waiting->groupBy(fn (object $charge) => $byCompany[$key($charge->company)] ?? (int) $bills[0]['id']) as $billId => $charges) {
            self::attachCharges((int) $billId, 'waiting_trucker', $charges->sortByDesc('amount')->values(), $userId);
        }
    }

    // The waiting incident charges of the trips just put on a new bill: only those that are approved, past the
    // company's time to contest and not contested (a held one waits for a later bill or applyIncidentCharges).
    private static function takeIncidentCharges(int $billId, int $truckerId, Collection $tripIds, ?int $userId): void
    {
        $waiting = self::applicable(DB::table('bill_charges')
            ->join('incidents', 'incidents.id', '=', 'bill_charges.incident_id')
            ->whereNull('bill_charges.bill_id')
            ->where('incidents.trucker_id', $truckerId)
            ->whereIn('incidents.trip_id', $tripIds))
            ->orderByDesc('bill_charges.amount')
            ->lockForUpdate()
            ->get(['bill_charges.id', 'bill_charges.description', 'bill_charges.amount']);

        self::attachCharges($billId, 'waiting_trucker', $waiting, $userId);
    }

    // Put charges on a bill. Additions first, so a deduction has the most to come out of; one that still would
    // take the total below zero stays off (a run must not fail for it), and its report says so. Returns how many went on.
    private static function attachCharges(int $billId, string $status, Collection $charges, ?int $userId): int
    {
        if ($charges->isEmpty()) {
            return 0;
        }

        $total = (float) DB::table('bills')->where('id', $billId)->value('total');
        $attached = 0;

        foreach ($charges as $charge) {
            if (round($total + (float) $charge->amount, 2) < 0) {
                continue;
            }

            $total = round($total + (float) $charge->amount, 2);
            DB::table('bill_charges')->where('id', $charge->id)->update(['bill_id' => $billId]);
            self::addEvent($billId, $userId, 'Charge added', $status, $charge->description . ': ' . number_format((float) $charge->amount, 2));
            $attached++;
        }

        if ($attached > 0) {
            self::recalculate($billId, false);
        }

        return $attached;
    }

    // Subtotal = the trip rates. VAT is added on top for a VAT trucker; withholding is a share of the
    // amount before VAT. Charges are added to the total after tax: neither VAT nor withholding sees them.
    // The adjustment is recorded beside the total and changes nothing.
    public static function amounts(float $subtotal, float $vatRate, float $wtaxRate, float $charges = 0): array
    {
        $subtotal = round($subtotal, 2);
        $vat = round($subtotal * $vatRate / 100, 2);
        $charges = round($charges, 2);

        return [
            'subtotal' => $subtotal,
            'vat_amount' => $vat,
            'charges_amount' => $charges,
            'total' => round($subtotal + $vat + $charges, 2),
            'wtax_amount' => round($subtotal * $wtaxRate / 100, 2),
        ];
    }

    // The bill's amounts again. $fromTrips = false keeps the stored subtotal: a charge must not reprice a
    // bill, and an archived one has no trips left to add up. Throws RuleViolation.
    public static function recalculate(int $billId, bool $fromTrips = true): void
    {
        $bill = DB::table('bills')->where('id', $billId)->first();
        $subtotal = $fromTrips ? (float) DB::table('trips')->where('bill_id', $billId)->sum('rate') : (float) $bill->subtotal;
        $charges = (float) DB::table('bill_charges')->where('bill_id', $billId)->sum('amount');
        $amounts = self::amounts($subtotal, (float) $bill->vat_rate, (float) $bill->wtax_rate, $charges);

        if ($amounts['total'] < 0) {
            throw new RuleViolation('The deductions would take the total below zero.');
        }

        self::update($billId, $amounts);
    }

    // The billing run: one bill per trucker AND per charging company (the one of each trip's depot; depots
    // with none share one bill) for every closed, unbilled trip delivered from $from (null = however old) up
    // to $to. A trip with no rate is left for next time and counted; so is a trucker with no VAT or
    // withholding tax code, who is named (never billed with no tax). Safe to run twice: a billed trip is skipped.
    public static function generate(?Carbon $from, Carbon $to, ?int $userId = null): array
    {
        $unbilled = fn () => self::billable(DB::table('trips'))->where('status', 'closed')->whereNull('bill_id')
            ->when($from, fn (Builder $q) => $q->where('delivery_date', '>=', $from->toDateString()))
            ->where('delivery_date', '<=', $to->toDateString() . ' 23:59:59');

        $noRate = $unbilled()->whereNull('rate')->count();
        $truckerIds = $unbilled()->whereNotNull('rate')->distinct()->pluck('trucker_id');
        $taxCodes = TaxCode::byId();
        $made = [];
        $noCode = [];

        foreach ($truckerIds as $truckerId) {
            $bills = DB::transaction(function () use ($truckerId, $unbilled, $userId, $taxCodes, &$noCode) {
                // The trucker's row is the lock: two runs at once cannot take the same number or trips.
                $trucker = DB::table('truckers')->where('id', $truckerId)->lockForUpdate()->first();
                $trips = $unbilled()->whereNotNull('rate')->where('trucker_id', $truckerId)->lockForUpdate()->get(['id', 'delivery_date', 'depot_id']);

                if ($trips->isEmpty()) {
                    return [];
                }

                $vat = $taxCodes->get($trucker->vat_code_id);
                $wtax = $taxCodes->get($trucker->wtax_code_id);

                if (! $vat || ! $wtax) {
                    $noCode[$trucker->id] = $trucker->code;

                    return [];
                }

                $made = [];
                $targets = [];

                foreach (self::byChargingCompany($trips) as [$company, $group]) {
                    $next = 1 + (int) DB::table('bills')->where('trucker_id', $truckerId)->count();

                    do {
                        $number = mb_strtoupper($trucker->code) . str_pad((string) $next++, 6, '0', STR_PAD_LEFT);
                    } while (DB::table('bills')->where('number', $number)->exists());

                    $billId = (int) DB::table('bills')->insertGetId([
                        'number' => $number,
                        'trucker_id' => $truckerId,
                        'charging_company' => $company === '' ? null : $company,
                        'period_start' => substr($group->min('delivery_date'), 0, 10),
                        'period_end' => substr($group->max('delivery_date'), 0, 10),
                        'status' => 'waiting_trucker',
                        'is_vat' => (float) $vat->rate > 0,
                        'vat_code' => $vat->code,
                        'vat_code_name' => $vat->description,
                        'vat_rate' => $vat->rate,
                        'wtax_code' => $wtax->code,
                        'wtax_name' => $wtax->description,
                        'wtax_rate' => $wtax->rate,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    DB::table('trips')->whereIn('id', $group->pluck('id'))->update(['bill_id' => $billId, 'updated_at' => now()]);
                    self::recalculate($billId);
                    self::addEvent($billId, $userId, 'Bill made', 'waiting_trucker',
                        $group->count() . ($group->count() === 1 ? ' trip' : ' trips') . ($company === '' ? '' : ' for ' . $company));
                    self::takeIncidentCharges($billId, (int) $truckerId, $group->pluck('id'), $userId);

                    $made[] = ['id' => $billId, 'number' => $number, 'trucker_id' => (int) $truckerId];
                    $targets[] = ['id' => $billId, 'company' => $company];
                }

                // The approved billing adjustments of this trucker go on the bills just made: the next billing cycle.
                self::takeAdjustmentCharges((int) $truckerId, $targets, $userId);

                return $made;
            });

            foreach ($bills as $bill) {
                $made[] = $bill;

                Notifier::work('bill_ready', BillFlow::waitingFor('waiting_trucker', $bill['trucker_id']),
                    'Bill ' . $bill['number'] . ' is ready', 'Check the trips and confirm the billing.',
                    route('bills.show', $bill['id'], false), $bill['id']);
            }
        }

        return ['bills' => $made, 'no_rate' => $noRate, 'no_code' => array_values($noCode), 'older' => $from ? self::unbilledBefore($from) : 0];
    }

    // Trips (with a depot_id) split by the charging company of their depot: a list of [name, trips] in name
    // order, the depots with no company last under ''. Names are compared ignoring case and spaces at the
    // ends, and the bill keeps the first spelling seen. A list, not name => trips: a name of digits would
    // become an integer key. One read of the depots, never one per trip.
    private static function byChargingCompany(Collection $trips): array
    {
        $companies = DB::table('depots')->whereIn('id', $trips->pluck('depot_id')->unique()->all())->pluck('charging_company', 'id');
        $groups = [];

        foreach ($trips as $trip) {
            $name = trim((string) $companies->get($trip->depot_id));
            $key = 'k' . mb_strtolower($name);
            $groups[$key] ??= [$name, collect()];
            $groups[$key][1]->push($trip);
        }

        $groups = array_values($groups);

        usort($groups, fn (array $a, array $b) => ($a[0] === '') <=> ($b[0] === '') ?: strcmp(mb_strtolower($a[0]), mb_strtolower($b[0])));

        return $groups;
    }

    // The delivery days a run made today bills, from System Configuration (by default Thursday to Sunday):
    // the last "up to" weekday before today, and the "from" weekday on or before it. [from, to]
    public static function period(): array
    {
        $to = today()->subDay();

        while ($to->dayOfWeekIso !== Setting::billingToDay()) {
            $to = $to->subDay();
        }

        $from = $to->copy();

        while ($from->dayOfWeekIso !== Setting::billingFromDay()) {
            $from = $from->subDay();
        }

        return [$from, $to];
    }

    // What the weekly run passes to generate(): the period, open at the start when older trips are included.
    public static function weeklyRange(): array
    {
        [$from, $to] = self::period();

        return [Setting::billingIncludesOlder() ? null : $from, $to];
    }

    // Codes of the truckers who have closed trips waiting but cannot be billed: a tax code is missing.
    public static function truckersWithoutTaxCodes(): array
    {
        return self::billable(DB::table('trips'))->join('truckers', 'truckers.id', '=', 'trips.trucker_id')
            ->where('trips.status', 'closed')->whereNull('trips.bill_id')
            ->where(fn (Builder $q) => $q->whereNull('truckers.vat_code_id')->orWhereNull('truckers.wtax_code_id'))
            ->distinct()->orderBy('truckers.code')->pluck('truckers.code')->all();
    }

    // Closed trips from before $day that are on no bill: nobody is paid for them until someone bills them.
    public static function unbilledBefore(Carbon $day): int
    {
        return self::billable(DB::table('trips'))->where('status', 'closed')->whereNull('bill_id')
            ->where('delivery_date', '<', $day->toDateString())->count();
    }

    // Leaves out internal trips that are paid another way (System Configuration, at the time they closed).
    public static function billable(Builder $query): Builder
    {
        return $query->where(fn (Builder $any) => $any->whereNull('trips.pay_mode')->orWhere('trips.pay_mode', 'bill'));
    }
}
