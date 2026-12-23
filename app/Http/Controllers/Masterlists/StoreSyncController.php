<?php

namespace App\Http\Controllers\Masterlists;

use App\Http\Controllers\Controller;
use App\Models\Masterlist;
use App\Support\StoreSync;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

// The Sync button on the Stores page. `preview` = only say what it would do. The window is a recipe the person writes:
//  - `modes[field]`: update (overwrite when the list differs), fill (only where the store has nothing) or skip, for each field;
//  - `scope`: all stores, only the ones we have (our list stays as it is) or only the new ones;
//  - `codes`: optionally, only these store codes.
// Without `chosen` (a script) everything is updated, as before.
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
        $input = $request->validate([
            'modes' => ['sometimes', 'array'],
            'modes.*' => ['string', Rule::in(StoreSync::MODES)],
            'scope' => ['sometimes', 'string', Rule::in(StoreSync::SCOPES)],
            'codes' => ['sometimes', 'nullable', 'string', 'max:60000'],
        ]);

        $modes = null;

        if ($request->boolean('chosen')) {
            $modes = $input['modes'] ?? [];

            if (array_diff(array_keys($modes), StoreSync::fields())) {
                return $this->errorResponse('One of the fields is not a store field.', 422);
            }
        }

        $scope = $input['scope'] ?? 'all';

        // Typed codes limit the sync. Text with no usable code must not turn into "every store".
        $only = null;

        if (trim((string) ($input['codes'] ?? '')) !== '') {
            $only = StoreSync::parseCodes($input['codes']);

            if ($only === []) {
                return $this->errorResponse('No store code found in what you typed. Use one code per line, or separate them with commas.', 422);
            }
        }

        $nothing = $modes !== null && ! in_array('update', $modes, true) && ! in_array('fill', $modes, true);

        if ($nothing && $scope === 'existing') {
            return $this->errorResponse('Nothing to do: choose a field to update or fill, or let new stores be added.', 422);
        }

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
        $result = StoreSync::run($customers, ! $preview, $modes, $scope, $only);
        $message = StoreSync::summary($result, ! $preview);

        if (! $preview) {
            return $this->successResponse($message);
        }

        // The preview also says WHAT will change, so the person can look before confirming.
        $labels = fn (string $field) => __(Masterlist::definition('stores')['fields'][$field]['label']);

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'details' => [
                'fields' => collect($result['by_field'])->map(fn (int $count, string $field) => ['label' => $labels($field), 'count' => $count])->values(),
                'changed' => collect($result['changed'])->map(fn (array $store) => [
                    'code' => $store['code'], 'name' => $store['name'],
                    'edits' => collect($store['edits'])->map(fn (array $edit) => ['label' => $labels($edit['field'])] + $edit)->all(),
                ])->all(),
                'changed_more' => max(0, $result['updated'] - count($result['changed'])),
                'new' => collect($result['new'])->map(fn (array $store) => [
                    'code' => $store['code'], 'name' => $store['name'],
                    'values' => collect($store['values'])->map(fn (string $value, string $field) => ['label' => $labels($field), 'value' => $value])->values()->all(),
                ])->all(),
                'new_more' => max(0, $result['added'] - count($result['new'])),
            ],
        ]);
    }
}
