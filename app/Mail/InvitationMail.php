<?php

namespace App\Mail;

use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

// "You are invited": the one-time sign-up link. Sent by App\Jobs\SendInvitations.
class InvitationMail extends Mailable
{
    public function __construct(
        public string $inviter,
        public string $link,
        public string $role,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('You are invited to :app', ['app' => Setting::appName()]));
    }

    public function content(): Content
    {
        // Laravel's mail layout prints config('app.name'): make it the name from System Configuration.
        config(['app.name' => Setting::appName()]);

        return new Content(markdown: 'emails.invitation');
    }
}
