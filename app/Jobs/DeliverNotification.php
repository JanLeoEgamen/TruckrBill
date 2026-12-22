<?php

namespace App\Jobs;

use App\Support\Notifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

// One notification event, written by a queue worker so the request that caused it (a role
// change, a sign-up) never waits for it, and a burst of events is worked off at the worker's
// pace instead of piling onto the web server.
//
// Retry-safe: everything that can fail (reads, the ONE bulk insert) comes before
// anything is saved, and the insert is a single statement, so a retry can never write
// half of it or write it twice.
class DeliverNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    // A notification is worth little by the time this has waited minutes: give up quickly.
    public int $maxExceptions = 2;

    public int $timeout = 30;

    /**
     * @param  string  $kind  'user' (one event about one account), 'work' (a trip or a bill) or 'announcement'.
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public string $kind,
        public array $data,
        public ?int $actorId = null,
    ) {
        $this->onQueue(config('notifications.queue'));
    }

    /** @return int[] seconds to wait before attempt 2, 3 */
    public function backoff(): array
    {
        return [5, 30];
    }

    public function handle(): void
    {
        match ($this->kind) {
            'work' => Notifier::deliverWork($this->data, $this->actorId),
            'announcement' => Notifier::deliverAnnouncement($this->data),
            default => Notifier::deliver($this->data['user_id'], $this->data['event'], $this->data['context'] ?? [], $this->actorId),
        };
    }

    // All attempts used: the change is saved, only its notification is lost. Say so.
    public function failed(Throwable $exception): void
    {
        Log::error('Notification could not be delivered', [
            'kind' => $this->kind,
            'data' => $this->data,
            'error' => $exception->getMessage(),
        ]);
    }
}
