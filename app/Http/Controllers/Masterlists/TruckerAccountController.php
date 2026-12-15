<?php

namespace App\Http\Controllers\Masterlists;

use App\Http\Controllers\Controller;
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
        return [new Middleware('permission:edit users')];
    }

    public function index($id)
    {
        $trucker = $this->trucker((int) $id);

        $accounts = DB::table('users')->whereNull('deleted_at')->where('trucker_id', $trucker->id)
            ->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'email']);

        // Offered: accounts with the Trucker role that belong to no company yet.
        $free = $this->freeAccounts()->orderBy('first_name')->get();

        return view('masterlists.accounts', compact('trucker', 'accounts', 'free'));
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
