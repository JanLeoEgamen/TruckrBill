<?php

namespace App\Http\Controllers;

use App\Support\Approvals;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

// The approval matrix: for each approval (1st and 2nd approval and the check of a bill, approve, validate and charge an
// incident report) the named people who may give it. The page is the whole feature: App\Support\Approvals reads it. Only a
// person who may give an approval themselves (or a Super Admin) can change who gives it, so the right cannot be handed out
// beyond what the actor holds (security.md, Privilege rules).
class ApprovalController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:manage approvals')];
    }

    public function index(Request $request)
    {
        $user = $request->user();

        return view('approvals.index', [
            'levels' => Approvals::LEVELS,
            'matrix' => Approvals::matrix(),
            'effective' => Approvals::effective(),
            // Who can be picked on each level (eligible), and everyone's name by id (a picked person may have lost the permission).
            'eligible' => Approvals::eligible(),
            'people' => Approvals::people(),
            // The levels this person may change: the ones they may give themselves.
            'editable' => array_keys(array_filter(Approvals::LEVELS, fn ($definition, $level) => Approvals::holds($user, $level), ARRAY_FILTER_USE_BOTH)),
        ]);
    }

    public function update(Request $request, string $level)
    {
        abort_unless(isset(Approvals::LEVELS[$level]), 404);

        // Not the level's own approvers: someone who cannot give an approval cannot make others able to.
        abort_unless(Approvals::holds($request->user(), $level), 403);

        $input = $request->validate(['users' => ['nullable', 'array'], 'users.*' => ['integer']]);

        Approvals::set($level, $input['users'] ?? [], (int) $request->user()->id);

        $empty = in_array($level, Approvals::emptyLevels(), true);

        // Said at once, not found out when a bill waits: with nobody picked, only a Super Admin can give it.
        return redirect()->route('approvals.index')->with('success', 'Saved: ' . Approvals::LEVELS[$level]['label'] . '.'
            . ($empty ? ' Nobody is picked, so only a Super Admin can give it, and the people who manage approvals are told when it waits.' : ''));
    }
}
