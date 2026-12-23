<?php

namespace App\Support;

use App\Models\User;
use App\Support\Dashboard\WorkQueue;

// The floating stickers: "Waiting for you" (WorkQueue) turned into one sticker per thing the person has to do,
// biggest worries first (an approval someone is waiting on before a plain reminder). The data is the
// work queue's own, so nobody sees a count they could not see on the dashboard, and a trucker account only counts
// its own company. The words and pictures live here, not in the script.
class ActionStickers
{
    // group.status => [icon name (drawn by ui/action-stickers.js), what to do, urgent]. A status that is not listed still gets a plain sticker, so a new
    // status in Trip / BillFlow never goes missing from the corner. Urgent ones are drawn solid.
    private const CATALOGUE = [
        'Trips.pending' => ['clipboard', 'Confirm your trips', true],
        'Trips.rate_asked' => ['message', 'Answer rate requests on the bill', false],
        'Trips.declined' => ['repeat', 'Reassign declined trips', false],
        'Trips.confirmed' => ['truck', 'Dispatch the trucks', false],
        'Trips.dispatched' => ['pin', 'Close trips on the road', false],
        'Bills.waiting_trucker' => ['check', 'Confirm your bill', true],
        'Bills.for_logistics' => ['pen', '1st approval', true],
        'Bills.for_manager' => ['shield', '2nd approval', true],
        'Bills.for_check' => ['search', 'Check the bills', true],
        'Bills.awaiting_si' => ['receipt', 'Send your invoice', true],
        'Bills.for_process' => ['folder', 'Process in BOS', false],
        'Bills.for_release' => ['banknote', 'Release the checks', false],
        'Bills.for_closing' => ['mail', 'Confirm your payment', true],
        'Bills.returned' => ['undo', 'Fix returned bills', false],
        'Incidents.open' => ['alert', 'Resolve incidents', true],
        'Incidents.pending' => ['shield', 'Approve incident reports', true],
        'Incidents.to_validate' => ['check', 'Validate incident reports', true],
        'Incidents.to_charge' => ['banknote', 'Charge incident reports', true],
        'Incidents.contestable' => ['alert', 'Contest incident reports', true],
        'Adjustments.for_first' => ['pen', 'Review billing adjustments', true],
        'Adjustments.for_final' => ['shield', 'Approve billing adjustments', true],
    ];

    // The order they are drawn in: money first, then the trips, then the rest.
    private const GROUP_ORDER = ['Bills' => 0, 'Incidents' => 1, 'Adjustments' => 1, 'Trips' => 2];

    public static function forUser(User $user): array
    {
        $queue = WorkQueue::forUser($user);
        $stickers = [];

        foreach ($queue['lines'] ?? [] as $line) {
            [$icon, $text, $urgent] = self::CATALOGUE[$line['group'] . '.' . $line['status']] ?? ['pin', $line['label'], false];

            $stickers[] = [
                'key' => $line['group'] . '.' . $line['status'],
                'icon' => $icon,
                'title' => __($text),
                'group' => __($line['group']),
                'count' => (int) $line['count'],
                'urgent' => $urgent,
                'url' => $line['url'],
                '_order' => [$urgent ? 0 : 1, self::GROUP_ORDER[$line['group']] ?? 9],
            ];
        }

        usort($stickers, fn (array $a, array $b) => $a['_order'] <=> $b['_order']);

        return array_map(fn (array $sticker) => array_diff_key($sticker, ['_order' => 1]), $stickers);
    }
}
