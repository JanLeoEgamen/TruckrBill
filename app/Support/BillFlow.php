<?php

namespace App\Support;

// The life of a bill: which button exists in which status, who may press it and where it leads.
// The controller, the bill page and the routes all read this one table.
class BillFlow
{
    public const STATUSES = [
        'waiting_trucker' => 'Waiting for trucker',
        'for_logistics' => 'For 1st approval',
        'for_manager' => 'For 2nd approval',
        'for_check' => 'For check',
        'awaiting_si' => 'Awaiting SI',
        'for_process' => 'For process',
        'for_release' => 'For release',
        'for_closing' => 'For closing',
        'closed' => 'Closed',
        'returned' => 'Returned',
        'archived' => 'Archived',
    ];

    // The straight path, for the progress line on a bill.
    public const PATH = ['waiting_trucker', 'for_logistics', 'for_manager', 'for_check', 'awaiting_si', 'for_process', 'for_release', 'for_closing', 'closed'];

    // step => label, from (status => permission needed there), to, reason (a written reason is required),
    // style of the button.
    public const STEPS = [
        'confirm' => ['label' => 'Confirm billing', 'from' => ['waiting_trucker' => 'confirm bills'], 'to' => 'for_logistics'],
        'approve' => ['label' => 'Approve (1st)', 'from' => ['for_logistics' => 'approve-first bills'], 'to' => 'for_manager'],
        'final-approve' => ['label' => 'Approve (2nd)', 'from' => ['for_manager' => 'approve-final bills'], 'to' => 'for_check'],
        'check' => ['label' => 'Checked, ask for invoice', 'from' => ['for_check' => 'process bills'], 'to' => 'awaiting_si'],
        'invoice' => ['label' => 'Send invoice to Finance', 'from' => ['awaiting_si' => 'confirm bills'], 'to' => 'for_process'],
        'process' => ['label' => 'Processed', 'from' => ['for_process' => 'process bills'], 'to' => 'for_release'],
        'release' => ['label' => 'Release check', 'from' => ['for_release' => 'process bills'], 'to' => 'for_closing'],
        'receive' => ['label' => 'I received the payment', 'from' => ['for_closing' => 'confirm bills'], 'to' => 'closed'],
        'resubmit' => ['label' => 'Resubmit', 'from' => ['returned' => 'adjust bills'], 'to' => 'waiting_trucker', 'reason' => 'What did you change?'],
        'return-invoice' => ['label' => 'Return invoice', 'from' => ['for_process' => 'process bills'], 'to' => 'awaiting_si', 'reason' => 'What is wrong with the invoice?', 'style' => 'danger'],
        'not-received' => ['label' => 'Payment not received', 'from' => ['for_closing' => 'confirm bills'], 'to' => 'for_release', 'reason' => 'What is wrong?', 'style' => 'danger'],
        'request-adjustment' => [
            'label' => 'Request adjustment',
            'from' => ['waiting_trucker' => 'confirm bills', 'for_logistics' => 'approve-first bills', 'for_manager' => 'approve-final bills', 'for_check' => 'process bills'],
            'to' => 'returned', 'reason' => 'What needs to change?', 'style' => 'secondary',
        ],
        'disapprove' => [
            'label' => 'Disapprove',
            'from' => ['for_logistics' => 'approve-first bills', 'for_manager' => 'approve-final bills', 'for_check' => 'process bills', 'returned' => 'adjust bills'],
            'to' => 'archived', 'reason' => 'Why is this bill disapproved? Its trips will be billed again.', 'style' => 'danger',
        ],
    ];

    // The permission that opens $step on a bill in $status; null = the step does not exist there.
    public static function permission(string $step, string $status): ?string
    {
        return self::STEPS[$step]['from'][$status] ?? null;
    }

    // Who is told when a bill arrives in a status: the trucker, or the staff who hold a permission.
    public static function waitingFor(string $status, int $truckerId): ?array
    {
        return match ($status) {
            'waiting_trucker', 'awaiting_si', 'for_closing' => ['trucker_id' => $truckerId],
            'for_logistics' => ['permission' => 'approve-first bills'],
            'for_manager' => ['permission' => 'approve-final bills'],
            'for_check', 'for_process', 'for_release' => ['permission' => 'process bills'],
            'returned' => ['permission' => 'adjust bills'],
            default => null,
        };
    }
}
