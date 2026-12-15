<?php

namespace App\Http\Controllers\Masterlists;

use App\Http\Controllers\Controller;
use App\Support\StoreSync;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// The Sync button on the Stores page. `preview` = only say what it would do.
class StoreSyncController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:edit masterlists'),
            new Middleware('throttle:10,1'),
        ];
    }

    public function __invoke(Request $request)
    {
        if (! config('database.connections.items.database')) {
            return $this->errorResponse('The customer database is not set up yet (ITEMS_DB_* in .env).', 422);
        }

        // The seeder only loads its stores (with the areas the customer list lacks) into an empty table.
        if (! DB::table('stores')->exists()) {
            return $this->errorResponse('There are no stores yet. Run the seeder first (php artisan db:seed), then sync.', 422);
        }

        // The customer list is long and on another server.
        set_time_limit(300);

        try {
            $customers = StoreSync::customers();
        } catch (\Throwable $exception) {
            // The driver's message holds the host and the SQL: it goes to the log, not the screen.
            Log::warning('Store sync: the customer database could not be read.', ['error' => $exception->getMessage()]);

            return $this->errorResponse('The customer database could not be read. Check the connection and try again.', 422);
        }

        if ($customers === []) {
            return $this->errorResponse('The customer list came back empty, so nothing was changed.', 422);
        }

        $preview = $request->boolean('preview');

        return $this->successResponse(StoreSync::summary(StoreSync::run($customers, ! $preview), ! $preview));
    }
}
