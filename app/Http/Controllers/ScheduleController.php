<?php

namespace App\Http\Controllers;

use App\Models\ScheduleDraft;
use App\Support\Notifier;
use App\Support\RuleViolation;
use App\Support\ScheduleImport;
use App\Support\ServerTable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

// Step 1 and 2: upload the schedule, look at what the app made of it, then submit and tell the truckers.
// A single trip can also be added by hand (createTrip / storeTrip).
class ScheduleController extends Controller implements HasMiddleware
{
    public const MAX_STOPS = 100;

    public static function middleware(): array
    {
        return [new Middleware('permission:upload trips')];
    }

    public function create(Request $request)
    {
        $token = (string) $request->query('preview', '');
        $rows = $token === '' ? null : Cache::get($this->cacheKey($request, $token));
        $userId = (int) $request->user()->id;
        // The draft this preview was opened from, when it is the person's own: saving updates it, submitting uses it up.
        $draft = $rows && $request->integer('draft') > 0 && ScheduleDraft::findFor($request->integer('draft'), $userId) ? $request->integer('draft') : null;

        return view('trips.upload', [
            'token' => $rows ? $token : null,
            'rows' => $rows ? ScheduleImport::check($rows) : [],
            'draft' => $draft,
            'drafts' => $rows ? [] : ScheduleDraft::listFor($userId),
            // The depot boxes of the editable preview suggest these.
            'depots' => $rows ? DB::table('depots')->whereNull('deleted_at')->orderBy('name')->pluck('name')->all() : [],
        ]);
    }

