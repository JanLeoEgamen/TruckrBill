<?php

namespace App\Models;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Which trucking companies an account may sign in for (table `trucker_user`). `users.trucker_id` is the ACTIVE
// company, the one every page is scoped to, so it must always be one of these or null: write it only through here
// (link, unlink, switch). Reads of "the accounts of a company" use ids(), which also counts a company set straight
// on the user row (older data and tests).
class TruckerUser
{
    protected const TABLE = 'trucker_user';

    // The companies of one account, not deleted, by name: [{id, code, company_name}].
    public static function companiesOf(int $userId, ?int $active = null): Collection
    {
        return DB::table('truckers')
            ->whereNull('truckers.deleted_at')
            ->where(function ($query) use ($userId, $active) {
                $query->whereIn('truckers.id', DB::table(self::TABLE)->where('user_id', $userId)->select('trucker_id'));

                if ($active) {
                    $query->orWhere('truckers.id', $active);
                }
            })
            ->orderBy('company_name')
            ->get(['truckers.id', 'truckers.code', 'truckers.company_name']);
    }

    // The ids of the accounts of one company (deleted accounts left out).
    public static function ids(int $truckerId): Collection
    {
        return DB::table('users')
            ->whereNull('deleted_at')
            ->where(function ($query) use ($truckerId) {
                $query->where('trucker_id', $truckerId)
                    ->orWhereIn('id', DB::table(self::TABLE)->where('trucker_id', $truckerId)->select('user_id'));
            })
            ->pluck('id');
    }

    // Lets the account use the company. An account with no active company starts on it.
    public static function link(int $userId, int $truckerId): void
    {
        DB::transaction(function () use ($userId, $truckerId) {
            $exists = DB::table(self::TABLE)->where('user_id', $userId)->where('trucker_id', $truckerId)->exists();

            if (! $exists) {
                DB::table(self::TABLE)->insert(['user_id' => $userId, 'trucker_id' => $truckerId, 'created_at' => now()]);
            }

            DB::table('users')->where('id', $userId)->whereNull('trucker_id')
                ->update(['trucker_id' => $truckerId, 'updated_at' => now()]);
        });
    }

    // Takes the company away. If it was the active one the account moves to another of its companies, else to none.
    public static function unlink(int $userId, int $truckerId): void
    {
        DB::transaction(function () use ($userId, $truckerId) {
            DB::table(self::TABLE)->where('user_id', $userId)->where('trucker_id', $truckerId)->delete();

            $active = DB::table('users')->where('id', $userId)->lockForUpdate()->value('trucker_id');

            if ((int) $active === $truckerId) {
                $next = self::companiesOf($userId)->first(fn (object $company) => (int) $company->id !== $truckerId);

                DB::table('users')->where('id', $userId)->update(['trucker_id' => $next?->id, 'updated_at' => now()]);
            }
        });
    }

    // Makes one of the account's own companies the active one. False when it is not theirs.
    public static function switch(int $userId, int $truckerId): bool
    {
        $mine = self::companiesOf($userId, (int) DB::table('users')->where('id', $userId)->value('trucker_id'))
            ->contains(fn (object $company) => (int) $company->id === $truckerId);

        if (! $mine) {
            return false;
        }

        DB::table('users')->where('id', $userId)->update(['trucker_id' => $truckerId, 'updated_at' => now()]);

        return true;
    }
}
