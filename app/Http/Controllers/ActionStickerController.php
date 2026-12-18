<?php

namespace App\Http\Controllers;

use App\Support\ActionStickers;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

// What the floating stickers ask for (resources/js/ui/action-stickers.js): the signed-in person's own work queue,
// as JSON. Same permission as the dashboard's "Waiting for you" card, same numbers.
class ActionStickerController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:view work-queue')];
    }

    public function index(Request $request)
    {
        // The script asks on its own, between a form's redirect and the page it leads to: do not use up the flash.
        $request->session()->reflash();

        $stickers = ActionStickers::forUser($request->user());

        return response()->json([
            'status' => 'success',
            'total' => array_sum(array_column($stickers, 'count')),
            'stickers' => $stickers,
        ])->header('Cache-Control', 'no-store');
    }
}
