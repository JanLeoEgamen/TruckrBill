<?php

namespace App\Http\Controllers;

use App\Support\Notifier;
use App\Support\RuleViolation;
use App\Support\ScheduleImport;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Step 1 and 2: upload the schedule, look at what the app made of it, then submit and tell the truckers.
class ScheduleController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:upload trips')];
    }

    public function create(Request $request)
    {
        $token = (string) $request->query('preview', '');
        $rows = $token === '' ? null : Cache::get($this->cacheKey($request, $token));

        return view('trips.upload', [
            'token' => $rows ? $token : null,
            'rows' => $rows ? ScheduleImport::check($rows) : [],
        ]);
    }

    public function template()
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ScheduleImport::COLUMNS, ',', '"', '');
            fputcsv($out, [now()->addDay()->format('n/j/Y'), 'STA ROSA', 'ABC 1234', '6:00 AM', '', '110', '30380', '10000675', '', '', '', '', ''], ',', '"', '');
            fclose($out);
        }, 'schedule_template.csv', ['Content-Type' => 'text/csv']);
    }

    // Read the file and keep its rows for an hour; nothing is saved yet.
    public function preview(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);

        try {
            $rows = ScheduleImport::read($request->file('file')->getRealPath());
        } catch (RuleViolation $violation) {
            return back()->withErrors(['file' => $violation->getMessage()]);
        }

        $token = Str::random(24);
        Cache::put($this->cacheKey($request, $token), $rows, now()->addHour());

        return redirect()->route('schedule.create', ['preview' => $token]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate(['token' => ['required', 'string', 'max:40']]);
        $key = $this->cacheKey($request, $validated['token']);
        // pull: a double click cannot submit the same preview twice.
        $rows = Cache::pull($key);

        if (! $rows) {
            return redirect()->route('schedule.create')->withErrors(['file' => 'The preview expired. Upload the file again.']);
        }

        try {
            $made = ScheduleImport::create($rows);
        } catch (RuleViolation $violation) {
            Cache::put($key, $rows, now()->addHour());

            return redirect()->route('schedule.create', ['preview' => $validated['token']])->withErrors(['file' => $violation->getMessage()]);
        }

        // Our own trucks are already confirmed: nobody is asked.
        $internal = DB::table('truckers')->whereIn('id', array_keys($made))->where('fleet', 'Internal')->pluck('id')->all();
        $outside = array_diff_key($made, array_flip($internal));

        foreach ($outside as $truckerId => $count) {
            Notifier::work(
                'trip_scheduled',
                ['trucker_id' => (int) $truckerId],
                $count === 1 ? 'You have a new trip' : 'You have ' . $count . ' new trips',
                'Open the schedule to confirm.',
                route('trips.index', ['status' => 'pending'], false),
            );
        }

        $total = array_sum($made);

        return redirect()->route('trips.index', ['status' => $outside === [] ? 'confirmed' : 'pending'])
            ->with('success', $total . ($total === 1 ? ' trip' : ' trips') . ' saved' . ($outside === [] ? '.' : ' and the truckers were told.'));
    }

    private function cacheKey(Request $request, string $token): string
    {
        return 'schedule.preview.' . $request->user()->id . '.' . $token;
    }
}
