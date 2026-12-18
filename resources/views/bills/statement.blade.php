{{-- A bill on paper (App\Support\BillStatement): opened in its own tab to print, and turned into the PDF.
     Tables only, since the PDF library has no flexbox. Always black on white, whatever the theme. --}}
@php($money = [\App\Support\BillStatement::class, 'money'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Billing') }} {{ $bill->number }}</title>
    <style>
        @page { margin: 14mm 12mm 16mm; }
        body { margin: 0; background: #fff; color: #1a1a1a; font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 9pt; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 4px 6px; vertical-align: top; text-align: left; }
        h1 { margin: 0; font-size: 14pt; }
        .muted { color: #666; }
        .num { text-align: right; white-space: nowrap; }
        .head td { padding: 0 0 8px; vertical-align: middle; }
        .head img { width: 34px; height: 34px; }
        .facts { margin-bottom: 10px; }
        .facts td { padding: 1px 6px 1px 0; }
        .facts .label { width: 95px; color: #666; }
        .lines th, .lines td, .summary td { border: 1px solid #999; }
        .lines th { background: #e8e6e1; font-size: 8pt; }
        .lines tr { page-break-inside: avoid; }
        .summary { margin-top: 12px; page-break-inside: avoid; }
        .summary .label { text-align: right; font-weight: bold; }
        .summary .amount { width: 130px; white-space: nowrap; }
        .summary .note { display: block; font-weight: normal; font-size: 7.5pt; color: #555; }
        .summary .total td { font-size: 11pt; font-weight: bold; }
        .summary .adjustment td { background: #fff2cc; }
        .lines-total td { font-weight: bold; }
        /* One line per store: the cell has no padding so the lines run edge to edge, each store pads itself. */
        .lines td.stores { padding: 0; }
        .store { padding: 4px 6px; }
        .store + .store { border-top: 1px solid #999; }
        .signatures { margin-top: 18px; table-layout: fixed; page-break-inside: avoid; }
        .signatures td { border: 1px solid #999; padding: 8px 10px; }
        /* Room to sign, then the name and time on a line. The title says what the box is. */
        .footnote { margin: 14px 0 0; text-align: center; font-size: 7.5pt; font-style: italic; color: #666; }
        .signatures .signed { margin-top: 34px; padding-bottom: 3px; border-bottom: 1px solid #1a1a1a; font-size: 8pt; }
        @if ($screen)
        .sheet { max-width: 190mm; margin: 0 auto; padding: 16px; }
        .bar { margin-bottom: 14px; text-align: right; }
        .bar button { min-height: 40px; padding: 0 20px; border: 1px solid #999; border-radius: 999px; background: #fff; color: #1a1a1a; font: inherit; font-weight: bold; cursor: pointer; }
        @media print {
            .bar { display: none; }
            .sheet { max-width: none; padding: 0; }
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
        @endif
    </style>
</head>
<body>
<div class="sheet">
    @if ($screen)
        <div class="bar"><button type="button" onclick="window.print()">{{ __('Print') }}</button></div>
    @endif

    <table class="head">
        <tr>
            @if ($logo)
                <td style="width: 42px"><img src="{{ $logo }}" alt=""></td>
            @endif
            <td><h1>{{ $appName }}</h1><span class="muted">{{ __('Billing statement') }}</span></td>
            <td class="num muted">{{ __('Made on') }} {{ now()->format('M j, Y g:i A') }}</td>
        </tr>
    </table>

    <table class="facts">
        @foreach ($facts as $label => $value)
            <tr><td class="label">{{ __($label) }}</td><td>{{ $value }}</td></tr>
        @endforeach
    </table>

    <table class="lines">
        <thead>
            <tr>
                @foreach (\App\Support\BillStatement::COLUMNS as $column)
                    <th @class(['num' => in_array($column, ['Stops', 'Amount'], true)])>{{ __($column) }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($lines as $line)
                <tr>
                    <td style="white-space: nowrap">{{ $line['date'] }}</td>
                    <td>{{ $line['plate'] }}</td>
                    <td>{{ $line['type'] }}</td>
                    <td>{{ $line['depot'] }}</td>
                    <td class="stores">
                        @foreach ($line['stores'] as $store)
                            <div class="store">{{ $store }}</div>
                        @endforeach
                    </td>
                    <td class="num">{{ $line['stops'] }}</td>
                    <td class="num">{{ $money($line['amount']) }}</td>
                </tr>
            @empty
                <tr><td colspan="7">{{ __('No trips on this bill. See the history for what was on it.') }}</td></tr>
            @endforelse
            <tr class="lines-total">
                <td colspan="6" class="num">{{ __('TOTAL') }}</td>
                <td class="num">{{ $money($linesTotal) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="summary">
        @foreach ($summary as $row)
            <tr class="{{ $row['style'] }}">
                <td class="label">
                    {{ $row['label'] }}
                    @if ($row['note'] !== '')
                        <span class="note">{{ $row['note'] }}</span>
                    @endif
                </td>
                <td class="amount">{{ $row['amount'] === null ? '' : $money($row['amount']) }}</td>
            </tr>
        @endforeach
    </table>

    <table class="signatures">
        <tr>
            @foreach ($signatures as $title => $signed)
                <td>
                    <strong>{{ mb_strtoupper(__($title)) }}</strong>
                    {{-- A long name pushes the whole time to the next line, never half of it. --}}
                    <div class="signed">{{ $signed['name'] }} <span style="white-space: nowrap">{{ $signed['at'] }}</span>&nbsp;</div>
                </td>
            @endforeach
        </tr>
    </table>

    <p class="footnote">{{ __('This is a system-generated document.') }}</p>
</div>

@if ($screen)
    {{-- Opened with "Print", so the print window comes up by itself. --}}
    <script>window.addEventListener('load', () => window.print());</script>
@endif
</body>
</html>
