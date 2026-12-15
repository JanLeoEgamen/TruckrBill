<?php

namespace App\Http\Controllers;

use App\Models\CrewPayReport;
use App\Models\Setting;
use App\Support\PayPeriod;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;

// The pay of our own drivers and helpers for a pay period, on screen and as an Excel file.
class CrewPayController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:view crew-pay')];
    }

    public function index(Request $request)
    {
        [$from, $to, $period] = $this->days($request);
        $trips = CrewPayReport::trips($from, $to);
        $next = PayPeriod::range($period, Carbon::parse($to)->addDay());

        return view('crew-pay.index', [
            'from' => $from,
            'to' => $to,
            'period' => $period,
            'previous' => PayPeriod::range($period, Carbon::parse($from)->subDay()),
            // A period that has not begun holds no closed trips.
            'next' => $next[0] <= today()->toDateString() ? $next : null,
            'trips' => $trips,
            'people' => CrewPayReport::people($trips),
        ]);
    }

    public function download(Request $request)
    {
        [$from, $to] = $this->days($request);
        $trips = CrewPayReport::trips($from, $to);

        $rows = [['Crew pay, ' . $from . ' to ' . $to], [], ['Name', 'Role', 'Trips', 'Pay']];

        foreach (CrewPayReport::people($trips) as $person) {
            $rows[] = [$person['name'], $person['role'], $person['trips'], $person['amount']];
        }

        $rows[] = [];
        $rows[] = ['Delivery date', 'Plate', 'Depot', 'Driver', 'Driver pay', 'Helpers', 'Crew pay', 'Total'];

        foreach ($trips as $trip) {
            $rows[] = [
                substr($trip->delivery_date, 0, 10), $trip->plate_number, $trip->depot_name, (string) $trip->driver_name,
                $trip->amounts['driver'] ?? 'Not set', (string) $trip->helper, $trip->amounts['crew'] ?? 'Not set', $trip->amounts['total'] ?? 'Not set',
            ];
        }

        return response()->download(Xlsx::write($rows), 'crew-pay_' . $from . '_' . $to . '.xlsx')->deleteFileAfterSend();
    }

    // The days asked for, else the last pay period that is over, of the length asked for or the one
    // in System Configuration. [from, to, period], the days as Y-m-d.
    private function days(Request $request): array
    {
        $period = (string) $this->queryText($request, 'period');
        $period = isset(Setting::PAY_PERIODS[$period]) ? $period : Setting::payPeriod();

        $from = $this->queryDate($request, 'from');
        $to = $this->queryDate($request, 'to');

        if ($from === null) {
            [$from, $end] = PayPeriod::lastEnded($period);
        } else {
            [, $end] = PayPeriod::range($period, Carbon::parse($from));
        }

        return [$from, max($from, $to ?? $end), $period];
    }
}
