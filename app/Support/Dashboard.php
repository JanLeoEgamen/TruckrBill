<?php

namespace App\Support;

use App\Models\User;

// Which dashboard widgets a person gets, and what each one shows. The list is config/dashboard.php;
// the data methods are classes under App\Support\Dashboard\.
//
// @can in the view only decides what is DRAWN. This class is the gate for the data: a widget the
// person may not see is not in the result and its data method never runs, so nothing is read for it
// and nothing can reach the page.
class Dashboard
{
    // The widgets $user may see and that have something to show: key => [view, data].
    // Rows several widgets share are read once for the whole pass (Memo).
    public static function widgetsFor(User $user): array
    {
        return Memo::during(fn () => self::readWidgets($user));
    }

    private static function readWidgets(User $user): array
    {
        $widgets = [];

        foreach (config('dashboard.widgets') as $key => $widget) {
            if (! self::allows($user, $widget)) {
                continue;
            }

            $data = call_user_func($widget['data'], $user);

            // null = nothing to show.
            if ($data === null) {
                continue;
            }

            $widgets[$key] = [
                'view' => $widget['view'],
                'data' => $data,
            ];
        }

        return $widgets;
    }

    // The widget's own permission, plus (when it names any) at least one of those it `requires`.
    public static function allows(User $user, array $widget): bool
    {
        if (! $user->can($widget['permission'])) {
            return false;
        }

        $requires = $widget['requires'] ?? [];

        return $requires === [] || $user->canAny($requires);
    }
}