    public function template()
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ScheduleImport::COLUMNS, ',', '"', '');
            fputcsv($out, [now()->addDay()->format('m/d/Y'), 'STA ROSA', 'ABC 1234', '6:00 AM', '', '110', '30380', '10000675', '', '', '', '', ''], ',', '"', '');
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
        // What the file was called, for the name of a draft.
        Cache::put($this->cacheKey($request, $token) . '.name', $request->file('file')->getClientOriginalName(), now()->addHour());

        return redirect()->route('schedule.create', ['preview' => $token]);
    }

    // Fix the preview in place: the rows the person changed, and the ones they took out, replace what the cache
    // holds. Nothing is saved as a trip; the page is drawn again and the check runs on the new values.
    public function updateRows(Request $request)
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:40'],
            'draft' => ['nullable', 'integer'],
            'rows' => ['nullable', 'array', 'max:' . ScheduleImport::MAX_ROWS],
            'rows.*' => ['array'],
            'rows.*.delivery_date' => ['nullable', 'string', 'max:30'],
            'rows.*.depot' => ['nullable', 'string', 'max:100'],
            'rows.*.plate_number' => ['nullable', 'string', 'max:30'],
            'rows.*.trip_number' => ['nullable', 'string', 'max:20'],
            'rows.*.store_code' => ['nullable', 'string', 'max:30'],
            'remove' => ['nullable', 'array', 'max:' . ScheduleImport::MAX_ROWS],
            'remove.*' => ['integer'],
        ]);

        $key = $this->cacheKey($request, $validated['token']);
        $rows = Cache::get($key);

        if (! $rows) {
            return redirect()->route('schedule.create')->withErrors(['file' => 'The preview expired. Upload the file again.']);
        }

        $back = fn () => redirect()->route('schedule.create', array_filter(['preview' => $validated['token'], 'draft' => $validated['draft'] ?? null]));
        $changes = $validated['rows'] ?? [];
        $remove = $validated['remove'] ?? [];
        $edited = ScheduleImport::edit($rows, $changes, $remove);

        if ($edited === []) {
            return $back()->withErrors(['file' => 'A schedule needs at least one row. Upload another file to start over.']);
        }

        // Counted as stops, the way the page shows them: copies of one stop are one row.
        $before = collect(ScheduleImport::check($rows))->where('repeat', false)->count();
        $checked = collect(ScheduleImport::check($edited))->where('repeat', false);
        $removed = $before - $checked->count();
        $fixing = $checked->where('ok', false)->count();

        Cache::put($key, $edited, now()->addHour());

        // The file's name (for a draft) lives as long as the rows do.
        if ($name = Cache::get($key . '.name')) {
            Cache::put($key . '.name', $name, now()->addHour());
        }

        $said = [];

        if ($changes !== []) {
            $said[] = count($changes) . (count($changes) === 1 ? ' row' : ' rows') . ' updated.';
        }

        if ($removed > 0) {
            $said[] = $removed . ($removed === 1 ? ' row' : ' rows') . ' removed.';
        }

        $said[] = $fixing > 0 ? $fixing . ($fixing === 1 ? ' row still needs' : ' rows still need') . ' fixing.' : 'Everything checks out.';

        return $back()->with('success', implode(' ', $said));
    }

    public function store(Request $request)
    {
        $validated = $request->validate(['token' => ['required', 'string', 'max:40'], 'draft' => ['nullable', 'integer']]);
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

        // A draft this was opened from is used up.
        if (! empty($validated['draft'])) {
            ScheduleDraft::remove((int) $validated['draft'], (int) $request->user()->id);
        }

        $outside = $this->tellTruckers($made);
        $total = array_sum($made);

        return redirect()->route('trips.index', ['status' => $outside === [] ? 'confirmed' : 'pending'])
            ->with('success', $total . ($total === 1 ? ' trip' : ' trips') . ' saved' . ($outside === [] ? '.' : ' and the truckers were told.'))
            ->with('celebrate', 'schedule-saved');
    }

    // Keep the checked file for later. Rows with problems are kept too: a draft is work in progress, and the
    // check runs again when it is opened.
    public function saveDraft(Request $request)
    {
        $validated = $request->validate(['token' => ['required', 'string', 'max:40'], 'draft' => ['nullable', 'integer']]);
        $key = $this->cacheKey($request, $validated['token']);
        $rows = Cache::get($key);

        if (! $rows) {
            return redirect()->route('schedule.create')->withErrors(['file' => 'The preview expired. Upload the file again.']);
        }

        $userId = (int) $request->user()->id;
        $id = ! empty($validated['draft']) ? (int) $validated['draft'] : null;
        $isNew = $id === null || ! ScheduleDraft::findFor($id, $userId);

        if ($isNew && ScheduleDraft::count($userId) >= ScheduleDraft::MAX_PER_USER) {
            return redirect()->route('schedule.create', ['preview' => $validated['token']])
                ->withErrors(['file' => 'You already have ' . ScheduleDraft::MAX_PER_USER . ' drafts. Submit or delete one first.']);
        }

        $name = (string) (Cache::get($key . '.name') ?: 'Schedule draft');
        ScheduleDraft::put($userId, mb_substr($name, 0, 150), $rows, $id);

        return redirect()->route('schedule.create')->with('success', 'Draft saved. Open it from this page when you are ready to submit.');
    }

    // Put a draft back in front of the person, checked again against today's master data.
    public function openDraft(Request $request, $id)
    {
        $userId = (int) $request->user()->id;
        $draft = ScheduleDraft::findFor((int) $id, $userId);

        if (! $draft) {
            abort(404);
        }

        $token = Str::random(24);
        Cache::put($this->cacheKey($request, $token), json_decode($draft->rows, true), now()->addHour());
        Cache::put($this->cacheKey($request, $token) . '.name', $draft->name, now()->addHour());

        return redirect()->route('schedule.create', ['preview' => $token, 'draft' => (int) $id]);
    }

    public function destroyDraft(Request $request, $id)
    {
        if (! ScheduleDraft::remove((int) $id, (int) $request->user()->id)) {
            abort(404);
        }

        return redirect()->route('schedule.create')->with('success', 'Draft deleted.');
    }

    // Add one trip by hand: the same rows a CSV makes (one per store), so the rate, the checks and the
    // internal trucks work as they do for an upload. The form is saved at once; the trip page shows the rate.
    public function createTrip()
    {
        $trucks = DB::table('trucks')
            ->join('truckers', 'truckers.id', '=', 'trucks.trucker_id')
            ->leftJoin('truck_types', 'truck_types.id', '=', 'trucks.truck_type_id')
            ->whereNull('trucks.deleted_at')
            ->orderBy('trucks.plate_number')
            ->get(['trucks.id', 'trucks.plate_number', 'truckers.company_name', 'truckers.fleet', 'truck_types.name as type_name']);

        return view('trips.create', [
            'depots' => DB::table('depots')->whereNull('deleted_at')->orderBy('name')->pluck('name', 'id')->all(),
            'trucks' => $trucks,
        ]);
    }

    // The Stores boxes of Add trip suggest stores while someone types (a few at a time: the list holds
    // thousands, so it is searched here, never sent whole). Every word must match the code, name, city
    // or province. An empty search gives the first stores by name, so the box opens like a dropdown.
    public function stores(Request $request)
    {
        return self::lookupStores($request);
    }

    // The one search behind every store box (Add trip, and Add stop on a trip, which is gated by its own permission).
    public static function lookupStores(Request $request)
    {
        // The page may be showing a flash message that has not been read yet.
        $request->session()->reflash();

        // `codes` (comma separated) is the exact lookup behind the name shown under each box: a pasted or
        // restored list has no search to learn the names from. One query, however many codes.
        if ($request->query->has('codes')) {
            $codes = array_slice(array_values(array_unique(array_filter(array_map('trim', explode(',', mb_substr((string) $request->query('codes', ''), 0, 5000)))))), 0, self::MAX_STOPS);

            return response()->json(DB::table('stores')->whereNull('deleted_at')->whereIn('code', $codes)->get(['code', 'name', 'city', 'province']));
        }

        $words = array_slice(preg_split('/\s+/', mb_substr(trim((string) $request->query('q', '')), 0, 60), -1, PREG_SPLIT_NO_EMPTY), 0, 6);

        $query = DB::table('stores')->whereNull('deleted_at');

        ServerTable::search($query, $words, ['code', 'name', 'city', 'province']);

        return response()->json($query->orderBy('name')->limit(20)->get(['code', 'name', 'city', 'province']));
    }

    public function storeTrip(Request $request)
    {
        $existing = fn (string $table) => Rule::exists($table, 'id')->whereNull('deleted_at');

        $data = $request->validate([
            'delivery_date' => ['required', 'date_format:Y-m-d'],
            'depot_id' => ['required', 'integer', $existing('depots')],
            'truck_id' => ['required', 'integer', $existing('trucks')],
            'call_time' => ['nullable', 'string', 'max:20'],
            'trip_number' => ['nullable', 'string', 'max:20'],
            'total_boxes' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'total_pcs' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'helper' => ['nullable', 'string', 'max:150'],
            'store_codes' => ['required', 'string', 'max:5000'],
        ]);

        // Codes may be typed one per line, or split by spaces, commas or semicolons.
        $codes = array_slice(array_values(array_unique(preg_split('/[\s,;]+/', trim($data['store_codes']), -1, PREG_SPLIT_NO_EMPTY))), 0, self::MAX_STOPS + 1);

        if (count($codes) > self::MAX_STOPS) {
            return back()->withInput()->withErrors(['store_codes' => 'A trip can have up to ' . self::MAX_STOPS . ' stops.']);
        }

        $depot = DB::table('depots')->where('id', $data['depot_id'])->value('name');
        $plate = DB::table('trucks')->where('id', $data['truck_id'])->value('plate_number');

        // No number typed: this is the truck's next trip of the day (2nd, 3rd ...), not a refusal.
        $tripNumber = trim((string) ($data['trip_number'] ?? ''));

        if ($tripNumber === '') {
            $tripNumber = (string) (1 + DB::table('trips')->where('truck_id', $data['truck_id'])
                ->whereBetween('delivery_date', [$data['delivery_date'], $data['delivery_date'] . ' 23:59:59'])
                ->where('status', '!=', 'cancelled')->count());
        }

        $rows = [];

        foreach ($codes as $index => $code) {
            $rows[] = [
                'delivery_date' => $data['delivery_date'], 'depot' => $depot, 'plate_number' => $plate,
                'call_time' => trim((string) ($data['call_time'] ?? '')), 'trip_number' => $tripNumber,
                'total_boxes' => (string) ($data['total_boxes'] ?? ''), 'pcs' => (string) ($data['total_pcs'] ?? ''),
                'store_code' => $code, 'store_name' => '', 'store_address' => '', 'location' => '', 'driver' => '',
                'helper' => trim((string) ($data['helper'] ?? '')), 'line' => $index + 1,
            ];
        }

        // Each wrong thing is said once, beside the field to fix.
        $checked = ScheduleImport::check($rows);
        $errors = [];

        if ($unknown = collect($checked)->where('problem', 'Unknown store code')->pluck('store_code')->all()) {
            $errors['store_codes'] = 'There is no store with the code ' . implode(', ', $unknown) . '.';
        }

        if (collect($checked)->contains('problem', 'Truck already scheduled that day')) {
            $errors['truck_id'] = 'That truck already has a trip with that trip number that day. Use the next trip number.';
        }

        if (collect($checked)->contains('problem', 'Same trip already scheduled')) {
            $errors['store_codes'] = 'That truck already has this same trip (same day, depot and stores).';
        }

        if ($errors === [] && ($other = collect($checked)->firstWhere('ok', false))) {
            $errors['truck_id'] = $other['problem'] . '.';
        }

        if ($errors !== []) {
            return back()->withInput()->withErrors($errors);
        }

        try {
            $saved = ScheduleImport::save($rows);
        } catch (RuleViolation $violation) {
            return back()->withInput()->withErrors(['truck_id' => $violation->getMessage()]);
        }

        $outside = $this->tellTruckers($saved['made']);

        return redirect()->route('trips.show', $saved['ids'][0])
            ->with('success', 'Trip added' . ($outside === [] ? '.' : ' and the trucker was told.'))
            ->with('celebrate', 'trip-added');
    }

    // Tell each outside trucker how many trips they have to confirm. [trucker_id => count] in, those told out.
    private function tellTruckers(array $made): array
    {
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

        return $outside;
    }

    private function cacheKey(Request $request, string $token): string
    {
        return 'schedule.preview.' . $request->user()->id . '.' . $token;
    }
}
