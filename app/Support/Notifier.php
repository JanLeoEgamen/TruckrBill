<?php

namespace App\Support;

use App\Jobs\DeliverNotification;
use App\Jobs\SendNotificationEmails;
use App\Models\Announcement;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;

// Who is told what when something happens. Call ONE method after the event has been saved
// (after the transaction, never inside it):
//
//   Notifier::roleChanged($userId);
//
// Built to cost the request next to nothing and to survive a rush:
//  - the request only pushes a small job (one row in the queue); a queue worker does
//    the rest (App\Jobs\DeliverNotification, queue config('notifications.queue')),
//    so a burst of events is worked off at the worker's pace, retried when it fails
//    (3 tries, backoff 5 s / 30 s) and reported when it gives up;
//  - pushing is wrapped in rescue(): a notification that cannot even be queued is
//    reported to the log and can never turn a saved change into an error;
//  - one event is a handful of queries (the record, the people, ONE bulk insert),
//    however many people are told. The bell finds them by polling (ui/notifications.js).
//
// Who is told:
//  - the PERSON the event is about, in their words ("Your access was updated");
//  - every WATCHER (System Configuration -> Notifications) gets a copy of every
//    event, in staff words ("Jane's access was updated"), except the watcher who
//    caused the event (they know);
//  - STAFF_ONLY events (someone just signed up) go to the watchers only.
//
// A new event = a constant + a method + two texts (person / watcher) + a NotificationTest case.
// When a later module has its own records (a bill, a trip), copy the pattern: its own kind in
// DeliverNotification, its own deliver*() here, and pass the record's id as `record_id`.
class Notifier
{
    public const USER_REGISTERED = 'user_registered';

    public const ROLE_CHANGED = 'role_changed';

    public const PASSWORD_RESET_BY_STAFF = 'password_reset_by_staff';

    public const ANNOUNCEMENT = 'announcement';

    // Events the person does not need a notification about (they just did it themselves).
    protected const STAFF_ONLY = [self::USER_REGISTERED];

    /* -------- The events -------- */

    // Someone signed up (the form, an invite or Google): the watchers are told.
    public static function userRegistered(int $userId): void
    {
        self::later($userId, self::USER_REGISTERED);
    }

    // Staff changed a person's roles: they are told what they can do now.
    public static function roleChanged(int $userId): void
    {
        self::later($userId, self::ROLE_CHANGED);
    }

    // Staff set a new password for someone: they are told to sign in with it.
    public static function passwordResetByStaff(int $userId): void
    {
        self::later($userId, self::PASSWORD_RESET_BY_STAFF);
    }

    /* -------- Work: trips and bills -------- */

    // Something about a trip or bill needs someone. $to is ['trucker_id' => n] (that company's
    // accounts), ['user_id' => n] (that one person) or ['permission' => name] (the staff who hold it; add 'also' => name
    // to keep only those who hold that one too). Watchers get a copy.
    public static function work(string $type, array $to, string $title, string $body, string $url, ?int $recordId = null): void
    {
        // Built out here: an arrow function does not capture the variables compact() names.
        $data = compact('type', 'to', 'title', 'body', 'url', 'recordId');

        rescue(fn () => Bus::dispatch(new DeliverNotification('work', $data, auth()->id())));
    }

    // Send an announcement at its time (the job waits in the queue until then).
    public static function announcement(int $announcementId, Carbon $sendAt): void
    {
        Bus::dispatch((new DeliverNotification('announcement', ['id' => $announcementId], auth()->id()))->delay($sendAt));
    }

