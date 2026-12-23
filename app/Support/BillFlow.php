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

    // Where a bill can still be given its RFP number: from the BOS upload on.
    public const RFP_STATUSES = ['for_process', 'for_release', 'for_closing', 'closed'];

    // The straight path, for the progress line on a bill.
    public const PATH = ['waiting_trucker', 'for_logistics', 'for_manager', 'for_check', 'awaiting_si', 'for_process', 'for_release', 'for_closing', 'closed'];

    // What happens next, for someone who is only watching.
    public const HINTS = [
        'waiting_trucker' => 'Waiting for the trucker to check the trips and confirm the billing.',
        'for_logistics' => 'Waiting for Logistics to give the 1st approval.',
        'for_manager' => 'Waiting for the Manager to give the 2nd approval.',
        'for_check' => 'Waiting for Finance to check the bill.',
        'awaiting_si' => 'Waiting for the trucker to send the sales invoice.',
        'for_process' => 'Waiting for Finance to put it in BOS and type the RFP number.',
        'for_release' => 'Waiting for Finance to release the check.',
        'for_closing' => 'Waiting for the trucker to confirm the payment arrived.',
        'closed' => 'Paid and closed. Nothing more to do.',
        'returned' => 'Waiting for Logistics to fix it and send it again.',
        'archived' => 'Disapproved. Its trips can be billed again.',
    ];

    // What to do, for the person whose turn it is.
    public const TODO = [
        'waiting_trucker' => 'Check the trips and the total. Confirm if they are right, or request an adjustment.',
        'for_logistics' => 'Check each trip and its rate, then give the 1st approval.',
        'for_manager' => 'Check the total, then give the 2nd approval.',
        'for_check' => 'Check the bill. The trucker is then asked for the sales invoice.',
        'awaiting_si' => 'Write your sales invoice for the total, then send a photo of it.',
        'for_process' => 'Download the BOS Excel file on the Bills page, upload it to BOS, then type the RFP number here, or for many bills at once under Bills, RFP numbers.',
        'for_release' => 'Release the check, then mark it here.',
        'for_closing' => 'When the payment arrives, confirm it. That closes the bill.',
        'returned' => 'Fix the rates, trips or adjustment below, then resubmit.',
    ];

    // step => label, from (status => permission needed there), to, reason (a written reason is required),
    // style of the button, ask (the question before a one-press step), intro (what a step with a form does).
    public const STEPS = [
        'confirm' => ['label' => 'Confirm billing', 'from' => ['waiting_trucker' => 'confirm bills'], 'to' => 'for_logistics', 'ask' => 'The trips and the total are right. The bill goes to Logistics for the 1st approval.'],
        'approve' => ['label' => 'Approve (1st)', 'from' => ['for_logistics' => 'approve-first bills'], 'to' => 'for_manager', 'ask' => 'The bill goes to the Manager for the 2nd approval.'],
        'final-approve' => ['label' => 'Approve (2nd)', 'from' => ['for_manager' => 'approve-final bills'], 'to' => 'for_check', 'ask' => 'The bill goes to Finance to be checked.'],
        'check' => ['label' => 'Checked, ask for invoice', 'from' => ['for_check' => 'check bills'], 'to' => 'awaiting_si', 'ask' => 'The trucker is asked to send the sales invoice.'],
        'invoice' => ['label' => 'Send invoice to Finance', 'from' => ['awaiting_si' => 'confirm bills'], 'to' => 'for_process', 'intro' => 'Finance gets your invoice and prepares the payment.'],
        'process' => ['label' => 'Processed', 'from' => ['for_process' => 'process bills'], 'to' => 'for_release', 'intro' => 'Type the RFP number BOS gave this bill. It then waits for the check to be released.'],
        'release' => ['label' => 'Release check', 'from' => ['for_release' => 'process bills'], 'to' => 'for_closing', 'ask' => 'The trucker is told the check is out and asked to confirm the payment.'],
        'receive' => ['label' => 'I received the payment', 'from' => ['for_closing' => 'confirm bills'], 'to' => 'closed', 'ask' => 'This closes the bill. It cannot be opened again.'],
        'resubmit' => ['label' => 'Resubmit', 'from' => ['returned' => 'adjust bills'], 'to' => 'waiting_trucker', 'reason' => 'What did you change?', 'intro' => 'The bill goes back to the trucker, and every approval starts again.'],
        'return-invoice' => ['label' => 'Return invoice', 'from' => ['for_process' => 'process bills'], 'to' => 'awaiting_si', 'reason' => 'What is wrong with the invoice?', 'style' => 'danger', 'intro' => 'The trucker is asked to send the invoice again.'],
        'not-received' => ['label' => 'Payment not received', 'from' => ['for_closing' => 'confirm bills'], 'to' => 'for_release', 'reason' => 'What is wrong?', 'style' => 'danger', 'intro' => 'Finance is asked to look at the payment again.'],
        // The trucker's answer while confirming, and only then: staff approve or disapprove.
        'request-adjustment' => [
            'label' => 'Request adjustment',
            'from' => ['waiting_trucker' => 'confirm bills'],
            'to' => 'returned', 'reason' => 'What needs to change?', 'style' => 'secondary',
            'intro' => 'Logistics fixes the bill and sends it again. Every approval starts over.',
        ],
        'disapprove' => [
            'label' => 'Disapprove',
            'from' => ['for_logistics' => 'approve-first bills', 'for_manager' => 'approve-final bills', 'for_check' => 'check bills', 'returned' => 'adjust bills'],
            'to' => 'archived', 'reason' => 'Why is this bill disapproved?', 'style' => 'danger',
            'intro' => 'The bill is archived and its trips are freed, so they can be billed again. This cannot be undone.',
        ],
    ];

    // The 1st approval, the 2nd approval and the check ('check bills') are abilities of the approval matrix
    // (App\Support\Approvals), the other names are permissions of a role: a step reads both the same way, through can().

    // Who a bill waits for, in one word, for the Bills list. A finished bill waits for nobody.
    public const WAITING_ON = [
        'waiting_trucker' => 'Trucker',
        'for_logistics' => 'Logistics',
        'for_manager' => 'Manager',
        'for_check' => 'Finance',
        'awaiting_si' => 'Trucker',
        'for_process' => 'Finance',
        'for_release' => 'Finance',
        'for_closing' => 'Trucker',
        'returned' => 'Logistics',
    ];

    // Whether this person has a step to take on a bill in $status (the bill page's "Your turn").
    public static function isTurnOf(string $status, \Illuminate\Contracts\Auth\Access\Authorizable $user): bool
    {
        foreach (self::STEPS as $definition) {
            $permission = $definition['from'][$status] ?? null;

            if ($permission !== null && $user->can($permission)) {
                return true;
            }
        }

        return false;
    }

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
            'for_check' => ['permission' => 'check bills'],
            'for_process', 'for_release' => ['permission' => 'process bills'],
            'returned' => ['permission' => 'adjust bills'],
            default => null,
        };
    }
}
