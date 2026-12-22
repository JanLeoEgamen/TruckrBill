<?php

namespace App\Http\Controllers\Masterlists;

use App\Http\Controllers\Controller;
use App\Models\Masterlist;
use App\Models\RateHistory;
use App\Models\Setting;
use App\Models\User;
use App\Support\MapPins;
use App\Support\ServerTable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

// The Master Data lists (truckers, internal truckers, trucks, drivers, stores, rates and the rest). The routes carry which one in the `type` default.
class MasterlistController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware(Masterlist::guardPriced()),
            new Middleware('permission:view masterlists', only: ['index', 'history']),
            new Middleware('permission:edit masterlists', only: ['store', 'edit', 'update', 'destroy']),
        ];
    }

    public function index(Request $request)
    {
        $type = $request->route('type');
        $definition = Masterlist::definition($type);
        $paged = $definition['paged'] ?? false;
        $filterable = array_filter($definition['fields'], fn (array $field) => $field['filter'] ?? false);

        if ($request->ajax()) {
            $chosen = [];

            // Only the columns the definition names: nothing else from the request reaches the query.
            foreach (array_keys($filterable) as $column) {
                $value = $request->input('filter.' . $column);

                if (is_string($value) && $value !== '') {
                    $chosen[$column] = mb_substr($value, 0, 100);
                }
            }

            // The Map pin filter of a list with pins: one of its own choices, nothing else reaches the query.
            $pin = $request->input('filter.pin');

            if (isset($definition['pin']) && is_string($pin) && array_key_exists($pin, MapPins::filterOptions($definition))) {
                $chosen['pin'] = $pin;
            }

            if ($paged && $request->has('draw')) {
                [$rows, $total, $matching] = Masterlist::page($type, ServerTable::params($request), $chosen);

                return $this->feed($request, $type, $rows)
                    ->filter(fn () => null)->order(fn () => null)->skipPaging()
                    ->setTotalRecords($total)->setFilteredRecords($matching)
                    ->toJson();
            }

            return $this->feed($request, $type, Masterlist::getAll($type, $chosen))->skipPaging()->toJson();
        }

        $options = [];

        foreach ($definition['fields'] as $column => $field) {
            if (isset($field['from'])) {
                $options[$column] = Masterlist::options($field['from'][0], $field['from'][1], $field['where'] ?? [], $field['with'] ?? null);
            } elseif (isset($field['options'])) {
                $options[$column] = array_combine($field['options'], $field['options']);
            }
        }

        $filters = [];

        foreach ($filterable as $column => $field) {
            $filters[$column] = [
                'label' => $field['label'],
                'options' => $options[$column] ?? Masterlist::values($definition['table'], $column),
            ];
        }

        if (isset($definition['pin'])) {
            $filters['pin'] = ['label' => __('Map pin'), 'options' => MapPins::filterOptions($definition)];
        }

        return view('masterlists.index', [
            'type' => $type,
            'filters' => $filters,
            'definition' => $definition,
            'paged' => $paged,
            'options' => $options,
            'canEdit' => $this->canEdit($request->user()),
            'maps' => Setting::maps(),
            // "12 of 340 have no map pin", for a list with pins.
            'pinCounts' => isset($definition['pin']) ? MapPins::missingCounts($definition) : null,
        ]);
    }

    // Who gets the add, edit and delete buttons; the routes are guarded by middleware().
    protected function canEdit(User $user): bool
    {
        return $user->can('edit masterlists');
    }

    // The text columns go out as they are: masterlists.js escapes every cell it draws (escaping here too
    // showed "A &amp; E" and put it in the export). `action` is HTML built here, with e() on every value.
    private function feed(Request $request, string $type, $rows)
    {
        $user = $request->user();
        $canEdit = $this->canEdit($user);
        $canLink = in_array($type, ['truckers', 'internal-truckers'], true) && $user->can('edit users');
        $canInvite = $canLink && $user->can('create users');
        $history = Masterlist::definition($type)['history'] ?? false;

        return DataTables::collection($rows)->addColumn('action', function (object $row) use ($type, $canEdit, $canLink, $canInvite, $history) {
            // `align-middle`: a link and a button sit at different heights on one line without it.
            $button = 'mx-0.5 inline-block align-middle rounded-full border px-3 py-1.5 font-medium transition focus:outline-none focus:ring-2 ';
            $edit = $button . 'border-gray-300 text-indigo-600 hover:bg-indigo-50 focus:ring-indigo-300 dark:border-gray-500 dark:text-indigo-400 dark:hover:bg-indigo-900/30';
            $delete = $button . 'border-red-200 text-red-600 hover:bg-red-50 focus:ring-red-300 dark:border-red-900 dark:text-red-400 dark:hover:bg-red-900/30';
            $html = '';

            if ($canLink) {
                $html .= '<a href="' . e(route('truckers.accounts', $row->id)) . '" class="' . $edit . '">' . e(__('Accounts')) . '</a>';
            }

            // Anyone who may see the list may see how a price got where it is.
            if ($history) {
                $html .= '<button type="button" data-history-url="' . e(route($type . '.history', $row->id)) . '" class="' . $edit . '">' . e(__('History')) . '</button>';
            }

            if ($canEdit) {
                // A company's Edit drawer also holds its account invite, for whoever may create users.
                $invite = $canInvite
                    ? ' data-accounts-url="' . e(route('truckers.accounts', $row->id)) . '"'
                        . ' data-invite-url="' . e(route('truckers.accounts.invite', $row->id)) . '"'
                        . ' data-invite-link-url="' . e(route('truckers.accounts.invite-link', $row->id)) . '"'
                        . ' data-invites-url="' . e(route('truckers.accounts.invites', $row->id)) . '"'
                    : '';

                $html .= '<button type="button" data-row-action="edit" data-edit-url="' . e(route($type . '.edit', $row->id)) . '"'
                    . ' data-update-url="' . e(route($type . '.update', $row->id)) . '"' . $invite . ' class="' . $edit . '">' . e(__('Edit')) . '</button>';
            }

            // Where a row is one of several dates of a price, Delete is beside each date in History.
            if ($canEdit && ! $history) {
                $html .= '<button type="button" data-row-action="delete" data-delete-url="' . e(route($type . '.destroy', $row->id)) . '"'
                    . ' class="' . $delete . '">' . e(__('Delete')) . '</button>';
            }

            return $html;
        })->escapeColumns([]);
    }

    protected function validateRecord(Request $request, ?int $id = null): array
    {
        $type = $request->route('type');
        $definition = Masterlist::definition($type);
        $rules = [];
        $names = [];

        foreach ($definition['fields'] as $column => $field) {
            if (isset($field['default']) && ! $request->filled($column)) {
                $request->merge([$column => $field['default']]);
            }

            $rule = explode('|', $field['rules']);

            if ($field['unique'] ?? false) {
                $rule[] = Rule::unique($definition['table'], $column)->ignore($id);
            }

            if (isset($field['from'])) {
                $exists = Rule::exists($field['from'][0], 'id')->whereNull('deleted_at');

                foreach ($field['where'] ?? [] as $key => $value) {
                    $exists->where($key, $value);
                }

                $rule[] = $exists;
            }

            if (isset($field['options'])) {
                $rule[] = Rule::in($field['options']);
            }

            $rules[$column] = $rule;
            $names[$column] = mb_strtolower($field['label']);
        }

        // Plates, codes and the columns the list names are kept in upper case.
        foreach (['plate_number', 'code', ...($definition['upper'] ?? [])] as $key) {
            if (isset($rules[$key]) && is_string($request->input($key))) {
                $request->merge([$key => mb_strtoupper(trim($request->input($key)))]);
            }
        }

        $validated = $request->validate($rules, [], $names);

        // A field the form left out is stored empty, not skipped.
        return array_merge(array_fill_keys(array_keys($rules), null), $validated);
    }

    // A list with a pin on a map also keeps how the pin got there (MapPins::sourceFor).
    private function withPinSource(array $definition, ?object $existing, array $data): array
    {
        return $data + MapPins::sourceFor($definition, $existing, $data);
    }

    public function store(Request $request)
    {
        $type = $request->route('type');
        $definition = Masterlist::definition($type);
        $column = $definition['revive'] ?? null;
        $typed = trim((string) ($column ? $request->input($column) : ''));
        $upper = in_array($column, ['plate_number', 'code', ...($definition['upper'] ?? [])], true);
        $deleted = $column ? Masterlist::deletedId($type, $column, $upper ? mb_strtoupper($typed) : $typed) : null;

        if ($deleted) {
            Masterlist::update($type, $deleted, $this->withPinSource($definition, Masterlist::find($type, $deleted), $this->validateRecord($request, $deleted)) + ['deleted_at' => null]);
        } else {
            Masterlist::create($type, $this->withPinSource($definition, null, $this->validateRecord($request)));
        }

        return $this->successResponse($definition['singular'] . ' added.');
    }

    public function edit(Request $request, $id)
    {
        $record = Masterlist::find($request->route('type'), (int) $id);

        if (! $record) {
            return $this->errorResponse('Record not found.', 404);
        }

        if (isset($record->effective_date)) {
            $record->effective_date = substr($record->effective_date, 0, 10);
        }

        // An empty value reads as the default, so the form does not show "Choose…" for it.
        foreach (Masterlist::definition($request->route('type'))['fields'] as $column => $field) {
            if (isset($field['default'])) {
                $record->{$column} = $record->{$column} ?: $field['default'];
            }
        }

        return response()->json($record);
    }

    // The price history of one rate, for the History drawer.
    public function history(Request $request, $id)
    {
        $type = $request->route('type');
        $record = Masterlist::find($type, (int) $id);

        if (! $record) {
            return $this->errorResponse('Record not found.', 404);
        }

        $versions = RateHistory::of($record);

        // The other dates are not rows of the list, so this is where they are edited and deleted.
        if ($this->canEdit($request->user())) {
            $versions = array_map(fn (array $version) => $version + [
                'edit_url' => route($type . '.edit', $version['id']),
                'update_url' => route($type . '.update', $version['id']),
                'delete_url' => route($type . '.destroy', $version['id']),
            ], $versions);
        }

        return response()->json(['versions' => $versions]);
    }

    public function update(Request $request, $id)
    {
        $type = $request->route('type');

        $existing = Masterlist::find($type, (int) $id);

        if (! $existing) {
            return $this->errorResponse('Record not found.', 404);
        }

        Masterlist::update($type, (int) $id, $this->withPinSource(Masterlist::definition($type), $existing, $this->validateRecord($request, (int) $id)));

        return $this->successResponse(Masterlist::definition($type)['singular'] . ' saved.');
    }

    public function destroy(Request $request, $id)
    {
        $type = $request->route('type');
        $singular = Masterlist::definition($type)['singular'];

        if (! Masterlist::find($type, (int) $id)) {
            return $this->errorResponse('Record not found.', 404);
        }

        if ($what = Masterlist::usedBy($type, (int) $id)) {
            return $this->errorResponse($singular . ' cannot be deleted: it still has ' . $what . '.');
        }

        Masterlist::delete($type, (int) $id);

        return $this->successResponse($singular . ' deleted.');
    }
}