    // Run by the queue worker. claim() makes a retry or a second job send nothing.
    public static function deliverAnnouncement(array $data): void
    {
        $announcement = Announcement::find((int) $data['id']);

        if (! $announcement || ! Announcement::claim((int) $announcement->id)) {
            return;
        }

        $url = route('notifications.index', [], false);
        $count = 0;

        foreach (Announcement::recipients($announcement)->chunk(500) as $people) {
            $rows = [];
            $mails = [];

            foreach ($people as $person) {
                $rows[] = ['user_id' => $person->id, 'type' => self::ANNOUNCEMENT, 'title' => $announcement->title, 'body' => $announcement->message, 'url' => $url, 'record_id' => $announcement->id];
                $mails[] = self::mailRow($person, $announcement->title, $announcement->message, $url);
            }

            UserNotification::insertMany($rows);
            self::email($mails);
            $count += count($rows);
        }

        Announcement::setRecipientsCount((int) $announcement->id, $count);
    }

    // Run by the queue worker. Whoever caused the event is not told about it.
    public static function deliverWork(array $data, ?int $actorId): void
    {
        $to = $data['to'];

        // An approval nobody is picked for would wait unseen: tell whoever edits the matrix instead, and say why.
        if (isset($to['permission']) && Approvals::levelOf($to['permission']) !== null && Approvals::holders($to['permission']) === []) {
            $data['title'] = 'Nobody is set to give this approval: ' . $data['title'];
            $data['url'] = route('approvals.index', [], false);
            $to = ['permission' => 'manage approvals'];
        }

        $addressed = match (true) {
            // Every account of the company, also one that has another company active right now.
            isset($to['trucker_id']) => \App\Models\TruckerUser::ids((int) $to['trucker_id']),
            isset($to['user_id']) => User::query()->where('id', $to['user_id'])->pluck('id'),
            // `also` narrows the staff to those who hold that permission as well (a rate request goes to whoever
            // adjusts bills AND sees rates, so the depot is not told about a price).
            // An approval of the matrix (App\Support\Approvals): the people on that level.
            Approvals::levelOf($to['permission']) !== null => collect(Approvals::holders($to['permission'])),
            default => User::permission($to['permission'])->when(isset($to['also']), fn ($query) => $query->permission($to['also']))->pluck('id'),
        };

        $addressed = $addressed->map(fn ($id) => (int) $id)->all();
        $ids = array_values(array_unique(array_merge($addressed, Setting::notificationWatchers())));

        $rows = [];
        $mails = [];

        foreach (User::query()->whereIn('id', $ids)->get() as $person) {
            if ((int) $person->id === (int) $actorId) {
                continue;
            }

            // A watcher who is not addressed may not have the page: no link for them.
            $url = in_array((int) $person->id, $addressed, true) ? $data['url'] : null;

            $rows[] = [
                'user_id' => $person->id,
                'type' => $data['type'],
                'title' => $data['title'],
                'body' => $data['body'],
                'url' => $url,
                'record_id' => $data['recordId'],
            ];

            $mails[] = self::mailRow($person, $data['title'], $data['body'], $url);
        }

        UserNotification::insertMany($rows);
        self::email($mails);
    }

    /* -------- Delivery -------- */

    // Remember who caused the event now (the request is still the request) and hand
    // the rest to the queue. Bus::dispatch, not Job::dispatch(): that one only fires when its
    // PendingDispatch is destroyed, which is after rescue() has already returned.
    protected static function later(int $userId, string $event, array $context = []): void
    {
        rescue(fn () => Bus::dispatch(new DeliverNotification('user', [
            'user_id' => $userId,
            'event' => $event,
            'context' => $context,
        ], auth()->id())));
    }

