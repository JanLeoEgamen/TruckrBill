<?php

namespace App\Http\Controllers;

use App\Jobs\SendInvitations;
use App\Models\Invitation;
use App\Models\User;
use App\Support\AccessGuard;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

// The pending invites listed in the Users page's Invite drawer: look, resend, cancel.
// Sending a new one is UserController::invite().
class InvitationController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:create users')];
    }

    public function index(Request $request)
    {
        return response()->json(['invitations' => self::present(Invitation::pending(), $request->user())]);
    }

    // The rows of a pending list (here and in the Edit trucker drawer): text and the two action addresses.
    public static function present(Collection $invites, User $viewer): Collection
    {
        $guard = AccessGuard::for($viewer);

        return $invites->map(function (object $invite) use ($guard) {
            $expires = Carbon::parse($invite->expires_at);
            // No buttons for a role with more access than yours: the actions would refuse.
            $manageable = $guard->coversRole((int) $invite->role_id);

            return [
                'email' => $invite->email,
                'details' => $invite->role_name . ' · invited by ' . $invite->inviter_name . ' · '
                    . ($expires->isPast() ? 'expired ' : 'expires ') . $expires->format('M j, g:i A'),
                'resend_url' => $manageable ? route('invitations.resend', $invite->invitation_id) : null,
                'cancel_url' => $manageable ? route('invitations.destroy', $invite->invitation_id) : null,
            ];
        })->values();
    }

    // A new link (the old one stops working) with a fresh expiry, emailed again.
    public function resend(Request $request, $id)
    {
        $invite = $this->manageable($request, (int) $id);
        $token = Invitation::renew((int) $id, (int) $request->user()->id);

        SendInvitations::dispatch(
            [$invite->email => route('register', ['invite' => $token])],
            $request->user()->name,
            $invite->role_name,
        );

        return $this->successResponse('Invite sent again to ' . $invite->email . '.');
    }

    public function destroy(Request $request, $id)
    {
        $invite = $this->manageable($request, (int) $id);

        Invitation::consume((int) $id);

        return $this->successResponse('Invite to ' . $invite->email . ' cancelled.');
    }

    // The pending invite, or a 404 / 403 reply.
    private function manageable(Request $request, int $id): object
    {
        $invite = Invitation::findPending($id) ?? abort($this->errorResponse('This invite is no longer pending.', 404));

        if (! AccessGuard::for($request->user())->coversRole((int) $invite->role_id)) {
            abort($this->errorResponse('This invite gives a role with access you do not have.', 403));
        }

        return $invite;
    }
}
