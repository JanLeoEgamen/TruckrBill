<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\User;
use App\Support\ProfileRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        $user = $request->user();

        return view('profile.edit', [
            'user' => $user,
            'roles' => User::roleNamesOfUser((int) $user->id),
            'companies' => $user->companies(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(Request $request): RedirectResponse
    {
        ProfileRules::tidy($request, withEmail: true);

        $validated = $request->validate([
            'first_name' => ProfileRules::name(),
            'last_name' => ProfileRules::name(),
            // Unique over every row, deleted ones too: a closed account keeps its address.
            'email' => [...ProfileRules::email(), Rule::unique(User::class)->ignore($request->user()->id)],
        ], ProfileRules::messages());

        $user = $request->user();
        $user->fill($validated);

        // Nothing changed: say so instead of a "saved" that saved nothing.
        if (! $user->isDirty()) {
            return Redirect::route('profile.edit')->with('info', __('Nothing to save: your details are the same.'));
        }

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return Redirect::route('profile.edit')->with('success', __('Your profile was updated.'));
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ], [
            'password.required' => __('Enter your password to confirm.'),
            'password.current_password' => __('That password is not right.'),
        ]);

        $user = $request->user();

        // The self-service route must not be a way around the Super Admin rule.
        if (User::isSuperAdmin((int) $user->id)) {
            return Redirect::route('profile.edit')->withErrors(['password' => 'A Super Admin account cannot be deleted.'], 'userDeletion');
        }

        // A module with records that must not be orphaned (an open trip, an unpaid bill) refuses here,
        // the same way: return the error on the 'userDeletion' bag before logging out.

        Auth::logout();

        // The same soft delete as the Users page: it also drops the account's roles.
        User::deleteUser((int) $user->id);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
