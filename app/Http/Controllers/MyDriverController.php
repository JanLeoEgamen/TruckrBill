<?php

namespace App\Http\Controllers;

use App\Models\Driver;
use App\Models\DriverPass;
use App\Models\Masterlist;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// A trucker looks after the drivers and helpers of their own company. There is no "every company"
// here: staff do that under Master Data. An account linked to no company sees and changes nothing.
class MyDriverController extends Controller implements HasMiddleware
{
    // What the company may type. The code and the company are never taken from the request.
    private const FIELDS = ['name', 'role', 'mobile', 'email'];

    public static function middleware(): array
    {
        return [new Middleware('permission:manage drivers')];
    }

    public function index(Request $request)
    {
        $company = (int) $request->user()->trucker_id;

        return view('drivers.index', [
            'company' => $company ? DB::table('truckers')->where('id', $company)->value('company_name') : null,
            'drivers' => $company ? Driver::ofCompany($company) : collect(),
            // The secret part of the company's login link, or null when it is off.
            'link' => $company ? DriverPass::linkOf($company)?->token : null,
            'roles' => Masterlist::definition('drivers')['fields']['role']['options'],
        ]);
    }

    public function store(Request $request)
    {
        $company = (int) $request->user()->trucker_id;
        abort_unless($company, 403);

        $data = $this->validateDriver($request);
        Driver::addToCompany($company, $data);

        return back()->with('success', $data['name'] . ' was added.');
    }

    public function update(Request $request, $id)
    {
        $driver = $this->driver($request, (int) $id);
        $data = $this->validateDriver($request);

        Masterlist::update('drivers', (int) $driver->id, $data);

        return back()->with('success', $data['name'] . ' was saved.');
    }

    public function destroy(Request $request, $id)
    {
        $driver = $this->driver($request, (int) $id);

        // A truck's usual driver is set by staff: it has to be changed there first.
        if (Masterlist::usedBy('drivers', (int) $driver->id)) {
            return back()->withErrors(['driver' => $driver->name . ' is the usual driver of a truck. Ask Logistics to change the truck first.']);
        }

        Masterlist::delete('drivers', (int) $driver->id);

        return back()->with('success', $driver->name . ' was removed.');
    }

    // 404, not 403: another company's driver does not exist as far as this account is concerned.
    private function driver(Request $request, int $id): object
    {
        return Driver::findOfCompany((int) $request->user()->trucker_id, $id) ?? abort(404);
    }

    // The same rules as the Master Data form (config/masterlists.php).
    private function validateDriver(Request $request): array
    {
        $fields = Masterlist::definition('drivers')['fields'];
        $rules = [];

        foreach (self::FIELDS as $column) {
            $rules[$column] = explode('|', $fields[$column]['rules']);
        }

        $rules['role'][] = Rule::in($fields['role']['options']);

        // A field the form left empty is stored empty, not skipped.
        return array_merge(array_fill_keys(self::FIELDS, null), $request->validate($rules));
    }
}
