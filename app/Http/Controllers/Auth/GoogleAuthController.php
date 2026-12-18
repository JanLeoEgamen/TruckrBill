<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Invitation;
use App\Models\User;
use App\Support\Notifier;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

// "Continue with Google": sign in, or sign up, with a Google account. Off until
// GOOGLE_CLIENT_ID is set, so a fresh install shows no dead button.
class GoogleAuthController extends Controller
{
    // Where the invite token waits while the person is at Google.
    private const INVITE_SESSION_KEY = 'google_invite';

    // Send the visitor to Google's consent screen.
    public function redirect(Request $request): SymfonyRedirect
    {
        abort_unless(self::enabled(), 404);

        // An invited person keeps their invite across the trip to Google: it rides in the
        // session (never in Google's redirect), and is checked again when they come back.
        // Always overwritten, so a token from an earlier visit cannot leak into this one.
        $token = $request->query('invite');
        $request->session()->put(self::INVITE_SESSION_KEY, is_string($token) && $token !== '' ? $token : null);

        return Socialite::driver('google')->redirect();
    }

    // Google sends the visitor back here with a code; swap it for their profile.
    public function callback(Request $request): RedirectResponse
    {
        abort_unless(self::enabled(), 404);

        // Taken out at once: whatever happens next, the invite is not kept for another try.
        $inviteToken = $request->session()->pull(self::INVITE_SESSION_KEY);

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            // Denied consent, an expired state (back button), Google down: all end up here.
            report($e);

            return $this->back(__('Google sign-in did not complete. Please try again.'), $inviteToken);
        }

        // An unverified address proves nothing, and we match accounts on the email.
        $raw = (array) ($google->user ?? []);

        if (! filter_var($raw['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN) || ! $google->getEmail()) {
            return $this->back(__('Your Google email address is not verified.'), $inviteToken);
        }

        $email = Str::lower($google->getEmail());
        $googleId = (string) $google->getId();

        // withTrashed: users.email is unique even for soft deleted rows, so a removed
        // account must be refused here, not hit by a duplicate insert below.
        $user = User::withTrashed()->where('google_id', $googleId)->first()
            ?? User::withTrashed()->where('email', $email)->first();

        if ($user?->trashed()) {
            return $this->back(__('This account has been deactivated. Contact an administrator.'), $inviteToken);
        }

        // Same email, but already tied to a different Google account: not ours to take over.
        if ($user && $user->google_id && $user->google_id !== $googleId) {
            return $this->back(__('This email is linked to a different Google account.'), $inviteToken);
        }

        $isNew = ! $user;
        $invite = null;

        if ($isNew && $inviteToken !== null) {
            // Never fall back to a Customer sign-up: the person would silently get another role.
            $invite = Invitation::usable($inviteToken);

            if (! $invite) {
                return $this->back(__('This invitation is no longer valid. Ask for a new one.'), $inviteToken);
            }

            // The role is for that address, not for whoever holds the link.
            if (Str::lower($invite->email) !== $email) {
                return $this->back(__('Use the Google account of the email address the invitation was sent to.'), $inviteToken);
            }
        }

        if ($isNew) {
            // New accounts become customers, like /register (see security.md), unless an invite
            // says otherwise. The password is random and unknown: they use Google, or "Forgot
            // your password?" to set one.
            $user = DB::transaction(function () use ($invite, $raw, $google, $email, $googleId) {
                if ($invite && ! Invitation::consume((int) $invite->invitation_id)) {
                    return null;
                }

                $user = (new User)->forceFill([
                    'first_name' => $raw['given_name'] ?? Str::before((string) $google->getName(), ' '),
                    'last_name' => $raw['family_name'] ?? '',
                    'email' => $email,
                    'password' => Hash::make(Str::random(40)),
                    'google_id' => $googleId,
                    'email_verified_at' => now(),
                ]);
                $user->save();

                if ($invite) {
                    User::syncUserRoles((int) $user->id, [(int) $invite->role_id]);
                    Invitation::linkCompany($invite, (int) $user->id);
                } else {
                    User::giveCustomerRole((int) $user->id);
                }

                return $user;
            });

            // Another click used the invite first.
            if (! $user) {
                return $this->back(__('This invitation is no longer valid. Ask for a new one.'), $inviteToken);
            }

            event(new Registered($user));

            Notifier::userRegistered((int) $user->id);
        } elseif (! $user->google_id) {
            // First Google sign-in of an existing account: link it.
            $user->forceFill(['google_id' => $googleId])->save();
        }

        Auth::login($user);
        request()->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    // Whether the button shows and the routes answer.
    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    // An invited person goes back to their invite (its form shows the error), others to the login.
    private function back(string $message, ?string $inviteToken = null): RedirectResponse
    {
        return ($inviteToken !== null
            ? redirect()->route('register', ['invite' => $inviteToken])
            : redirect()->route('login'))->withErrors(['email' => $message]);
    }
}
