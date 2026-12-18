<?php

namespace App\Http\Controllers;

use App\Models\DriverPass;
use App\Models\Trip;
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
            'pin' => ['required', 'digits_between:4,6'],
        ], [
            'driver.required' => __('Tap your name first.'),
            'pin.required' => __('Type your PIN.'),
            'pin.digits_between' => __('Your PIN is 4 to 6 numbers.'),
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

            return redirect()->route('driver.trips');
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

        // Only what is picked here reaches the page: never the rate, the pay, the signature, a file or a note.
        $rows = $trips->map(function (object $trip) use ($stops) {
            [$status, $label] = match ($trip->status) {
                'dispatched' => ['dispatched', 'On the road'],
                'closed' => ['closed', 'Completed'],
                'cancelled' => ['cancelled', 'Cancelled'],
                default => ['confirmed', 'Ready'],
            };

            return (object) [
                'date' => $trip->delivery_date,
                'plate' => $trip->plate_number,
                'truckType' => $trip->truck_type,
                'depot' => $trip->depot_name,
                'callTime' => $trip->call_time,
                'status' => $status,
                'label' => $label,
                'stops' => $status === 'cancelled' ? collect() : ($stops->get($trip->id) ?? collect())->map(fn (object $stop) => (object) [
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
        ]));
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
