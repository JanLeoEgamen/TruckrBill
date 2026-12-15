<?php

namespace App\Http\Controllers;

use App\Support\Navigation;
use App\Support\OverviewMetrics;
use Illuminate\Http\Request;

// The page behind a sidebar group's title (Operations, Master Data, Access): a card for each page of the
// group. It needs no permission of its own, like the dashboard: it lists only the pages this person may
// open (each still behind its own controller's permission), and a group with none of them is a 404, so
// nobody learns that it exists. The numbers on the cards are App\Support\OverviewMetrics.
class OverviewController extends Controller
{
    public function show(Request $request, string $group)
    {
        $found = Navigation::group($request->user(), $group);

        abort_if($found === null || ! $found['links'], 404);

        return view('overview.show', [
            'group' => $found,
            // A few numbers for each card, for the pages this person may open.
            'metrics' => OverviewMetrics::for($request->user(), $found['links']),
        ]);
    }
}
