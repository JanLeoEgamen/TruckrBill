<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesToTrucker;
use App\Models\StopDocument;
use App\Models\StopFileType;
use App\Models\Trip;
use App\Support\RuleViolation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// The files of a stop. The trip page sends and removes them in the background, so the delivery
// answers being given on the same page are not lost, and then asks for that stop's list again.
class StopDocumentController extends Controller implements HasMiddleware
{
    use ScopesToTrucker;

    private const NOT_CONFIRMED = 'Files can be added or removed once the trip is confirmed.';

    public static function middleware(): array
    {
        return [
            new Middleware('permission:view trips|confirm trips', only: ['index', 'show']),
            new Middleware('permission:manage trips|dispatch trips', only: ['store', 'destroy']),
        ];
    }

    // The list of one stop, as HTML.
    public function index(Request $request, $id, $stop)
    {
        $trip = $this->tripWithStop($request, (int) $id, (int) $stop);

        return view('trips.partials.stop-documents', [
            'trip' => $trip,
            'stopId' => (int) $stop,
            'types' => $this->typesOf((int) $stop),
            'documents' => StopDocument::forStops([(int) $stop])->get((int) $stop, collect()),
        ]);
    }

    // One file a request: a big pick never runs into PHP's post_max_size, and a refused file is named.
    public function store(Request $request, $id, $stop)
    {
        $trip = $this->tripWithStop($request, (int) $id, (int) $stop);

        if (! in_array($trip->status, StopDocument::TRIP_STATUSES, true)) {
            return $this->errorResponse(self::NOT_CONFIRMED, 422);
        }

        $file = $request->validate(
            ['document' => ['required', 'file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:8192'], 'file_type_id' => ['nullable', 'integer']],
            ['document.uploaded' => 'The file is larger than this server accepts.'],
            ['document' => 'file'],
        )['document'];

        $path = $file->store('stop-documents', 'local');

        try {
            // The trip is locked, so two uploads at once cannot pass the limit together.
            Trip::change((int) $id, StopDocument::TRIP_STATUSES, function () use ($request, $stop, $path, $file) {
                $types = $this->typesOf((int) $stop);
                $typeId = null;

                // A file added as one of the kinds the store's sale type asks for counts towards that kind, up to its number.
                $type = $request->filled('file_type_id') ? $types->firstWhere('id', (int) $request->input('file_type_id')) : null;

                if ($request->filled('file_type_id') && ! $type) {
                    throw new RuleViolation('That kind of file is not asked for on this store.');
                }

                if ($type) {
                    if (StopDocument::countOfType((int) $stop, (int) $type->id) >= (int) $type->files) {
                        throw new RuleViolation($type->name . ' takes up to ' . $type->files . ' ' . ($type->files == 1 ? 'file' : 'files') . '. Remove one first.');
                    }

                    $typeId = (int) $type->id;
                } elseif (StopDocument::countUntyped((int) $stop) >= StopDocument::MAX) {
                    // Any other file (a cancelled store's proof, or a store with no kinds set) takes up to ten. It never counts as a kind:
                    // a Served store still needs every kind in full when the trip closes.
                    throw new RuleViolation('A stop takes up to ' . StopDocument::MAX . ' files. Remove one first.');
                }

                StopDocument::create((int) $stop, $path, Str::limit($file->getClientOriginalName(), 147), (int) $request->user()->id, $typeId);
            });
        } catch (RuleViolation $violation) {
            Storage::disk('local')->delete($path);

            return $this->errorResponse($violation->getMessage(), 422);
        }

        return $this->successResponse('File added.');
    }

    public function show(Request $request, $id, $stop, $document)
    {
        $this->tripWithStop($request, (int) $id, (int) $stop);
        $file = StopDocument::find((int) $stop, (int) $document);
        abort_unless($file && Storage::disk('local')->exists($file->path), 404);

        // ?download=1 saves it instead of opening it in the browser (the Download button of the Files and note window).
        if ($request->boolean('download')) {
            return Storage::disk('local')->download($file->path, $file->name);
        }

        return Storage::disk('local')->response($file->path, $file->name);
    }

    // Once the trip is billed its papers are what Finance paid on: only Logistics takes one off.
    public function destroy(Request $request, $id, $stop, $document)
    {
        $trip = $this->tripWithStop($request, (int) $id, (int) $stop);
        $file = StopDocument::find((int) $stop, (int) $document) ?? abort(404);

        // A trip given to another truck waits for a new yes; its files stay, untouched, until then.
        if (! in_array($trip->status, StopDocument::TRIP_STATUSES, true)) {
            return $this->errorResponse(self::NOT_CONFIRMED, 422);
        }

        if ($trip->bill_id && ! $request->user()->can('manage trips')) {
            return $this->errorResponse('This trip is on a bill. Ask Logistics to remove the file.', 422);
        }

        StopDocument::delete((int) $file->id);
        Storage::disk('local')->delete($file->path);

        return $this->successResponse('File removed.');
    }

    // The file types its store's sale type asks for (empty = any file goes). The caller has checked the stop is on the trip.
    private function typesOf(int $stopId): \Illuminate\Support\Collection
    {
        $store = DB::table('trip_stops')->join('stores', 'stores.id', '=', 'trip_stops.store_id')->where('trip_stops.id', $stopId)
            ->first(['stores.sale_type', 'stores.counter_type', 'stores.is_mother_account']);

        return $store ? StopFileType::forStop($store) : collect();
    }

    // 404 for another company's trip, and for a stop that is not on this one.
    private function tripWithStop(Request $request, int $id, int $stopId): object
    {
        $trip = Trip::find($id) ?? abort(404);
        $this->ensureOwn($request->user(), 'view trips', $trip);
        abort_unless(DB::table('trip_stops')->where('id', $stopId)->where('trip_id', $id)->exists(), 404);

        return $trip;
    }
}
