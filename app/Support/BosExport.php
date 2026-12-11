<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

// The Excel file Finance uploads into BOS: the 20 columns of today's template, one line per bill and
// profit center, for every bill waiting in "For process".
class BosExport
{
    public const HEADER = [
        'Seq', 'Series', 'Supplier No', 'Supplier Name', 'RFP type', 'RFP Type Code', 'RFP Date', 'Invoice No.',
        'Wtax Name', 'Wtax Code', 'Remarks', 'GL Account', 'Debit', 'Credit', 'Profit Center',
        'IO - Project Group', 'IO - Project', 'Vat Code Name', 'Vat Code', 'Item Remarks',
    ];

    // The header row and the lines; only the header when nothing is waiting.
    public static function rows(): array
    {
        $lines = DB::table('bills')
            ->join('truckers', 'truckers.id', '=', 'bills.trucker_id')
            ->join('trips', 'trips.bill_id', '=', 'bills.id')
            ->join('depots', 'depots.id', '=', 'trips.depot_id')
            ->where('bills.status', 'for_process')
            ->groupBy('bills.id', 'bills.number', 'bills.si_number', 'truckers.bos_code', 'truckers.company_name', 'truckers.contact_name',
                'truckers.wtax_name', 'truckers.wtax_code', 'truckers.gl_account_number', 'truckers.vat_code', 'truckers.vat_code_name', 'depots.profit_center')
            ->orderBy('bills.number')
            ->orderBy('depots.profit_center')
            ->select(['bills.id', 'bills.number', 'bills.si_number', 'truckers.bos_code', 'truckers.company_name', 'truckers.contact_name',
                'truckers.wtax_name', 'truckers.wtax_code', 'truckers.gl_account_number', 'truckers.vat_code', 'truckers.vat_code_name', 'depots.profit_center'])
            // The amount before VAT: BOS works the tax out from the codes.
            ->selectRaw('sum(trips.rate) as debit')
            ->get();

        $rows = [self::HEADER];
        $previous = null;

        foreach ($lines as $line) {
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
                $line->number . ($line->contact_name ? ' Payable to ' . $line->contact_name : ''),
                (string) $line->gl_account_number,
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
        }

        return $rows;
    }
}
