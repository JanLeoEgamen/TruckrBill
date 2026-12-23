<?php

namespace App\Models;

use App\Support\TableCache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// The kinds of file a stop carries, per sale type of its store, optionally narrowed to its counter type and to whether it is
// a mother account (System Configuration → Stop files).
// Static query builder methods. Soft deleted: a file already tagged keeps its type's name.
class StopFileType
{
    public const TABLE = 'stop_file_types';

    // What a store's `sale_type` says. A store with another value (or none) has no types: any file goes.
    public const SALE_TYPES = ['Consignment', 'Outright'];

    // Most files of one kind on a stop.
    public const MAX_FILES = 10;

    // Where the example pictures live (private disk).
    public const EXAMPLE_FOLDER = 'stop-file-examples';

    // Every live type, by sale type then oldest first. Cached: the trip page asks on every visit.
    // The rows are shared, never change one.
    public static function all(): Collection
    {
        return TableCache::remember([self::TABLE], 'stop-file-types', fn () => DB::table(self::TABLE)
            ->whereNull('deleted_at')
            ->orderBy('sale_type')
            ->orderBy('id')
            ->get());
    }

    // sale type (lower case) => its types. A store's "CONSIGNMENT" and "Consignment" are the same.
    public static function grouped(): Collection
    {
        return self::all()->groupBy(fn (object $type) => self::key($type->sale_type));
    }

    // What a store's `counter_type` says, and the answers of `is_mother_account`.
    public const COUNTER_TYPES = ['Forecounter', 'Autocounter'];

    public const YES_NO = ['Yes', 'No'];

    // The types a store needs: those of its sale type that are not narrowed to another counter type or mother account.
    // A type with no counter type / mother account set is asked of every store of the sale type. A store with no
    // counter type matches only the types that do not name one; no mother account counts as No. Empty when none match.
    public static function forStore(?string $saleType, ?string $counterType, ?string $motherAccount, ?Collection $types = null): Collection
    {
        $sale = self::key($saleType);
        $counter = self::key($counterType);
        $mother = self::key($motherAccount) === 'yes' ? 'yes' : 'no';

        return ($types ?? self::all())
            ->filter(fn (object $type) => self::key($type->sale_type) === $sale
                && ($type->counter_type === null || $type->counter_type === '' || self::key($type->counter_type) === $counter)
                && ($type->is_mother_account === null || $type->is_mother_account === '' || self::key($type->is_mother_account) === $mother))
            ->values();
    }

    // The same, for a row that carries its store's sale_type, counter_type and is_mother_account.
    public static function forStop(object $stop, ?Collection $types = null): Collection
    {
        return self::forStore($stop->sale_type ?? null, $stop->counter_type ?? null, $stop->is_mother_account ?? null, $types);
    }

    // "Forecounter, mother account": what a type is narrowed to, for a label. Empty when it is asked of every store.
    public static function scopeLabel(object $type): string
    {
        $parts = [];

        if ($type->counter_type) {
            $parts[] = $type->counter_type;
        }

        if ($type->is_mother_account) {
            $parts[] = self::key($type->is_mother_account) === 'yes' ? 'Mother account' : 'Not a mother account';
        }

        return implode(', ', $parts);
    }

    public static function key(?string $saleType): string
    {
        return mb_strtolower(trim((string) $saleType));
    }

    public static function find(int $id): ?object
    {
        return DB::table(self::TABLE)->where('id', $id)->whereNull('deleted_at')->first();
    }

    public static function create(array $values, int $userId): int
    {
        return (int) DB::table(self::TABLE)->insertGetId($values + ['created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function update(int $id, array $values): void
    {
        DB::table(self::TABLE)->where('id', $id)->update($values + ['updated_at' => now()]);
    }

    public static function delete(int $id): void
    {
        DB::table(self::TABLE)->where('id', $id)->update(['deleted_at' => now(), 'example_path' => null, 'example_name' => null, 'updated_at' => now()]);
    }

    // Is there a type of this name for the same stores already: same sale type, counter type and mother account? (Not
    // counting `$except`.) The same name may repeat for different stores: that is the point of narrowing a type.
    public static function nameTaken(string $saleType, string $name, ?int $except = null, ?string $counterType = null, ?string $motherAccount = null): bool
    {
        return DB::table(self::TABLE)
            ->whereNull('deleted_at')
            ->where('sale_type', $saleType)
            ->when($counterType, fn ($query) => $query->where('counter_type', $counterType), fn ($query) => $query->whereNull('counter_type'))
            ->when($motherAccount, fn ($query) => $query->where('is_mother_account', $motherAccount), fn ($query) => $query->whereNull('is_mother_account'))
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($except, fn ($query) => $query->where('id', '!=', $except))
            ->exists();
    }

    // How many files of each type a stop has: type id => count. Files with no type are left out.
    public static function counts(Collection $documents): Collection
    {
        return $documents->whereNotNull('file_type_id')->countBy('file_type_id');
    }

    // What is still missing on a stop: each type that has fewer files than it needs, as "Name (1 of 2)".
    public static function missing(Collection $types, Collection $documents): Collection
    {
        $have = self::counts($documents);

        return $types
            ->filter(fn (object $type) => (int) $have->get($type->id, 0) < (int) $type->files)
            ->map(fn (object $type) => $type->name . ' (' . (int) $have->get($type->id, 0) . ' of ' . (int) $type->files . ')')
            ->values();
    }
}
