<?php

namespace App\Support;

use App\Models\Incident;
use Illuminate\Support\Facades\DB;

// The Excel file Finance uploads into BOS: the 20 columns of today's template, one line per bill and
// profit center, then one per charge of the bill, for every bill waiting in "For process".
class BosExport
{
    public const HEADER = [
        'Seq', 'Series', 'Supplier No', 'Supplier Name', 'RFP type', 'RFP Type Code', 'RFP Date', 'Invoice No.',
        'Wtax Name', 'Wtax Code', 'Remarks', 'GL Account', 'Debit', 'Credit', 'Profit Center',
        'IO - Project Group', 'IO - Project', 'Vat Code Name', 'Vat Code', 'Item Remarks',
    ];

    // The exempt codes (tax_codes) of a charge's line, [code, name]: charges carry no tax.
    private const NO_VAT = ['VATIX', 'Input Tax Exempt'];

    private const NO_WTAX = ['IC150', 'Wtax Exempt'];

    // The header row and the lines; only the header when nothing is waiting.
    public static function rows(): array
    {
        $lines = DB::table('bills')
            ->join('truckers', 'truckers.id', '=', 'bills.trucker_id')
            ->leftJoin('gl_accounts', 'gl_accounts.id', '=', 'truckers.gl_account_id')
            ->join('trips', 'trips.bill_id', '=', 'bills.id')
            ->join('depots', 'depots.id', '=', 'trips.depot_id')
            ->where('bills.status', 'for_process')
            ->groupBy('bills.id', 'bills.number', 'bills.si_number', 'truckers.bos_code', 'truckers.company_name', 'truckers.contact_name',
                'bills.wtax_name', 'bills.wtax_code', 'gl_accounts.account_number', 'bills.vat_code', 'bills.vat_code_name', 'depots.profit_center', 'bills.period_start', 'bills.period_end')
            ->orderBy('bills.number')
            ->orderBy('depots.profit_center')
            ->select(['bills.id', 'bills.number', 'bills.si_number', 'truckers.bos_code', 'truckers.company_name', 'truckers.contact_name',
                'bills.wtax_name', 'bills.wtax_code', 'gl_accounts.account_number', 'bills.vat_code', 'bills.vat_code_name', 'depots.profit_center', 'bills.period_start', 'bills.period_end'])
            // The amount before VAT: BOS works the tax out from the codes.
            ->selectRaw('sum(trips.rate) as debit')
            ->get();

        // The charges of those bills, each an item of its own.
        $charges = DB::table('bill_charges')
            ->join('bills', 'bills.id', '=', 'bill_charges.bill_id')
            ->leftJoin('incidents', 'incidents.id', '=', 'bill_charges.incident_id')
            ->where('bills.status', 'for_process')
            ->orderBy('bill_charges.id')
            ->get(['bill_charges.bill_id', 'bill_charges.description', 'bill_charges.gl_account', 'bill_charges.amount', 'bill_charges.remarks', 'incidents.type as incident_type'])
            ->groupBy('bill_id');

        $rows = [self::HEADER];
        $previous = null;

        foreach ($lines as $index => $line) {
            // The bill's billing period: its first to its last delivery day, as the bill page shows it.
            $period = date('m/d/Y', strtotime($line->period_start)) . ' - ' . date('m/d/Y', strtotime($line->period_end));

            $rows[] = [
                $line->id === $previous ? '' : 1,
                'VP',
                (string) $line->bos_code,
                $line->company_name,
                'RFP',
                'RFP',
                now()->format('m/d/Y'),
                (string) $line->si_number,
                (string) $line->wtax_name,
                (string) $line->wtax_code,
                $line->number . ' ' . $period . ($line->contact_name ? ' Payable to ' . $line->contact_name : ''),
                (string) $line->account_number,
                round((float) $line->debit, 2),
                0,
                (string) $line->profit_center,
                '',
                '',
                // Swapped on purpose: today's template puts the code under "Name" (docs/plan.md, to confirm).
                (string) $line->vat_code,
                (string) $line->vat_code_name,
                $line->number,
            ];

            $previous = $line->id;

            // After a bill's last profit center: one line per charge, so BOS takes each as its own item and
            // taxes none of them. Under that profit center; a deduction goes in Credit.
            if (($lines[$index + 1]->id ?? null) === $line->id) {
                continue;
            }

            $trips = $rows[array_key_last($rows)];

            foreach ($charges->get($line->id, []) as $charge) {
                $amount = round((float) $charge->amount, 2);
                $incident = $charge->incident_type ? ' (Incident: ' . Incident::TYPES[$charge->incident_type] . ')' : '';

                $row = $trips;
                [$row[0], $row[8], $row[9]] = ['', self::NO_WTAX[1], self::NO_WTAX[0]];
                // The number of the account picked in "What is it for?" (the trip lines have the trucker's).
                // A charge made before accounts had numbers only has the name.
                $row[11] = $charge->gl_account ?: $charge->description;
                $row[10] .= $charge->remarks ? '; ' . $charge->remarks : '';
                [$row[12], $row[13]] = [max($amount, 0), max(-$amount, 0)];
                [$row[17], $row[18], $row[19]] = [self::NO_VAT[0], self::NO_VAT[1], $line->number . ' ' . $charge->description . $incident];
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
