<?php

namespace App\Support;

use App\Models\User;
use App\Support\Dashboard\WorkQueue;

// What the "well done" screen (ui/celebrate.js) offers after a milestone: the next thing of the same kind this person has
// to do ("Confirm another trip"), so the screen stays until they continue or go on. It is the person's own work queue
// (the same numbers as the dashboard and the stickers, so nobody is offered a page they cannot open, a trucker account only
// counts its own company), and it is null when nothing is left, so a finished queue just celebrates and fades.
class CelebrateNext
{
    // kind => [work queue line (group.status), the button's words].
    private const QUEUE = [
        'trip-confirmed' => ['Trips.pending', 'Confirm another trip'],
        'trip-dispatched' => ['Trips.confirmed', 'Dispatch another truck'],
        'trip-closed' => ['Trips.dispatched', 'Close another trip'],
        'incident-approved' => ['Incidents.pending', 'Approve another report'],
        'incident-validated' => ['Incidents.to_validate', 'Validate another report'],
        'incident-charged' => ['Incidents.to_charge', 'Charge another report'],
    ];

    // A bill step: the bill's status BEFORE the step decides what "another" is (the next bill waiting in that same step).
    private const BILL = [
        'waiting_trucker' => 'Confirm another bill',
        'for_logistics' => 'Approve another bill',
        'for_manager' => 'Approve another bill',
        'for_check' => 'Check another bill',
        'awaiting_si' => 'Send another invoice',
        'for_process' => 'Process another bill',
        'for_release' => 'Release another check',
        'for_closing' => 'Confirm another payment',
        'returned' => 'Fix another bill',
    ];

    // Not a queue: the same form again, for the person who may open it.
    private const AGAIN = [
        'schedule-saved' => ['schedule.create', 'upload trips', 'Upload another schedule'],
        'trip-added' => ['trips.create', 'upload trips', 'Add another trip'],
    ];

    // {label, url, count|null}, or null when there is nothing to offer. `$from` is a bill's status before its step.
    public static function for(User $user, ?string $kind, ?string $from = null): ?array
    {
        if ($kind === null) {
            return null;
        }

        if (isset(self::AGAIN[$kind])) {
            [$route, $permission, $label] = self::AGAIN[$kind];

            return $user->can($permission) ? ['label' => __($label), 'url' => route($route), 'count' => null] : null;
        }

        if (in_array($kind, ['bill-step', 'bill-closed'], true)) {
            $key = 'Bills.' . $from;
            $label = self::BILL[$from] ?? null;
        } else {
            [$key, $label] = self::QUEUE[$kind] ?? [null, null];
        }

        if ($key === null || $label === null) {
            return null;
        }

        foreach (WorkQueue::forUser($user)['lines'] ?? [] as $line) {
            if ($line['group'] . '.' . $line['status'] === $key && (int) $line['count'] > 0) {
                return ['label' => __($label), 'url' => $line['url'], 'count' => (int) $line['count']];
            }
        }

        return null;
    }
}
