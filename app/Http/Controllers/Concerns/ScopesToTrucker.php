<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use App\Support\CompanyScope;

// Whose records an account may see. With $all ('view trips' / 'view bills'): every company.
// Without it: only the account's own company, and an account linked to none sees nothing (id 0).
trait ScopesToTrucker
{
    // null = every company, an int = one, a list = several (see CompanyScope).
    protected function truckerScope(User $user, string $all): int|array|null
    {
        return CompanyScope::for($user, $all);
    }

    // 404, not 403: another company's record does not exist as far as this account is concerned.
    protected function ensureOwn(User $user, string $all, object $record): void
    {
        $scope = $this->truckerScope($user, $all);

        abort_unless(CompanyScope::allows($scope, (int) $record->trucker_id), 404);
    }
}
