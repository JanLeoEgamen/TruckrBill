<?php

namespace App\Http\Controllers;

use App\Support\Dashboard;
use Illuminate\Http\Request;

// The page everyone lands on. It needs no permission of its own: what it shows beyond the "Jump to"
// list is decided widget by widget (App\Support\Dashboard).
class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        // Only the widgets this person may see, each with its data.
        return view('dashboard', ['widgets' => Dashboard::widgetsFor($request->user())]);
    }
}
