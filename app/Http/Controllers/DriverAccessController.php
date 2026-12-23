<?php

namespace App\Http\Controllers;

use App\Models\Driver;
use App\Models\DriverPass;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

// How a trucker lets its drivers see their trips: the company's one login link and each driver's PIN
// (the driver's side is DriverPassController). Same permission and same limit as My Drivers: the
// account's own company, nobody else's. The PIN is stored hashed and is never shown again.
class DriverAccessController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:manage drivers')];
    }

    // Makes the link, or a new one: the old address stops working.
    public function storeLink(Request $request)
    {
        DriverPass::makeLink($this->company($request));

        return back()->with('success', 'Login link ready. Copy it and send it to your drivers.');
    }

    // Nobody new can sign in with it. Phones that are already signed in stay signed in.
    public function destroyLink(Request $request)
    {
        DriverPass::removeLink($this->company($request));

        return back()->with('success', 'Login link turned off.');
    }

    public function signOutAll(Request $request)
    {
        DriverPass::signOutCompany($this->company($request));

        return back()->with('success', 'Every driver was signed out. Their PINs still work.');
    }

    public function setPin(Request $request, $id)
    {
        $driver = $this->driver($request, (int) $id);

        if ($driver->role !== 'Driver') {
            return back()->withErrors(['driver' => $driver->name . ' is a helper. Only drivers sign in.']);
        }

        $data = $request->validate([
            'pin' => ['required', 'digits:' . DriverPass::PIN_LENGTH, function (string $attribute, mixed $value, \Closure $fail) {
                if (DriverPass::weak((string) $value)) {
                    $fail('That PIN is too easy to guess (like 123456 or 111111). Pick another.');
                }
            }],
        ], ['pin.digits' => 'The PIN is ' . DriverPass::PIN_LENGTH . ' numbers.']);

        DriverPass::setPin((int) $driver->id, $data['pin']);

        return back()->with('success', $driver->name . ' can sign in with the new PIN.');
    }

    // The saved PIN of one driver, for the Show PIN button. A POST (never cached, never in an address) and
    // `no-store`; the page itself never holds a PIN. Only the account's own company's drivers.
    public function revealPin(Request $request, $id)
    {
        $driver = $this->driver($request, (int) $id);
        $pin = $driver->role === 'Driver' ? DriverPass::revealPin((int) $driver->id) : null;

        if ($pin === null) {
            return $this->errorResponse(__('This PIN was given before it could be kept. Press Change PIN to see it.'), 404);
        }

        return response()->json(['status' => 'success', 'pin' => $pin])->header('Cache-Control', 'no-store, private');
    }

    // A random PIN for every driver that has none. The ones that have a PIN keep it and stay signed in.
    public function generateAll(Request $request)
    {
        $names = DriverPass::generateMissing($this->company($request));

        if ($names === []) {
            return back()->withErrors(['driver' => __('Every driver already has a PIN.')]);
        }

        return back()->with('success', trans_choice('{1} :count driver got a PIN. Press Show PIN on the card to read it.|[2,*] :count drivers got a PIN. Press Show PIN on each card to read it.', count($names), ['count' => count($names)]));
    }

    public function turnOff(Request $request, $id)
    {
        $driver = $this->driver($request, (int) $id);

        DriverPass::turnOff((int) $driver->id);

        return back()->with('success', $driver->name . ' can no longer sign in.');
    }

    public function unlock(Request $request, $id)
    {
        $driver = $this->driver($request, (int) $id);

        DriverPass::unlock((int) $driver->id);

        return back()->with('success', $driver->name . ' can try again.');
    }

    // An account with no company has no drivers and no link.
    private function company(Request $request): int
    {
        $company = (int) $request->user()->trucker_id;
        abort_unless($company, 403);

        return $company;
    }

    // 404, not 403: another company's driver does not exist as far as this account is concerned.
    private function driver(Request $request, int $id): object
    {
        return Driver::findOfCompany($this->company($request), $id) ?? abort(404);
    }
}
