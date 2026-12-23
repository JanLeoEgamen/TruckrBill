<?php

namespace App\Models;

use App\Support\MapPins;
use App\Support\ServerTable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// The master data tables (truckers, trucks, drivers, stores, rates, depots, truck types) and the tax codes, described
// by config/masterlists.php. Static query builder methods, like the other models; deletes are soft.
class Masterlist
{
    public static function definition(string $type): array
    {
        return config('masterlists.types')[$type] ?? config('masterlists.standalone')[$type] ?? abort(404);
    }

    // A list of prices (`priced` in config/masterlists.php: Rates, Salary matrix): only whoever holds "view rates" may
    // read or change it, even with "view masterlists" / "edit masterlists" (the depot has the first, not the second).
    public static function priced(string $type): bool
    {
        return (bool) (config('masterlists.types')[$type]['priced'] ?? false);
    }

    // The middleware that keeps a priced list from someone without "view rates". Same answer for the
    // list page, its feed, its edit drawer, its history and its Excel import, so none is left open.
    public static function guardPriced(): \Closure
    {
        return function ($request, $next) {
            $type = $request->route('type');

            abort_if(is_string($type) && self::priced($type) && ! $request->user()?->can('view rates'), 403);

            return $next($request);
        };
    }

    // The list's query: the record's own columns, plus "<field>_label" for each field that points at another table.
    protected static function query(string $type): Builder
    {
        $definition = self::definition($type);
        $table = $definition['table'];
        $query = self::listed(DB::table($table)->whereNull($table . '.deleted_at')->select($table . '.*'), $type);

        foreach ($definition['fields'] as $column => $field) {
            if (isset($field['from'])) {
                [$other, $label] = $field['from'];
                $alias = $column . '_ref';
                $query->leftJoin($other . ' as ' . $alias, $alias . '.id', '=', $table . '.' . $column)
                    ->addSelect($alias . '.' . $label . ' as ' . $column . '_label');
            }
        }

        return $query;
    }

    // The rows of this page, when two pages share a table (`split` in the definition).
    protected static function split(Builder $query, string $type): Builder
    {
        $definition = self::definition($type);

        if (! isset($definition['split'])) {
            return $query;
        }

        [$column, $value, $only] = $definition['split'];
        $column = $definition['table'] . '.' . $column;

        return $only
            ? $query->where($column, $value)
            : $query->where(fn (Builder $others) => $others->whereNull($column)->orWhere($column, '!=', $value));
    }

    // What the list's page shows: its side of a split, and one row per place where there is a price history.
    protected static function listed(Builder $query, string $type): Builder
    {
        $definition = self::definition($type);

        if ($definition['history'] ?? false) {
            $query->whereIntegerInRaw($definition['table'] . '.id', RateHistory::currentIds());
        }

        return self::split($query, $type);
    }

    // The live rows of a list as a bare query, for counting them (the group overview): every record, also
    // where the list shows one per place.
    public static function liveRows(string $type): Builder
    {
        return self::split(DB::table(self::definition($type)['table'])->whereNull('deleted_at'), $type);
    }

    // Only the rows with these values: column => value, for the fields marked `filter`.
    protected static function narrow(Builder $query, string $type, array $filters): Builder
    {
        $definition = self::definition($type);

        foreach ($filters as $column => $value) {
            // `pin` is not a column: it is the Map pin filter of a list that has pins (MapPins::narrow).
            if ($column === 'pin' && isset($definition['pin'])) {
                MapPins::narrow($query, $definition, (string) $value);

                continue;
            }

            $query->where($definition['table'] . '.' . $column, $value);
        }

        return $query;
    }

    public static function getAll(string $type, array $filters = []): Collection
    {
        $definition = self::definition($type);

        return self::narrow(self::query($type), $type, $filters)
            ->orderBy($definition['table'] . '.' . $definition['order'])
            ->orderBy($definition['table'] . '.id')
            ->get();
    }

