<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

// Which trucking companies a trucker account sees. A company filter is `null` (everyone: staff), an int (one company) or
// a list of ids (several), and every query takes it through apply(), so "one" and "all my companies combined" are the
// same code. The mode is a setting (System Configuration, Billing, Trucker accounts): `switch` = the company the
// account works in (users.trucker_id), `combined` = every company in its list. An account with none sees nothing (id 0).
class CompanyScope
{
    // The filter for this account and this "see everyone's" permission (view trips, view bills, view incidents).
    public static function for(User $user, string $all): int|array|null
    {
        if ($user->can($all)) {
            return null;
        }

        if (Setting::companyMode() === 'combined') {
            return self::ids($user) ?: [0];
        }

        return (int) ($user->trucker_id ?? 0);
    }

    // The companies this account acts for right now: the active one, or every one of its companies when combined.
    public static function ids(User $user): array
    {
        if ($user->trucker_id === null) {
            return [];
        }

        return Setting::companyMode() === 'combined'
            ? $user->companies()->pluck('id')->map(fn ($id) => (int) $id)->all()
            : [(int) $user->trucker_id];
    }

    // Narrows a query on `$column` (a trucker id) to the scope.
    public static function apply($query, string $column, int|array $scope)
    {
        return is_array($scope) ? $query->whereIn($column, $scope) : $query->where($column, $scope);
    }

    // Whether a record of this company is inside the scope (null = everyone's).
    public static function allows(int|array|null $scope, int $truckerId): bool
    {
        return $scope === null || (is_array($scope) ? in_array($truckerId, $scope, true) : $scope === $truckerId);
    }

    // Whether this account acts for the company (it has no "see everyone's" way in): contesting a report, picking drivers.
    public static function owns(User $user, int $truckerId): bool
    {
        return in_array($truckerId, self::ids($user), true);
    }
}
