<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            // `different`: "changing" a password to the one in use is a mistake, not a change.
            'password' => ['required', 'string', Password::defaults(), 'confirmed', 'different:current_password'],
        ], [
            'current_password.required' => __('Enter your current password.'),
            'current_password.current_password' => __('That is not your current password.'),
            'password.required' => __('Enter a new password.'),
            'password.confirmed' => __('The two new passwords do not match.'),
            'password.different' => __('Choose a password you are not using now.'),
            'password.min' => __('The new password needs at least :min characters.'),
            'password.letters' => __('The new password needs at least one letter.'),
            'password.numbers' => __('The new password needs at least one number.'),
            'password.symbols' => __('The new password needs at least one special character, like ! @ # ?'),
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        // By route name, not back(): the same rule as every page that can arrive without a referer.
        return redirect()->route('profile.edit')->with('success', __('Your password was changed.'));
    }
}
