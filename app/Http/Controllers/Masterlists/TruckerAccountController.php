<?php

namespace App\Http\Controllers\Masterlists;

use App\Http\Controllers\Controller;
use App\Jobs\SendInvitations;
use App\Models\Invitation;
use App\Models\Masterlist;
use App\Models\Role;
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
            new Middleware('permission:create users', only: ['invite']),
        ];
    }

    public function index(Request $request, $id)
    {
        $trucker = $this->trucker((int) $id);

        $accounts = DB::table('users')->whereNull('deleted_at')->where('trucker_id', $trucker->id)
            ->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'email']);

        // Offered: accounts with the Trucker role that belong to no company yet.
        $free = $this->freeAccounts()->orderBy('first_name')->get();

        // Only someone who may send invites is shown the form.
        $emails = $request->user()->can('create users') ? $this->knownEmails($trucker) : [];

        return view('masterlists.accounts', compact('trucker', 'accounts', 'free', 'emails'));
    }

    // Email a one-time sign-up link that gives the Trucker role and this company. The account is
    // made when the person registers (Invitation::linkCompany), like any invite from Users.
    public function invite(Request $request, $id)
    {
        $trucker = $this->trucker((int) $id);
        $request->merge(['email' => is_string($request->input('email')) ? strtolower(trim($request->input('email'))) : $request->input('email')]);
        $validated = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $email = $validated['email'];

        $roleId = (int) Role::query()->where('name', Role::TRUCKER)->value('id');

        // The same check the Users page makes: nobody gives a role whose access they lack.
        if (! $roleId || ! AccessGuard::for($request->user())->coversRole($roleId)) {
            return back()->withInput()->withErrors(['email' => 'You cannot invite someone with the Trucker role.']);
        }

        if (User::takenEmails([$email]) !== []) {
            return back()->withInput()->withErrors(['email' => $email . ' already has an account (or a deleted one). Link it below instead.']);
        }

        $link = route('register', ['invite' => Invitation::issue([$email], $roleId, (int) $request->user()->id, (int) $trucker->id)[$email]]);

        SendInvitations::dispatch([$email => $link], $request->user()->name, Role::TRUCKER);

        return back()->with('success', 'Invite sent to ' . $email . '. They sign in for ' . $trucker->company_name . ' once they register.');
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

        $account = $this->freeAccounts()->find($validated['user_id']);

        if (! $account || ! AccessGuard::for($request->user())->coversUser((int) $account->id)) {
            return back()->withErrors(['user_id' => 'That account cannot be linked.']);
        }

        DB::table('users')->where('id', $account->id)->update(['trucker_id' => $trucker->id, 'updated_at' => now()]);

        return back()->with('success', $account->name . ' now signs in for ' . $trucker->company_name . '.');
    }

    public function destroy(Request $request, $id, $user)
    {
        $account = User::query()->where('trucker_id', (int) $id)->find((int) $user) ?? abort(404);

        if (! AccessGuard::for($request->user())->coversUser((int) $account->id)) {
            return back()->withErrors(['user_id' => 'That account cannot be changed.']);
        }

        DB::table('users')->where('id', $account->id)->update(['trucker_id' => null, 'updated_at' => now()]);

        return back()->with('success', $account->name . ' was unlinked.');
    }

    // An outside company or one of our own: each has its own list.
    private function trucker(int $id): object
    {
        return Masterlist::find('truckers', $id) ?? Masterlist::find('internal-truckers', $id) ?? abort(404);
    }

    private function freeAccounts()
    {
        return User::query()->whereNull('trucker_id')
            ->whereHas('roles', fn ($roles) => $roles->where('name', Role::TRUCKER));
    }
}
