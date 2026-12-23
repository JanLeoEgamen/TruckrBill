<?php

namespace App\Models;

use App\Support\AccessGuard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Pending email invites. A row is a one-time ticket, not a record to keep: using or cancelling
// it deletes it (no soft delete).
class Invitation
{
    protected const TABLE = 'invitations';

    public const DAYS = 7;

    // How long an expired invite stays listed (so it can be resent) before it is removed.
    protected const KEEP_EXPIRED_DAYS = 30;

    // One new invite per address, replacing any earlier one (its link stops working).
    // Returns [email => token]; only the token's hash is stored.
    // $truckerId: the company the person will sign in for (invites from a trucker's Accounts page).
    public static function issue(array $emails, int $roleId, int $inviterId, ?int $truckerId = null): array
    {
        $tokens = [];
        $rows = [];

        foreach ($emails as $email) {
            $tokens[$email] = Str::random(40);
            $rows[] = [
                'email' => $email,
                'token_hash' => hash('sha256', $tokens[$email]),
                'role_id' => $roleId,
                'trucker_id' => $truckerId,
                'invited_by' => $inviterId,
                'expires_at' => now()->addDays(self::DAYS),
            ];
        }

        DB::transaction(function () use ($emails, $rows) {
            DB::table(self::TABLE)
                ->whereIn('email', $emails)
                ->orWhere('expires_at', '<', now()->subDays(self::KEEP_EXPIRED_DAYS))
                ->delete();

            // In slices: one statement has a limit on its parameters.
            foreach (array_chunk($rows, 500) as $slice) {
                DB::table(self::TABLE)->insert($slice);
            }
        });

        return $tokens;
    }

    // The unexpired invite behind a token, with its role's name.
    public static function findByToken(string $token): ?object
    {
        return self::withNames()
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->first();
    }

    // The invite behind a token that may be used right now, or null: unknown, used, expired, or
    // its sender may no longer give that role (asked again now, not only when it was sent).
    // The form sign-up and "Continue with Google" both come through here.
    public static function usable(mixed $token): ?object
    {
        $invite = is_string($token) && $token !== '' ? self::findByToken($token) : null;
        $inviter = $invite ? User::find($invite->invited_by) : null;

        return $inviter && $inviter->can('create users') && AccessGuard::for($inviter)->coversRole((int) $invite->role_id)
            ? $invite
            : null;
    }

    // Called inside the sign-up transaction, after the account exists: an invite from a company's
    // Accounts page makes the new account sign in for that company. A company deleted meanwhile
    // is skipped (the person still gets the role; staff can link them later).
    public static function linkCompany(object $invite, int $userId): void
    {
        if (empty($invite->trucker_id)) {
            return;
        }

        $alive = DB::table('truckers')->where('id', $invite->trucker_id)->whereNull('deleted_at')->exists();

        if ($alive) {
            TruckerUser::link($userId, (int) $invite->trucker_id);
        }
    }

    // Invites nobody has used yet, expired ones too, newest first. One whose address got an
    // account some other way is left out: it can never be used. $truckerId: only the invites made
    // for that company (the Edit trucker drawer).
    public static function pending(?int $truckerId = null): Collection
    {
        $invites = self::withNames()
            ->when($truckerId !== null, fn ($query) => $query->where(self::TABLE . '.trucker_id', $truckerId))
            ->orderByDesc('expires_at')->orderBy('email')->get();
        $taken = array_flip(User::takenEmails($invites->pluck('email')->all()));

        return $invites->reject(fn (object $invite) => isset($taken[$invite->email]));
    }

    public static function findPending(int $invitationId): ?object
    {
        $invite = self::withNames()->where('invitation_id', $invitationId)->first();

        return $invite && User::takenEmails([$invite->email]) === [] ? $invite : null;
    }

    // Replace the link of one invite and restart its clock. Returns the new token.
    public static function renew(int $invitationId, int $inviterId): string
    {
        $token = Str::random(40);

        DB::table(self::TABLE)->where('invitation_id', $invitationId)->update([
            'token_hash' => hash('sha256', $token),
            'invited_by' => $inviterId,
            'expires_at' => now()->addDays(self::DAYS),
        ]);

        return $token;
    }

    // Use it up, or cancel it. False when another request got there first.
    public static function consume(int $invitationId): bool
    {
        return DB::table(self::TABLE)->where('invitation_id', $invitationId)->delete() === 1;
    }

    protected static function withNames()
    {
        return DB::table(self::TABLE)
            ->join('roles', 'roles.id', '=', self::TABLE . '.role_id')
            ->join('users as inviters', 'inviters.id', '=', self::TABLE . '.invited_by')
            ->select([
                self::TABLE . '.*',
                'roles.name as role_name',
                DB::raw(User::fullNameSql('inviters') . ' as inviter_name'),
            ]);
    }
}
