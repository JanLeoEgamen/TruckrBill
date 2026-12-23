<?php

namespace App\Http\Controllers;

use App\Models\DriverPass;
use App\Models\Setting;
use App\Models\Trip;
use App\Models\TripPosition;
use App\Support\MapPins;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

// What a driver sees on their phone, with no account: the company's link shows the drivers who have a
// PIN, the driver taps their name and types the PIN, and the phone then keeps its own trips. Public
// (outside `auth`): the secret is the link plus the PIN. The trucker looks after both on My Drivers
// (DriverAccessController). A driver never sees a rate, a bill, pay, a file or a note.
class DriverPassController extends Controller
{
    // The most trips on one page that draw a map (each is a WebGL canvas, and a phone only has so many).
    private const MAPS_MAX = 3;

    public function show(Request $request, string $token)
    {
        $company = DriverPass::companyOfLink($token) ?? abort(404);

        // A phone already signed in for this company does not ask again.
        if ((int) DriverPass::fromRequest($request)?->trucker_id === (int) $company->id) {
            return redirect()->route('driver.trips');
        }

        return $this->noStore(response()->view('driver.login', [
            'company' => $company->company_name,
            'drivers' => DriverPass::pickList((int) $company->id),
            'token' => $token,
        ]));
    }

    public function signIn(Request $request, string $token)
    {
        $company = DriverPass::companyOfLink($token) ?? abort(404);

        // Back to the company page by name, never `back()`: this page sends no referrer, so "back" would
        // be whatever page the session saw last (the service worker's /offline, once).
        $page = redirect()->route('driver.login', $token);

        $form = Validator::make($request->all(), [
            'driver' => ['required', 'integer'],
            'pin' => ['required', 'digits:' . DriverPass::PIN_LENGTH],
        ], [
            'driver.required' => __('Tap your name first.'),
            'pin.required' => __('Type your PIN.'),
            'pin.digits' => __('Your PIN is :digits numbers.', ['digits' => DriverPass::PIN_LENGTH]),
        ]);

        if ($form->fails()) {
            return $page->withErrors($form)->withInput($request->only('driver'));
        }

        $data = $form->validated();

        $driver = DriverPass::signInTarget((int) $company->id, (int) $data['driver']);
        // Someone who is not on the list answers exactly like a wrong PIN.
        $result = $driver ? DriverPass::check((int) $driver->id, $data['pin']) : ['wrong'];

        if ($result[0] === 'ok') {
            Cookie::queue(DriverPass::cookie((int) $driver->id, $result[1]));

            // The flash makes the trips page greet the driver with a green check (shown once).
            return redirect()->route('driver.trips')->with('driver_welcome', true);
        }

        $message = $result[0] === 'locked'
            ? __('Too many wrong tries. Try again in :minutes minutes, or ask your trucker.', ['minutes' => max(1, (int) ceil(now()->diffInSeconds($result[1]) / 60))])
            : __('That name and PIN do not match. Try again, or ask your trucker.');

        return $page->withErrors(['pin' => $message])->withInput($request->only('driver'));
    }

    public function trips(Request $request)
    {
        $driver = DriverPass::fromRequest($request);

        if (! $driver) {
            return $this->noStore(response()->view('driver.closed', [], 401));
        }

        $trips = Trip::forDriver((int) $driver->id);
        $stops = Trip::stopsOf($trips->pluck('id')->all());
        $live = Setting::live();
        $maps = Setting::maps();
        // A map is a WebGL canvas: only the first few trips that are still to drive get one (the others keep their Open in Maps links).
        $mapsLeft = $maps['enabled'] ? self::MAPS_MAX : 0;

        // Only what is picked here reaches the page: never the rate, the pay, the signature, a file or a note.
        $rows = $trips->map(function (object $trip) use ($stops, $live, &$mapsLeft) {
            [$status, $label] = match ($trip->status) {
                'dispatched' => ['dispatched', 'On the road'],
                'closed' => ['closed', 'Completed'],
                'cancelled' => ['cancelled', 'Cancelled'],
                default => ['confirmed', 'Ready'],
            };

            // The stores of the trip as pins: picked fields only (MapPins::forTrip), and never the depot.
            $pins = null;

            if ($mapsLeft > 0 && in_array($status, ['confirmed', 'dispatched'], true)) {
                $pins = MapPins::forTrip($trip, $stops->get($trip->id) ?? collect(), false);
                $mapsLeft--;
            }

            return (object) [
                'id' => (int) $trip->id,
                'pins' => $pins,
                'date' => $trip->delivery_date,
                'plate' => $trip->plate_number,
                'truckType' => $trip->truck_type,
                'depot' => $trip->depot_name,
                'callTime' => $trip->call_time,
                'status' => $status,
                'label' => $label,
                // Start driving and I arrived exist only while the trip is on the road and the switches are on.
                'live' => $live['enabled'] && $status === 'dispatched',
                // Start trip: pressed once while the trip is on the road. Only the time is handed to the page, never the place.
                'canStart' => $live['started'] && $status === 'dispatched' && ! $trip->started_at,
                'startedAt' => $live['started'] ? $trip->started_at : null,
                'stops' => $status === 'cancelled' ? collect() : ($stops->get($trip->id) ?? collect())->map(fn (object $stop) => (object) [
                    'id' => (int) $stop->id,
                    'canArrive' => $live['arrived'] && $status === 'dispatched' && ! $stop->result && ! $stop->arrived_at,
                    'arrivedAt' => $stop->arrived_at,
                    'name' => $stop->store_name,
                    'address' => $stop->address,
                    'place' => collect([$stop->city, $stop->province])->filter()->implode(', '),
                    'result' => $stop->result,
                    'map' => 'https://www.google.com/maps/search/?api=1&query='
                        . rawurlencode(collect([$stop->store_name, $stop->address, $stop->city, $stop->province])->filter()->implode(', ')),
                ]),
            ];
        });

        $done = $rows->where('status', 'closed')->sortByDesc('date')->values();

        return $this->noStore(response()->view('driver.trips', [
            'name' => $driver->name,
            'company' => $driver->company_name,
            'next' => $rows->where('status', '!=', 'closed')->values(),
            'done' => $done,
            'live' => $live,
            'maps' => $maps,
            'notice' => session('driver_notice'),
            'welcome' => (bool) session('driver_welcome'),
            'celebrate' => session('driver_celebrate'),
        ]));
    }

