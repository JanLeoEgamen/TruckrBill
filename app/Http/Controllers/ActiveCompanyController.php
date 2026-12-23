<?php

namespace App\Http\Controllers;

use App\Models\TruckerUser;
use Illuminate\Http\Request;

// An account that signs in for several trucking companies picks the one it is working in. Every trucker page is scoped
// to `users.trucker_id`, so switching is one write; nothing else changes. Only the account's own companies are accepted
// (no permission: the check is the list itself), and the answer goes to the dashboard, because the page the person was
// on (a trip, a bill) belongs to the other company and would be a 404.
class ActiveCompanyController extends Controller
{
    public function update(Request $request)
    {
        $validated = $request->validate(['trucker_id' => ['required', 'integer']]);

        if (! TruckerUser::switch((int) $request->user()->id, (int) $validated['trucker_id'])) {
            return redirect()->route('dashboard')->withErrors(['trucker_id' => 'That is not one of your companies.']);
        }

        return redirect()->route('dashboard')->with('success', 'You are now working for ' . $request->user()->companies()->firstWhere('id', (int) $validated['trucker_id'])?->company_name . '.');
    }
}
