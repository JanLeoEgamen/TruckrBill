<?php

namespace App\Models;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// VAT and withholding tax codes. Static query builder methods. The page is a master list of its own
// (config/masterlists.php, 'standalone'), so adding and editing go through App\Models\Masterlist.
class TaxCode
{
    public const VAT = 'VAT';

    public const WITHHOLDING = 'Withholding';

    public const TYPES = [self::VAT, self::WITHHOLDING];

    // id => code row, for every code a trucker can hold.
    public static function byId(): Collection
    {
        return DB::table('tax_codes')->whereNull('deleted_at')->get()->keyBy('id');
    }

    // A deleted code still holds its name (the column is unique): adding it again brings it back.
    public static function deletedByCode(string $code): ?object
    {
        return DB::table('tax_codes')->whereNotNull('deleted_at')->where('code', $code)->first();
    }
}