    // The driver's phone reports where the truck is (resources/js/pages/driver-live.js, about once per interval
    // while the driver has pressed Start driving). JSON. Only for the driver's own trip while it is on the road,
    // and only while System Configuration allows it; any other answer tells the phone to stop (`stop`).
    public function position(Request $request, $id)
    {
        $driver = DriverPass::fromRequest($request);

        if (! $driver) {
            return $this->refuse(__('Sign in again.'), 401, true);
        }

        $live = Setting::live();

        if (! $live['enabled']) {
            return $this->refuse(__('Sharing the truck position is turned off.'), 403, true);
        }

        $trip = TripPosition::tripOfDriver((int) $id, (int) $driver->id);

        if (! $trip) {
            return $this->refuse(__('This trip is not on the road for you.'), 409, true);
        }

        $form = Validator::make($request->all(), [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);

        if ($form->fails() || ! MapPins::valid($request->input('latitude'), $request->input('longitude'))) {
            return $this->refuse(__('That position could not be read.'), 422, false);
        }

        $saved = TripPosition::record(
            (int) $trip->id, (int) $driver->id,
            round((float) $request->input('latitude'), 7), round((float) $request->input('longitude'), 7),
            $request->filled('accuracy') ? (int) round((float) $request->input('accuracy')) : null,
            $live['interval'], $live['keep'],
        );

        return $this->noStore(response()->json(['status' => 'success', 'message' => __('Position sent.'), 'saved' => $saved, 'every' => $live['interval']]));
    }

    // "Start trip": the time, and the place when the phone gave one, kept with the trip. Same shape as arrive(): a form post
    // the page's script fills with the place, answered with a redirect by route name (never back(): no referrer is sent).
    public function startTrip(Request $request, $id)
    {
        $driver = DriverPass::fromRequest($request);

        if (! $driver) {
            return $this->noStore(response()->view('driver.closed', [], 401));
        }

        $notice = null;

        if (! Setting::live()['started']) {
            $notice = __('The Start trip button is turned off.');
        } else {
            $lat = $request->input('latitude');
            $lng = $request->input('longitude');
            $done = TripPosition::start((int) $id, (int) $driver->id, is_numeric($lat) ? (float) $lat : null, is_numeric($lng) ? (float) $lng : null);
        }

        // The page plays its short "well done" only when the start was really kept (ui/celebrate.js), never for a refusal.
        return $this->noStore(redirect()->route('driver.trips')->with('driver_notice', $notice)->with('driver_celebrate', ! empty($done) ? 'driver-started' : null));
    }

    // "I arrived" at a store: the time, and the place when the phone gave one. A plain form post (the page's script only
    // adds the place first), answered with a redirect to the driver's page by name (never back(): no referrer is sent).
    public function arrive(Request $request, $id)
    {
        $driver = DriverPass::fromRequest($request);

        if (! $driver) {
            return $this->noStore(response()->view('driver.closed', [], 401));
        }

        $notice = null;

        if (! Setting::live()['arrived']) {
            $notice = __('The I arrived button is turned off.');
        } else {
            $lat = $request->input('latitude');
            $lng = $request->input('longitude');
            $done = TripPosition::arrive((int) $id, (int) $driver->id, is_numeric($lat) ? (float) $lat : null, is_numeric($lng) ? (float) $lng : null);
        }

        return $this->noStore(redirect()->route('driver.trips')->with('driver_notice', $notice)->with('driver_celebrate', ! empty($done) ? 'driver-arrived' : null));
    }

    public function signOut(Request $request)
    {
        $driver = DriverPass::fromRequest($request);
        $link = $driver ? DriverPass::linkOf((int) $driver->trucker_id) : null;

        Cookie::queue(Cookie::forget(DriverPass::COOKIE));

        // Back to the company's page, where the next driver taps their name.
        return $link
            ? redirect()->route('driver.login', $link->token)
            : $this->noStore(response()->view('driver.closed', ['signedOut' => true]));
    }

    // A refusal the phone's script understands: `stop` tells it to end its watch.
    private function refuse(string $message, int $status, bool $stop): Response
    {
        return $this->noStore(response()->json(['status' => 'failed', 'message' => $message, 'stop' => $stop], $status));
    }

    // The address is a key and the page is someone's day: keep both out of search engines, shared
    // caches, the back button and referrers.
    private function noStore(Response $response): Response
    {
        return $response->withHeaders([
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
