<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// The step after a first "Continue with Google": Google gave us a name and an email, the app
// also needs the name to be right. Until it is saved the
// `profile.complete` middleware sends the user back here. A module that needs more about a person
// (a phone number, a licence) adds its fields here and in the register form.
class CompleteProfileController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if ($request->user()->profile_completed_at) {
            return redirect()->route('dashboard');
        }

        return view('auth.complete-profile', ['user' => $request->user()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->profile_completed_at) {
            return redirect()->route('dashboard');
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
        ]);

        $user->forceFill($validated + ['profile_completed_at' => now()])->save();

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
