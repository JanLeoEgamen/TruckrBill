<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesToTrucker;
use App\Models\Setting;
use App\Models\Trip;
use App\Support\MapPins;
use App\Support\RuleViolation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;

// A trip's tracking link: whoever holds it follows the trip without signing in. `show` is that
// public page; `store` and `destroy` turn the link on and off from the trip page.
class TripTrackingController extends Controller implements HasMiddleware
{
    use ScopesToTrucker;

    public static function middleware(): array
    {
        return [new Middleware('permission:share trips', only: ['store', 'destroy'])];
    }

    // No sign in: only what is picked out here reaches the page. Never a price, pay, a person's
    // name, the signature, a file, a note or an incident.
    public function show(string $token)
    {
        $trip = Trip::findByShareToken($token);
        abort_if(! $trip || Trip::shareEnded($trip), 404);

        // Where it is, in words for someone outside: a decline or a rate request is between us
        // and the trucker, so it still reads "Scheduled".
        [$status, $label, $at] = match ($trip->status) {
            'confirmed' => ['confirmed', 'Confirmed', 1],
            'dispatched' => ['dispatched', 'On the road', 2],
            'closed' => ['closed', 'Completed', 4],
            'cancelled' => ['cancelled', 'Cancelled', -1],
            default => ['pending', 'Scheduled', 0],
        };

        // The stores as pins, when both switches in System Configuration allow it. No depot: it is not for strangers.
        $maps = Setting::maps();
        $pins = $maps['enabled'] && $maps['public'] && $status !== 'cancelled'
            ? MapPins::forTrip($trip, Trip::stops((int) $trip->id), false)
            : null;

        // Where the truck is, only when an admin allowed it for the link too: rounded to about 100 m, no trail, and only
        // while it is on the road (MapPins::withLive).
        if ($pins && Setting::live()['enabled'] && Setting::live()['public']) {
            $pins = MapPins::withLive($pins, $trip, false, true);
        }

        return response()->view('trips.track', [
            'maps' => $maps,
            'mapPins' => $pins,
            'plate' => $trip->plate_number,
            'truckType' => $trip->truck_type,
            'depot' => $trip->depot_name,
            'date' => $trip->delivery_date,
            'callTime' => $trip->call_time,
            'status' => $status,
            'label' => $label,
            'at' => $at,
            'dispatchedAt' => in_array($status, ['dispatched', 'closed'], true) ? $trip->dispatched_at : null,
            'closedAt' => $status === 'closed' ? $trip->closed_at : null,
            // A cancelled trip delivers nothing, so it lists no store.
            'stops' => ($status === 'cancelled' ? collect() : Trip::stops((int) $trip->id))->map(fn (object $stop) => (object) [
                'name' => $stop->store_name,
                'place' => collect([$stop->city, $stop->province])->filter()->implode(', '),
                'result' => $stop->result,
            ]),
        ])->withHeaders([
            // The address is the key: keep it out of search engines, shared caches and referrers.
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function store(Request $request, $id)
    {
        $this->trip($request, (int) $id);

        try {
            Trip::change((int) $id, array_keys(Trip::STATUSES), function (object $locked) {
                if ($locked->status === 'cancelled' || Trip::shareEnded($locked)) {
                    throw new RuleViolation('This trip is over, so there is nothing to follow.');
                }

                // A second press keeps the link already given out.
                if (! $locked->share_token) {
                    Trip::update((int) $locked->id, ['share_token' => Str::random(40)]);
                }
            });
        } catch (RuleViolation $violation) {
            return back()->withErrors(['trip' => $violation->getMessage()]);
        }

        return back()->with('success', 'Tracking link created.');
    }

    public function destroy(Request $request, $id)
    {
        $this->trip($request, (int) $id);

        Trip::update((int) $id, ['share_token' => null]);

        return back()->with('success', 'Tracking link turned off.');
    }

    private function trip(Request $request, int $id): object
    {
        $trip = Trip::find($id) ?? abort(404);
        $this->ensureOwn($request->user(), 'view trips', $trip);

        return $trip;
    }
}
