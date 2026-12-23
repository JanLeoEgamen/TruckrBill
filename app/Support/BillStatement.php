<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Incident;
use App\Models\Setting;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// A bill as a document: its trips, then the summary with the taxes. Printed, saved as PDF and saved as
// Excel from the same data(), so the three never disagree. Every amount and tax code is the one the bill
// keeps, never the trucker's of today.
class BillStatement
{
    public const COLUMNS = ['Date', 'Plate no.', 'Truck type', 'Depot', 'Stores', 'Stops', 'Amount'];

    // The boxes under the statement => the step of BillFlow whose person signs each.
    private const SIGNATURES = ['Confirmed by' => 'confirm', 'Checked by' => 'approve', 'Approved by' => 'final-approve'];

    // After these every approval starts again, so the names given before them no longer stand.
    private const STARTS_AGAIN = ['request-adjustment', 'resubmit'];

    private const PESO_FORMAT = '"₱"#,##0.00;-"₱"#,##0.00';

    public static function money(float|string $amount): string
    {
        $amount = round((float) $amount, 2);

        return ($amount < 0 ? '-' : '') . '₱' . number_format(abs($amount), 2);
    }

    public static function filename(object $bill, string $extension): string
    {
        return 'Billing_' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $bill->number) . '.' . $extension;
    }

    public static function data(object $bill): array
    {
        $trips = Bill::trips((int) $bill->id);
        $stores = DB::table('trip_stops')
            ->join('stores', 'stores.id', '=', 'trip_stops.store_id')
            ->whereIn('trip_stops.trip_id', $trips->pluck('id')->all())
            ->orderBy('trip_stops.id')
            ->get(['trip_stops.trip_id', 'stores.name'])
            ->groupBy('trip_id');

        $day = fn (string $date) => Carbon::parse($date)->format('M j, Y');

        return [
            'bill' => $bill,
            'appName' => Setting::appName(),
            'facts' => array_filter([
                'Bill number' => $bill->number,
                'Trucker' => $bill->company_name,
                'Charged to' => (string) $bill->charging_company,
                'Trips of' => $day($bill->period_start) . ' - ' . $day($bill->period_end),
                'Status' => BillFlow::STATUSES[$bill->status],
                'Sales invoice' => (string) $bill->si_number,
                'RFP number' => (string) $bill->rfp_number,
            ], fn ($value) => $value !== ''),
            'lines' => $trips->map(fn (object $trip) => [
                'date' => $day($trip->delivery_date),
                'plate' => (string) $trip->plate_number,
                'type' => (string) $trip->truck_type,
                'depot' => (string) $trip->depot_name,
                // A list, never joined with commas: store names carry their own ("GROUP, INC.").
                'stores' => $stores->get($trip->id, collect())->pluck('name')->all(),
                'stops' => (int) $trip->stops_count,
                'amount' => (float) $trip->rate,
            ])->all(),
            'linesTotal' => (float) $bill->subtotal,
            'summary' => self::summary($bill),
            'signatures' => self::signatures((int) $bill->id),
        ];
    }

    // title => [name, time] of who pressed that step, both '' while nobody has. Read from the bill's history
    // by the step's label: the status of an event says nothing (a charge is logged with the bill's).
    private static function signatures(int $billId): array
    {
        $label = fn (string $step) => BillFlow::STEPS[$step]['label'];
        $unsigned = array_fill_keys(array_keys(self::SIGNATURES), ['name' => '', 'at' => '']);
        $signatures = $unsigned;

        foreach (Bill::events($billId)->reverse() as $event) {
            if (in_array($event->action, array_map($label, self::STARTS_AGAIN), true)) {
                $signatures = $unsigned;
            }

            foreach (self::SIGNATURES as $title => $step) {
                if ($event->action === $label($step)) {
                    $signatures[$title] = ['name' => trim((string) $event->user_name), 'at' => Carbon::parse($event->created_at)->format('M j, Y h:i A')];
                }
            }
        }

        return $signatures;
    }

    // label, amount (null = left empty) and how the row is drawn. Charges come after VAT: no tax is worked
    // out on them. Withholding is shown, not taken off the total.
    private static function summary(object $bill): array
    {
        $subtotal = (float) $bill->subtotal;
        $tax = fn (string $name, $rate, ?string $code) => $name . ' (' . (float) $rate . '%' . ($code ? ', ' . $code : '') . ')';
        $row = fn (string $label, ?float $amount, string $style = '', string $note = '') => compact('label', 'amount', 'style', 'note');

        $rows = [
            $row('VATable Amount', $bill->is_vat ? $subtotal : 0.0),
            $row('VAT-Exempt Amount', $bill->is_vat ? 0.0 : $subtotal),
            $row($tax('VAT', $bill->vat_rate, $bill->vat_code), (float) $bill->vat_amount),
        ];

        foreach (Bill::charges((int) $bill->id) as $charge) {
            $rows[] = $row(
                ((float) $charge->amount < 0 ? 'Deduction: ' : 'Charge: ') . $charge->description,
                (float) $charge->amount,
                '',
                implode(' · ', array_filter([
                    $charge->incident_type ? 'Incident: ' . Incident::TYPES[$charge->incident_type] : '',
                    (string) $charge->remarks,
                ])),
            );
        }

        $adjustment = (float) $bill->adjustment_amount;

        return [
            ...$rows,
            $row($tax('Withholding', $bill->wtax_rate, $bill->wtax_code), (float) $bill->wtax_amount),
            $row('Total', (float) $bill->total, 'total'),
            $row('Adjustment', $adjustment !== 0.0 ? $adjustment : null, 'adjustment', (string) $bill->adjustment_remarks),
        ];
    }

    // The bytes of an A4 PDF. DejaVu Sans is the built-in font that has a peso sign. Nothing is fetched
    // from anywhere: the logo travels inside the HTML.
    public static function pdf(object $bill): string
    {
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('tempDir', sys_get_temp_dir());
        $options->set('fontCache', storage_path('framework/cache'));

        $pdf = new Dompdf($options);
        $pdf->setPaper('a4');
        $pdf->loadHtml(view('bills.statement', self::data($bill) + ['screen' => false, 'logo' => self::logo()])->render());
        $pdf->render();

        $canvas = $pdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 28, 'Page {PAGE_NUM} of {PAGE_COUNT}',
            $pdf->getFontMetrics()->getFont('DejaVu Sans'), 7, [0.45, 0.45, 0.45]);

        return $pdf->output();
    }

    // The app's logo as a data: address, or null when it cannot be drawn (no GD on this server).
    public static function logo(): ?string
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        $uploaded = Setting::brand()['logo'];
        $path = $uploaded ? Storage::disk('public')->path($uploaded) : public_path('images/logo-email.png');

        return is_file($path) ? 'data:' . mime_content_type($path) . ';base64,' . base64_encode(file_get_contents($path)) : null;
    }

    // Write the .xlsx to a temporary file and return its path. Text is always stored as text, so a name
    // starting with "=" is never run as a formula.
    public static function excel(object $bill): string
    {
        $data = self::data($bill);
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Billing');

        $text = fn (string $cell, string $value) => $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
        $amount = function (string $cell, float $value) use ($sheet) {
            $sheet->setCellValue($cell, $value);
            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(self::PESO_FORMAT);
        };
        $boxed = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '808080']]]];
        $filled = fn (string $rgb) => ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgb]]];

        $text('A1', $data['appName'] . ' - Billing statement');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $at = 3;

        foreach ($data['facts'] as $label => $value) {
            $text('A' . $at, $label);
            $text('B' . $at, $value);
            $sheet->getStyle('A' . $at++)->getFont()->setBold(true);
        }

        $head = ++$at;

        foreach (self::COLUMNS as $i => $title) {
            $text(chr(65 + $i) . $head, $title);
        }

        $sheet->getStyle("A{$head}:G{$head}")->applyFromArray(['font' => ['bold' => true]] + $filled('E8E6E1'));

        // One row per store, so each store has its own line; the trip's own columns are merged down beside them.
        foreach ($data['lines'] as $line) {
            $first = $at + 1;
            $at += max(1, count($line['stores']));
            $text('A' . $first, $line['date']);
            $text('B' . $first, $line['plate']);
            $text('C' . $first, $line['type']);
            $text('D' . $first, $line['depot']);
            $sheet->setCellValue('F' . $first, $line['stops']);
            $amount('G' . $first, $line['amount']);

            foreach ($line['stores'] as $i => $store) {
                $text('E' . ($first + $i), $store);
            }

            if ($at > $first) {
                foreach (['A', 'B', 'C', 'D', 'F', 'G'] as $column) {
                    $sheet->mergeCells("{$column}{$first}:{$column}{$at}");
                }
            }
        }

        $at++;
        $sheet->mergeCells("A{$at}:F{$at}");
        $text('A' . $at, 'TOTAL');
        $sheet->getStyle('A' . $at)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $amount('G' . $at, $data['linesTotal']);
        $sheet->getStyle("A{$at}:G{$at}")->getFont()->setBold(true);

        $sheet->getStyle("A{$head}:G{$at}")->applyFromArray($boxed);
        $sheet->getStyle("A{$head}:G{$at}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
        $sheet->getStyle("E{$head}:E{$at}")->getAlignment()->setWrapText(true);

        $at++;
        $first = $at + 1;

        foreach ($data['summary'] as $row) {
            $at++;
            $sheet->mergeCells("A{$at}:F{$at}");
            $text('A' . $at, $row['label'] . ($row['note'] !== '' ? ' - ' . $row['note'] : ''));
            $sheet->getStyle('A' . $at)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setWrapText(true);

            if ($row['amount'] !== null) {
                $amount('G' . $at, $row['amount']);
            }

            if ($row['style'] === 'total') {
                $sheet->getStyle("A{$at}:G{$at}")->getFont()->setBold(true);
            } elseif ($row['style'] === 'adjustment') {
                $sheet->getStyle("A{$at}:G{$at}")->applyFromArray($filled('FFF2CC'));
            }
        }

        $sheet->getStyle("A{$first}:G{$at}")->applyFromArray($boxed);

        // Three boxes side by side: the title, room to sign, and the name and time on a line.
        $top = $at + 2;

        foreach (array_map(null, [['A', 'B'], ['C', 'E'], ['F', 'G']], array_keys($data['signatures']), array_values($data['signatures'])) as [[$from, $to], $title, $signed]) {
            foreach ([mb_strtoupper($title), '', trim($signed['name'] . ' ' . $signed['at'])] as $i => $value) {
                $line = $top + $i;
                $sheet->mergeCells("{$from}{$line}:{$to}{$line}");
                $text($from . $line, $value);
            }

            $sheet->getStyle($from . $top)->getFont()->setBold(true);
            // The name and time sit on a line, as on paper.
            $sheet->getStyle("{$from}" . ($top + 2) . ":{$to}" . ($top + 2))->applyFromArray(['borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '1A1A1A']]]]);
            $sheet->getStyle("{$from}{$top}:{$to}" . ($top + 2))->applyFromArray(['borders' => ['outline' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '808080']]]]);
        }

        $sheet->getRowDimension($top + 1)->setRowHeight(30);

        $note = $top + 4;
        $sheet->mergeCells("A{$note}:G{$note}");
        $text('A' . $note, 'This is a system-generated document.');
        $sheet->getStyle('A' . $note)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A' . $note)->getFont()->setItalic(true)->setSize(8)->getColor()->setRGB('666666');

        foreach (['A' => 15, 'B' => 24, 'C' => 13, 'D' => 16, 'E' => 46, 'F' => 8, 'G' => 18] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        // Printed from Excel it fits the width of an A4 page.
        $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToWidth(1)->setFitToHeight(0);

        $path = tempnam(sys_get_temp_dir(), 'bill');
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return $path;
    }
}
