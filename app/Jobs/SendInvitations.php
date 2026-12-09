<?php

namespace App\Jobs;

use App\Mail\InvitationMail;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

// Sends one batch of invites. Encrypted, because the links grant a role and the job row would
// otherwise hold them in plain text. NOT retried: a retry would email the whole batch again.
class SendInvitations implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    // Addresses per job: small enough to finish before the queue's retry_after (90 s).
    public const BATCH = 20;

    public int $tries = 1;

    public int $timeout = 80;

    /**
     * @param  array<string, string>  $links  email => sign-up link
     */
    public function __construct(
        public array $links,
        public string $inviter,
        public string $role,
    ) {
        $this->onQueue(config('notifications.queue'));
    }

    public function handle(): void
    {
        foreach ($this->links as $email => $link) {
            try {
                Mail::to($email)->send(new InvitationMail($this->inviter, $link, $this->role));
            } catch (Throwable $exception) {
                // One bad address costs only its own email.
                Log::warning('Invitation email could not be sent', ['error' => $exception->getMessage()]);
            }
        }
    }
}
