<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Masterlist;
use App\Models\User;
use App\Support\TableCache;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// The "Add charge" form, the same on a bill and on an incident report. "What is it for?" is one of the
// GL accounts of Master Data.
trait ReadsCharge
{
    // id => label for the dropdown; nothing for someone who cannot add a charge.
    protected function glAccountOptions(User $user): array
    {
        return $user->can('adjust bills')
            ? TableCache::remember(['gl_accounts'], 'options.gl_accounts', fn () => Masterlist::options('gl_accounts', 'account_number', [], 'name'))
            : [];
    }

    // The columns of the new charge. The account's name and number are copied; a deduction is below zero. $account =
    // the account it is booked to (null = the person picks one in the form: a bill).
    protected function chargeInput(Request $request, ?object $account = null): array
    {
        $input = $request->validate(($account ? [] : [
            'gl_account_id' => ['required', 'integer', Rule::exists('gl_accounts', 'id')->whereNull('deleted_at')],
        ]) + [
            'kind' => ['required', 'in:add,deduct'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ], [], ['gl_account_id' => 'what it is for', 'kind' => 'type']);

        $account ??= Masterlist::find('gl-accounts', (int) $input['gl_account_id']);

        return [
            'description' => $account->name,
            'gl_account' => $account->account_number,
            'amount' => $input['kind'] === 'deduct' ? -(float) $input['amount'] : (float) $input['amount'],
            'remarks' => $input['remarks'] ?? null,
        ];
    }
}
