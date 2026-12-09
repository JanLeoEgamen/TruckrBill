<?php

namespace Tests\Feature;

use App\Mail\NotificationMail;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// The email copy of notifications (System Configuration -> Notifications -> "Send
// notifications by email"): off by default, the same people and words as the bell when
// on, and a mail problem can never cost the change or its in-app notification. The test
// queue is `sync`, so the jobs run inside the request.
class NotificationEmailTest extends TestCase
{
    use RefreshDatabase;

    private function person(): User
    {
        $this->seedPermissions();
        $person = $this->userWith();
        $person->assignRole(Role::CUSTOMER);

        return $person;
    }

    private function watcher(): User
    {
        $user = $this->userWith();
        Setting::setNotificationWatchers(array_merge(Setting::notificationWatchers(), [$user->id]));

        return $user;
    }

    /* -------- the switch -------- */

    public function test_email_is_off_by_default_and_nothing_is_mailed(): void
    {
        Mail::fake();
        $this->assertFalse(Setting::emailNotifications());

        $person = $this->person();
        $watcher = $this->watcher();
        Notifier::roleChanged($person->id);

        // The bell still works.
        $this->assertDatabaseHas('user_notifications', ['user_id' => $person->id, 'type' => Notifier::ROLE_CHANGED]);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $watcher->id, 'type' => Notifier::ROLE_CHANGED]);
        Mail::assertNothingSent();
    }

    public function test_switched_on_the_person_and_the_watcher_are_emailed_in_their_own_words(): void
    {
        Mail::fake();
        Setting::setEmailNotifications(true);

        $person = $this->person();
        $watcher = $this->watcher();
        Notifier::roleChanged($person->id);

        Mail::assertSent(NotificationMail::class, 2);

        // Email is an addition, never a replacement: the same two people also have the
        // notification in the system (the bell and the Notifications page).
        foreach ([$person, $watcher] as $who) {
            $this->assertSame(1, DB::table('user_notifications')->where('user_id', $who->id)->count());
            $this->actingAs($who)->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('unread', 1);
        }

        // The person: "Your access was updated", with a link to the whole address.
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo($person->email)
            && $mail->heading === 'Your access was updated'
            && str_contains((string) $mail->text, 'Customer')
            && str_starts_with((string) $mail->link, 'http'));

        // The watcher: staff words, naming the person.
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo($watcher->email)
            && str_contains($mail->heading, $person->name));
    }

    public function test_the_email_says_exactly_what_the_bell_says(): void
    {
        Mail::fake();
        Setting::setEmailNotifications(true);

        $person = $this->person();
        Notifier::roleChanged($person->id);

        $bell = DB::table('user_notifications')->where('user_id', $person->id)->first();

        Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->heading === $bell->title
            && $mail->text === $bell->body
            && $mail->link === url($bell->url));
    }

    public function test_a_watcher_is_not_emailed_about_their_own_action(): void
    {
        Mail::fake();
        Setting::setEmailNotifications(true);

        // A watcher changes someone's role: the person is emailed, the watcher (who did it) is not.
        $person = $this->person();
        $actor = $this->watcher();
        $this->actingAs($actor);
        Notifier::roleChanged($person->id);

        Mail::assertSent(NotificationMail::class, 1);
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo($person->email));
    }

    public function test_a_sign_up_is_emailed_to_the_watchers_only(): void
    {
        Mail::fake();
        Setting::setEmailNotifications(true);

        $newcomer = $this->person();
        $watcher = $this->watcher();

        Notifier::userRegistered($newcomer->id);

        Mail::assertSent(NotificationMail::class, 1);
        Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo($watcher->email)
            && str_contains($mail->heading, 'signed up'));
        Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo($newcomer->email));
    }

    /* -------- when mail goes wrong -------- */

    public function test_a_mail_failure_never_fails_the_change_or_loses_the_bell_notification(): void
    {
        Setting::setEmailNotifications(true);
        // A mailer that does not exist: every send throws.
        config(['mail.default' => 'no-such-mailer']);

        $person = $this->person();
        Notifier::roleChanged($person->id);

        // Written exactly once: a failing email must not make the job retry the rows.
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $person->id)->count());
    }

    public function test_one_bad_address_does_not_stop_the_others(): void
    {
        Mail::fake();
        Setting::setEmailNotifications(true);

        $job = new \App\Jobs\SendNotificationEmails([
            ['user_id' => 1, 'email' => '', 'title' => 'Broken', 'body' => null, 'url' => null],
            ['user_id' => 2, 'email' => 'ok@example.com', 'title' => 'Fine', 'body' => 'Text', 'url' => '/profile'],
        ]);
        $job->handle();

        Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo('ok@example.com')
            && $mail->link === url('/profile'));
    }

    public function test_the_email_job_is_not_retried(): void
    {
        // A retry would send again to everyone who already got the first attempt.
        $this->assertSame(1, (new \App\Jobs\SendNotificationEmails([]))->tries);
    }

    public function test_switching_it_on_adds_one_job_and_it_stays_on_the_notifications_queue(): void
    {
        \Illuminate\Support\Facades\Bus::fake([\App\Jobs\SendNotificationEmails::class]);
        Setting::setEmailNotifications(true);

        Notifier::roleChanged($this->person()->id);

        \Illuminate\Support\Facades\Bus::assertDispatchedTimes(\App\Jobs\SendNotificationEmails::class, 1);
        \Illuminate\Support\Facades\Bus::assertDispatched(
            \App\Jobs\SendNotificationEmails::class,
            fn (\App\Jobs\SendNotificationEmails $job) => $job->queue === config("notifications.queue")
        );
    }

    /* -------- System Configuration -------- */

    private function payload(array $extra = []): array
    {
        return $extra;
    }

    public function test_saving_the_switch_needs_edit_settings_and_stores_it(): void
    {
        $this->actingAs($this->userWith('view settings'))
            ->putJson(route('settings.update'), $this->payload(['email_notifications' => 1]))->assertForbidden();
        $this->assertFalse(Setting::emailNotifications());

        $admin = $this->superAdmin();

        $this->actingAs($admin)->putJson(route('settings.update'), $this->payload(['email_notifications' => '1']))->assertOk();
        $this->assertTrue(Setting::emailNotifications());

        $this->actingAs($admin)->putJson(route('settings.update'), $this->payload(['email_notifications' => '0']))->assertOk();
        $this->assertFalse(Setting::emailNotifications());
    }

    public function test_a_save_that_leaves_the_switch_out_changes_nothing(): void
    {
        Setting::setEmailNotifications(true);

        $this->actingAs($this->superAdmin())->putJson(route('settings.update'), $this->payload())->assertOk();

        $this->assertTrue(Setting::emailNotifications());
    }

    public function test_the_switch_is_validated(): void
    {
        $this->actingAs($this->superAdmin())
            ->putJson(route('settings.update'), $this->payload(['email_notifications' => 'maybe']))
            ->assertStatus(422)->assertJsonValidationErrors('email_notifications');

        $this->assertFalse(Setting::emailNotifications());
    }

    public function test_the_page_shows_the_switch_and_warns_when_the_mailer_only_logs(): void
    {
        $viewer = $this->userWith('view settings');

        config(['mail.default' => 'smtp']);
        $this->actingAs($viewer)->get(route('settings.index'))
            ->assertOk()
            ->assertSee('name="email_notifications"', false)
            ->assertDontSee('only written to the log');

        Setting::setEmailNotifications(true);

        $this->actingAs($viewer)->get(route('settings.index'))
            ->assertOk()->assertDontSee('only written to the log');

        config(['mail.default' => 'log']);
        $this->actingAs($viewer)->get(route('settings.index'))
            ->assertOk()->assertSee('only written to the log');
    }
}
