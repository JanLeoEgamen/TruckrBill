<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Invitation;
use App\Models\User;
use App\Support\AccessGuard;
use App\Support\Notifier;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(Request $request): View
    {
        $token = $request->query('invite');
        $invite = $this->invitation($token);

        return view('auth.register', [
            'invite' => $invite,
            'inviteToken' => $invite ? $token : null,
            'deadInvite' => $token !== null && ! $invite,
        ]);
    }

    // The invitation behind a token, or null: unknown, used, expired, or its sender may no
    // longer give that role (asked again now, not only when it was sent).
    private function invitation(mixed $token): ?object
    {
        $invite = is_string($token) ? Invitation::findByToken($token) : null;
        $inviter = $invite ? User::find($invite->invited_by) : null;

        return $inviter && $inviter->can('create users') && AccessGuard::for($inviter)->coversRole((int) $invite->role_id)
            ? $invite
            : null;
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $token = $request->input('invite_token');
        $invite = $this->invitation($token);
        $dead = __('This invitation is no longer valid. Ask for a new one.');

        // Never fall back to a plain sign-up: the person would silently get a different role.
        if ($token !== null && ! $invite) {
            throw ValidationException::withMessages(['email' => $dead]);
        }

        $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class, ...($invite ? [Rule::in([$invite->email])] : [])],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            'email.in' => __('Use the email address the invitation was sent to.'),
        ]);

        $user = DB::transaction(function () use ($request, $invite, $dead) {
            if ($invite && ! Invitation::consume((int) $invite->invitation_id)) {
                throw ValidationException::withMessages(['email' => $dead]);
            }

            $user = User::create([
                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                // They filled the form themselves, so there is nothing more to ask (see EnsureProfileIsComplete).
                'profile_completed_at' => now(),
            ]);

            // Invited people get the role of their invite. Everyone else gets the self-registration role.
            $invite
                ? User::syncUserRoles((int) $user->id, [(int) $invite->role_id])
                : User::giveCustomerRole((int) $user->id);

            return $user;
        });

        event(new Registered($user));

        // The watchers hear about a new account (after the transaction has committed).
        Notifier::userRegistered((int) $user->id);

        Auth::login($user);

        // Back to the page they were sent away from (the welcome page's "order" buttons
        // lead through the menu's login), else the dashboard.
        return redirect()->intended(route('dashboard', absolute: false));
    }
}