    // One page for a server side table: [rows, total, matching].
    public static function page(string $type, array $params, array $filters = []): array
    {
        $definition = self::definition($type);
        $table = $definition['table'];
        $query = self::narrow(self::query($type), $type, $filters);
        $total = self::listed(DB::table($table)->whereNull('deleted_at'), $type)->count();

        // Searchable and sortable: the listed columns, by their position in the table (0 is "#").
        $columns = [];

        foreach ($definition['fields'] as $column => $field) {
            if ($field['list'] ?? false) {
                $columns[] = isset($field['from']) ? $column . '_ref.' . $field['from'][1] : $table . '.' . $column;
            }
        }

        ServerTable::search($query, $params['words'], $columns);
        $matching = $params['words'] === [] && $filters === [] ? $total : (clone $query)->count();

        $sort = $columns[$params['column'] - 1] ?? null;
        $query->orderBy($sort ?? $table . '.' . $definition['order'], $sort ? $params['dir'] : 'asc')->orderBy($table . '.id');

        return [$query->offset($params['start'])->limit($params['length'])->get(), $total, $matching];
    }

    public static function find(string $type, int $id): ?object
    {
        $table = self::definition($type)['table'];

        return self::split(DB::table($table)->whereNull('deleted_at')->where('id', $id), $type)->first();
    }

    // The deleted record that still holds this value of a unique column.
    public static function deletedId(string $type, string $column, string $value): ?int
    {
        $id = DB::table(self::definition($type)['table'])->whereNotNull('deleted_at')->where($column, $value)->value('id');

        return $id === null ? null : (int) $id;
    }

    public static function create(string $type, array $attributes): int
    {
        $definition = self::definition($type);

        if ($definition['history'] ?? false) {
            $attributes += ['created_by' => auth()->id()];
        }

        return (int) DB::table($definition['table'])->insertGetId($attributes + ['created_at' => now(), 'updated_at' => now()]);
    }

    public static function update(string $type, int $id, array $attributes): int
    {
        $definition = self::definition($type);
        $save = fn () => DB::table($definition['table'])->where('id', $id)->update($attributes + ['updated_at' => now()]);

        if (! ($definition['history'] ?? false) || ! array_key_exists('amount', $attributes)) {
            return $save();
        }

        // The row is locked first, so two saves at once cannot both log the same old price.
        return DB::transaction(function () use ($definition, $id, $attributes, $save) {
            $old = DB::table($definition['table'])->where('id', $id)->lockForUpdate()->pluck('amount', 'id')->all();
            $changed = $save();
            RateHistory::record($old, [$id => $attributes['amount']]);

            return $changed;
        });
    }

    public static function delete(string $type, int $id): void
    {
        DB::table(self::definition($type)['table'])->where('id', $id)->update(['deleted_at' => now()]);
    }

    // What still uses the record ("trucks", "trips"), or null when it may be deleted.
    public static function usedBy(string $type, int $id): ?string
    {
        foreach (config('masterlists.in_use')[$type] ?? [] as [$table, $column, $what]) {
            $query = DB::table($table)->where($column, $id);

            // Master data that was deleted no longer counts.
            if (in_array($table, ['truckers', 'trucks', 'drivers', 'rates', 'salary_rates', 'tax_codes'], true)) {
                $query->whereNull('deleted_at');
            }

            if ($query->exists()) {
                return $what;
            }
        }

        return null;
    }

    // The values a text column holds now (value => value), for its filter.
    public static function values(string $table, string $column): array
    {
        return DB::table($table)->whereNull('deleted_at')->whereNotNull($column)->where($column, '!=', '')
            ->distinct()->orderBy($column)->pluck($column, $column)->all();
    }

    // id => name, for a dropdown. $where narrows the rows; $with adds a second column: "code - description"
    // (an empty one is left out).
    public static function options(string $table, string $label, array $where = [], ?string $with = null): array
    {
        $query = DB::table($table)->whereNull('deleted_at')->where($where)->orderBy($label);

        if ($with === null) {
            return $query->pluck($label, 'id')->all();
        }

        return $query->get(['id', $label, $with])
            ->mapWithKeys(fn (object $row) => [$row->id => implode(' - ', array_filter([$row->{$label}, $row->{$with}], fn ($part) => (string) $part !== ''))])
            ->all();
    }
}
