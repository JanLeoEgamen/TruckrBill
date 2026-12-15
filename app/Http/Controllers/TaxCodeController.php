<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Masterlists\MasterlistController;
use App\Models\Masterlist;
use App\Models\TaxCode;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\Middleware;

// The tax codes: a master list on a page of its own, under the System Configuration permissions, so
// whoever keeps the master data cannot change a tax rate.
class TaxCodeController extends MasterlistController
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:view settings', only: ['index']),
            new Middleware('permission:edit settings', only: ['store', 'edit', 'update', 'destroy']),
        ];
    }

    protected function canEdit(User $user): bool
    {
        return $user->can('edit settings');
    }

    // A code that was deleted is brought back: its name is still taken in the table.
    public function store(Request $request)
    {
        $deleted = TaxCode::deletedByCode(mb_strtoupper(trim((string) $request->input('code'))));

        if (! $deleted) {
            return parent::store($request);
        }

        Masterlist::update('tax-codes', (int) $deleted->id, $this->validateRecord($request, (int) $deleted->id) + ['deleted_at' => null]);

        return $this->successResponse('Tax code added.');
    }

    // A trucker's VAT code must stay a VAT code.
    public function update(Request $request, $id)
    {
        $record = Masterlist::find('tax-codes', (int) $id);

        if ($record && $request->input('type') !== $record->type && Masterlist::usedBy('tax-codes', (int) $id)) {
            return $this->errorResponse('The type cannot be changed while truckers use this code.');
        }

        return parent::update($request, $id);
    }
}