    // Run by the queue worker (App\Jobs\DeliverNotification).
    public static function deliver(int $userId, string $event, array $context, ?int $actorId): void
    {
        $subject = User::query()->find($userId);

        if (! $subject) {
            return;
        }

        $watchers = Setting::notificationWatchers();
        $staffOnly = in_array($event, self::STAFF_ONLY, true);

        // The person and the watchers in ONE query (soft deleted users drop out).
        $people = User::query()->whereIn('id', array_values(array_unique(array_merge([$userId], $watchers))))->get();

        $rows = [];
        $mails = [];

        foreach ($people as $person) {
            $isWatcher = in_array((int) $person->id, $watchers, true);
            // The person reads it in their own words, unless it is a staff-only event and they
            // happen to be a watcher too.
            $asSubject = (int) $person->id === $userId && ! ($staffOnly && $isWatcher);

            if ($asSubject && $staffOnly) {
                continue;
            }

            if (! $asSubject && (! $isWatcher || (int) $person->id === (int) $actorId)) {
                continue;
            }

            [$title, $body, $url] = $asSubject
                ? self::personText($event, $subject, $context, $person)
                : self::watcherText($event, $subject, $context, $person);

            $rows[] = [
                'user_id' => $person->id,
                'type' => $event,
                'title' => $title,
                'body' => $body,
                'url' => $url,
                'record_id' => $subject->id,
            ];

            $mails[] = self::mailRow($person, $title, $body, $url);
        }

        UserNotification::insertMany($rows);
        self::email($mails);
    }

    /* -------- Email -------- */

    // What the email job needs for one person: the same words as the bell.
    protected static function mailRow(User $person, string $title, ?string $body, ?string $url): array
    {
        return [
            'user_id' => (int) $person->id,
            'email' => (string) $person->email,
            'title' => $title,
            'body' => $body,
            'url' => $url,
        ];
    }

    // The email copy (System Configuration -> Notifications, off by default). It runs
    // AFTER the in-app rows were saved, and inside rescue(): whatever goes wrong here
    // (the setting cannot be read, the job cannot be pushed) must not fail the
    // notification job, because its retry would write the bell rows a second time.
    protected static function email(array $mails, ?callable $enabled = null): void
    {
        $mails = array_values(array_filter($mails, fn (array $mail) => $mail['email'] !== ''));

        if ($mails === []) {
            return;
        }

        rescue(function () use ($mails, $enabled) {
            if ($enabled ? $enabled() : Setting::emailNotifications()) {
                Bus::dispatch(new SendNotificationEmails($mails));
            }
        });
    }

    /* -------- The words -------- */

    // What the person reads, and where it opens.
    protected static function personText(string $event, User $subject, array $context, User $person): array
    {
        $url = route('profile.edit', [], false);

        $text = match ($event) {
            self::ROLE_CHANGED => [
                __('Your access was updated'),
                $subject->roles->isEmpty()
                    ? __('You no longer have a role. Ask an administrator if that is not what you expected.')
                    : __('Your roles are now: :roles.', ['roles' => $subject->roles->pluck('name')->implode(', ')]),
            ],
            self::PASSWORD_RESET_BY_STAFF => [
                __('Your password was changed'),
                __('An administrator set a new password for your account. Sign in with it, then change it on your Profile page.'),
            ],
            default => [Str::headline($event), null],
        };

        return [$text[0], $text[1], $url];
    }

    // What a watcher reads: whose account it is, and where staff look at it.
    protected static function watcherText(string $event, User $subject, array $context, User $person): array
    {
        $who = $subject->name;

        $url = $person->can('view users') ? route('users.index', [], false) : null;

        $text = match ($event) {
            self::USER_REGISTERED => [
                __(':who signed up', ['who' => $who]),
                __('A new account was created for :email.', ['email' => $subject->email]),
            ],
            self::ROLE_CHANGED => [
                __(":who's access was updated", ['who' => $who]),
                $subject->roles->isEmpty()
                    ? __(':who has no role now.', ['who' => $who])
                    : __('Roles: :roles.', ['roles' => $subject->roles->pluck('name')->implode(', ')]),
            ],
            self::PASSWORD_RESET_BY_STAFF => [
                __(":who's password was reset", ['who' => $who]),
                __('A new password was set by an administrator.'),
            ],
            default => [Str::headline($event) . ': ' . $who, null],
        };

        return [$text[0], $text[1], $url];
    }
}
