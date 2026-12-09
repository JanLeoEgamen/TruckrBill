<?php

namespace App\Jobs;

use App\Models\Setting;
use App\Support\GoogleChat;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

// The Google Chat copy of ONE notification event: one job for everybody told about it,
// pushed by Notifier after the in-app rows were written (same shape as
// SendNotificationEmails).
//
// NOT retried (tries = 1): a retry would message again everyone who already got it. Each
// person is tried on its own; people without a Google account on file, or who have not added
// the Chat app, are skipped (GoogleChat::message() answers false), never an error.
class SendGoogleChatMessages implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    // One call to find the space and one to post, per person, each with a short timeout.
    public int $timeout = 120;

    /**
     * @param  array<int, array{user_id: int, title: string, body: ?string, url: ?string, record_id?: ?int, type?: ?string}>  $messages
     */
    public function __construct(public array $messages)
    {
        $this->onQueue(config('notifications.queue'));
    }

    public function handle(): void
    {
        // Their Google ids (and whether they were welcomed) in ONE query; an account that never
        // signed in with Google has no id.
        $people = DB::table('users')
            ->whereIn('id', array_column($this->messages, 'user_id'))
            ->whereNull('deleted_at')
            ->whereNotNull('google_id')
            ->get(['id', 'google_id', 'google_chat_welcomed_at'])
            ->keyBy('id');

        // Welcomed in this run already (the mark is also in the database).
        $welcomed = [];

        $app = $this->appName();

        foreach ($this->messages as $message) {
            $person = $people[$message['user_id']] ?? null;
            $googleId = $person->google_id ?? null;

            if (! $googleId) {
                continue;
            }

            // The first thing anyone gets from the app is the Welcome, never a notification.
            if ($person->google_chat_welcomed_at === null && empty($welcomed[$person->id])) {
                $welcomed[$person->id] = true;
                GoogleChat::welcome((int) $person->id, (string) $googleId);
            }

            GoogleChat::message((string) $googleId, [
                'title' => $message['title'],
                'body' => $message['body'] ?? null,
                'url' => $message['url'] ?? null,
                'type' => $message['type'] ?? null,
                'chat_body' => $message['chat_body'] ?? null,
                'points' => $message['points'] ?? [],
                'points_title' => $message['points_title'] ?? null,
                'button' => $message['button'] ?? null,
                'app' => $app,
            ]);
        }
    }

    protected function appName(): string
    {
        try {
            return Setting::appName();
        } catch (Throwable) {
            return '';
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Google Chat messages could not be sent', ['error' => $exception->getMessage()]);
    }
}
