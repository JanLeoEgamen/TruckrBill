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

    // The delivery calendar alone, for its month arrows (`?month=YYYY-MM`, read by TripCalendar). The same
    // gate as the card: its own permission plus a trips permission, so a person who may not see the card
    // cannot read its numbers from here either.
    public function calendar(Request $request)
    {
        $widget = config('dashboard.widgets')['calendar'];

        abort_unless(Dashboard::allows($request->user(), $widget), 403);

        $data = call_user_func($widget['data'], $request->user());

        return view($widget['view'], $data);
    }
}
