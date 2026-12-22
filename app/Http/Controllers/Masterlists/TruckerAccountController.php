<?php

namespace App\Http\Controllers\Masterlists;

use App\Http\Controllers\Controller;
use App\Http\Controllers\InvitationController;
use App\Jobs\SendInvitations;
use App\Models\Invitation;
use App\Models\Masterlist;
use App\Models\Role;
use App\Models\TruckerUser;
use App\Models\User;
use App\Support\AccessGuard;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

// Which user accounts sign in for a trucking company. Linking an account gives it that company's
// trips and bills, so it needs `edit users` and AccessGuard is asked about the account.
class TruckerAccountController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:edit users'),
            // An invite creates a way to sign in, so it needs what the Users page asks for it.
            new Middleware('permission:create users', only: ['invite', 'inviteLink', 'invites']),
        ];
    }

    public function index(Request $request, $id)
    {
        $trucker = $this->trucker((int) $id);

        // An account may sign in for several companies: this one is in its list (or is its active one).
        $accounts = DB::table('users')->whereIn('id', TruckerUser::ids((int) $trucker->id))
            ->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'email']);

        // Offered: accounts with the Trucker role that do not sign in for this company yet (they may have others).
        $free = $this->freeAccounts((int) $trucker->id)->orderBy('first_name')->get();

        // Only someone who may send invites is shown the form.
        $emails = $request->user()->can('create users') ? $this->knownEmails($trucker) : [];

        return view('masterlists.accounts', compact('trucker', 'accounts', 'free', 'emails'));
    }

    // The invites of this company nobody has used yet (the Edit trucker drawer's list). Resend and
    // cancel are the Users page's own routes (InvitationController).
    public function invites(Request $request, $id)
    {
        $trucker = $this->trucker((int) $id);

        return response()->json(['invitations' => InvitationController::present(Invitation::pending((int) $trucker->id), $request->user())]);
    }

    // Email a one-time sign-up link that gives the Trucker role and this company. The account is
    // made when the person registers (Invitation::linkCompany), like any invite from Users.
    public function invite(Request $request, $id)
    {
        $trucker = $this->trucker((int) $id);
        $made = $this->issue($request, $trucker);

        // The Edit drawer of Master Data asks for JSON; the Accounts page posts a form.
        if ($made['error'] !== null) {
            return $request->expectsJson()
                ? $this->errorResponse($made['error'], 422)
                : back()->withInput()->withErrors(['email' => $made['error']]);
        }

        SendInvitations::dispatch([$made['email'] => $made['link']], $request->user()->name, Role::TRUCKER);

        $message = 'Invite sent to ' . $made['email'] . '. They sign in for ' . $trucker->company_name . ' once they register.';

        return $request->expectsJson() ? $this->successResponse($message) : back()->with('success', $message);
    }

    // The same one-time link, handed back to be copied and sent by hand (chat, SMS) instead of emailed.
    // It is a way to sign in as much as the email is, so it needs the same permission and a throttle.
    public function inviteLink(Request $request, $id)
    {
        $trucker = $this->trucker((int) $id);
        $made = $this->issue($request, $trucker);

        if ($made['error'] !== null) {
            return $this->errorResponse($made['error'], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Invite link ready for ' . $made['email'] . '. It works once, for ' . Invitation::DAYS . ' days.',
            'link' => $made['link'],
        ]);
    }

    // Checks the address and makes the one-time invite for this company. A new invite for an address
    // replaces its earlier one (that link stops working). Returns ['error' => string|null, 'email', 'link'].
    private function issue(Request $request, object $trucker): array
    {
        $request->merge(['email' => is_string($request->input('email')) ? strtolower(trim($request->input('email'))) : $request->input('email')]);
        $email = $request->validate(['email' => ['required', 'string', 'email', 'max:255']])['email'];

        $roleId = (int) Role::query()->where('name', Role::TRUCKER)->value('id');

        // The same check the Users page makes: nobody gives a role whose access they lack.
        if (! $roleId || ! AccessGuard::for($request->user())->coversRole($roleId)) {
            return ['error' => 'You cannot invite someone with the Trucker role.', 'email' => $email, 'link' => null];
        }

        if (User::takenEmails([$email]) !== []) {
            return ['error' => $email . ' already has an account (or a deleted one). Link it from the Accounts page instead.', 'email' => $email, 'link' => null];
        }

        $token = Invitation::issue([$email], $roleId, (int) $request->user()->id, (int) $trucker->id)[$email];

        return ['error' => null, 'email' => $email, 'link' => route('register', ['invite' => $token])];
    }

    // The addresses already kept for this company: its contact and its drivers and crew. They are
    // only suggestions (the person typing may still enter another); an address that already has an
    // account is left out, and one that was invited and has not registered is marked.
    private function knownEmails(object $trucker): array
    {
        $known = [];

        if (filled($trucker->contact_email)) {
            $known[] = ['email' => $trucker->contact_email, 'name' => $trucker->contact_name ?: $trucker->company_name, 'note' => 'Company contact'];
        }

        foreach (DB::table('drivers')->whereNull('deleted_at')->where('trucker_id', $trucker->id)
            ->whereNotNull('email')->where('email', '!=', '')->orderBy('name')->get(['name', 'role', 'email']) as $driver) {
            $known[] = ['email' => $driver->email, 'name' => $driver->name, 'note' => $driver->role];
        }

        $known = collect($known)->unique(fn (array $row) => strtolower($row['email']))->values();
        $taken = array_flip(User::takenEmails($known->map(fn (array $row) => strtolower($row['email']))->all()));
        $pending = array_flip(Invitation::pending()->pluck('email')->map(fn ($email) => strtolower($email))->all());

        return $known
            ->reject(fn (array $row) => isset($taken[strtolower($row['email'])]))
            ->map(fn (array $row) => ['email' => strtolower($row['email']), 'name' => $row['name'], 'note' => $row['note'], 'pending' => isset($pending[strtolower($row['email'])])])
            ->values()
            ->all();
    }

    public function store(Request $request, $id)
    {
        $trucker = $this->trucker((int) $id);
        $validated = $request->validate(['user_id' => ['required', 'integer']], [], ['user_id' => 'account']);

        $account = $this->freeAccounts((int) $trucker->id)->find($validated['user_id']);

        if (! $account || ! AccessGuard::for($request->user())->coversUser((int) $account->id)) {
            return back()->withErrors(['user_id' => 'That account cannot be linked.']);
        }

        TruckerUser::link((int) $account->id, (int) $trucker->id);

        return back()->with('success', $account->name . ' now signs in for ' . $trucker->company_name . '.');
    }

    public function destroy(Request $request, $id, $user)
    {
        $account = User::query()->whereIn('id', TruckerUser::ids((int) $id))->find((int) $user) ?? abort(404);

        if (! AccessGuard::for($request->user())->coversUser((int) $account->id)) {
            return back()->withErrors(['user_id' => 'That account cannot be changed.']);
        }

        TruckerUser::unlink((int) $account->id, (int) $id);

        return back()->with('success', $account->name . ' was unlinked.');
    }

    // An outside company or one of our own: each has its own list.
    private function trucker(int $id): object
    {
        return Masterlist::find('truckers', $id) ?? Masterlist::find('internal-truckers', $id) ?? abort(404);
    }

    private function freeAccounts(int $truckerId)
    {
        return User::query()->whereNotIn('id', TruckerUser::ids($truckerId))
            ->whereHas('roles', fn ($roles) => $roles->where('name', Role::TRUCKER));
    }
}
