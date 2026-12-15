<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;

// Whose records an account may see. With $all ('view trips' / 'view bills'): every company.
// Without it: only the account's own company, and an account linked to none sees nothing (id 0).
trait ScopesToTrucker
{
    protected function truckerScope(User $user, string $all): ?int
    {
        return $user->can($all) ? null : (int) ($user->trucker_id ?? 0);
    }

    // 404, not 403: another company's record does not exist as far as this account is concerned.
    protected function ensureOwn(User $user, string $all, object $record): void
    {
        $scope = $this->truckerScope($user, $all);

        abort_if($scope !== null && (int) $record->trucker_id !== $scope, 404);
    }
}
