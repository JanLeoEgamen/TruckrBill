<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// Notifications: who is told what when an account changes, the watchers picked in System
// Configuration, the bell's feed and the page. The sending is a queued job (see
// NotificationQueueTest); the test queue is `sync`, so it runs inside the request.
class NotificationTest extends TestCase
{
    use RefreshDatabase;

    // Notifications need no permission: any signed-in person has a bell.
    private function customer(): User
    {
        return $this->userWith();
    }

    // A watcher is any user picked in System Configuration.
    private function watcher(string ...$permissions): User
    {
        $user = $this->userWith(...$permissions);
        Setting::setNotificationWatchers(array_merge(Setting::notificationWatchers(), [$user->id]));

        return $user;
    }

    private function rowsFor(User $user, ?string $type = null)
    {
        return DB::table('user_notifications')
            ->where('user_id', $user->id)
            ->when($type, fn ($query) => $query->where('type', $type))
            ->orderBy('id')
            ->get();
    }

    /* ---- the events ---------------------------------------------------- */

    public function test_the_bell_poll_leaves_the_flash_message_for_the_next_page(): void
    {
        $this->actingAs($this->customer())
            ->withSession(['success' => 'Saved.', '_flash' => ['old' => ['success'], 'new' => []]])
            ->getJson(route('notifications.feed'))
            ->assertOk()
            ->assertSessionHas('success', 'Saved.');
    }

    public function test_a_role_change_tells_the_person_in_their_own_words(): void
    {
        $this->seedPermissions();
        $person = $this->customer();
        $person->assignRole(Role::CUSTOMER);

        Notifier::roleChanged($person->id);

        $row = $this->rowsFor($person, Notifier::ROLE_CHANGED)->first();

        $this->assertNotNull($row);
        $this->assertSame('Your access was updated', $row->title);
        $this->assertSame('Your roles are now: Customer.', $row->body);
        $this->assertSame('/profile', $row->url);
        $this->assertSame($person->id, (int) $row->record_id);
        $this->assertNull($row->read_at);
    }

    public function test_losing_every_role_says_so(): void
    {
        $person = $this->customer();

        Notifier::roleChanged($person->id);

        $this->assertStringContainsString('no longer have a role', $this->rowsFor($person)->first()->body);
    }

    public function test_a_password_reset_by_staff_tells_the_person(): void
    {
        $person = $this->customer();

        Notifier::passwordResetByStaff($person->id);

        $row = $this->rowsFor($person, Notifier::PASSWORD_RESET_BY_STAFF)->first();

        $this->assertSame('Your password was changed', $row->title);
    }

    public function test_without_watchers_a_sign_up_tells_nobody(): void
    {
        $person = $this->customer();

        Notifier::userRegistered($person->id);

        $this->assertSame(0, DB::table('user_notifications')->count());
    }

    public function test_a_sign_up_tells_the_watchers_and_not_the_person(): void
    {
        $person = $this->customer();
        $watcher = $this->watcher('view users');

        Notifier::userRegistered($person->id);

        $row = $this->rowsFor($watcher, Notifier::USER_REGISTERED)->first();

        $this->assertSame($person->name . ' signed up', $row->title);
        $this->assertStringContainsString($person->email, $row->body);
        $this->assertSame('/users', $row->url);
        $this->assertCount(0, $this->rowsFor($person));
    }

    public function test_a_watcher_gets_a_copy_in_staff_words_and_a_link_only_when_they_may_follow_it(): void
    {
        $person = $this->customer();
        $viewer = $this->watcher('view users');
        $plain = $this->watcher();

        Notifier::roleChanged($person->id);

        $this->assertSame($person->name . "'s access was updated", $this->rowsFor($viewer)->first()->title);
        $this->assertSame('/users', $this->rowsFor($viewer)->first()->url);
        $this->assertNull($this->rowsFor($plain)->first()->url);
    }

    public function test_every_watcher_is_told_with_one_insert(): void
    {
        $person = $this->customer();
        $this->watcher();
        $this->watcher();
        $this->watcher();

        DB::enableQueryLog();
        Notifier::roleChanged($person->id);

        $inserts = collect(DB::getQueryLog())->filter(fn (array $q) => str_starts_with($q['query'], 'insert into "user_notifications"'));

        $this->assertCount(1, $inserts);
        $this->assertSame(4, DB::table('user_notifications')->count());
    }

    public function test_a_person_who_is_also_a_watcher_is_told_once_in_their_own_words(): void
    {
        $person = $this->watcher();

        Notifier::roleChanged($person->id);

        $rows = $this->rowsFor($person);

        $this->assertCount(1, $rows);
        $this->assertSame('Your access was updated', $rows->first()->title);
    }

    public function test_a_watcher_is_not_told_about_their_own_action(): void
    {
        $person = $this->customer();
        $actor = $this->watcher();
        $other = $this->watcher();

        $this->actingAs($actor);
        Notifier::roleChanged($person->id);

        $this->assertCount(0, $this->rowsFor($actor));
        $this->assertCount(1, $this->rowsFor($other));
    }

    public function test_a_deleted_watcher_is_not_told_and_does_not_break_anything(): void
    {
        $person = $this->customer();
        $gone = $this->watcher();
        $gone->delete();

        Notifier::roleChanged($person->id);

        $this->assertCount(0, $this->rowsFor($gone));
        $this->assertCount(1, $this->rowsFor($person));
    }

    public function test_a_deleted_person_is_not_notified(): void
    {
        $person = $this->customer();
        $person->delete();

        Notifier::roleChanged($person->id);

        $this->assertSame(0, DB::table('user_notifications')->count());
    }

    public function test_a_notification_that_cannot_be_queued_never_fails_the_caller(): void
    {
        $person = $this->customer();

        \Illuminate\Support\Facades\Bus::shouldReceive('dispatch')->andThrow(new \RuntimeException('queue is down'));

        Notifier::roleChanged($person->id);

        $this->assertSame(0, DB::table('user_notifications')->count());
    }

    /* ---- the places that raise them ------------------------------------ */

    private function userPayload(User $user, array $extra = []): array
    {
        return $extra + [
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'roles' => [],
        ];
    }

    public function test_changing_a_persons_roles_in_users_tells_them_and_the_watchers(): void
    {
        $admin = $this->superAdmin();
        $person = $this->customer();
        $watcher = $this->watcher();
        $customerRole = Role::findByName(Role::CUSTOMER);

        $this->actingAs($admin)
            ->putJson(route('users.update', $person->id), $this->userPayload($person, ['roles' => [$customerRole->id]]))
            ->assertOk();

        $this->assertCount(1, $this->rowsFor($person, Notifier::ROLE_CHANGED));
        $this->assertCount(1, $this->rowsFor($watcher, Notifier::ROLE_CHANGED));
        $this->assertCount(0, $this->rowsFor($admin));
    }

    public function test_saving_a_user_without_changing_roles_or_password_tells_nobody(): void
    {
        $admin = $this->superAdmin();
        $person = $this->customer();
        $customerRole = Role::findByName(Role::CUSTOMER);
        $person->assignRole(Role::CUSTOMER);
        $this->watcher();

        $this->actingAs($admin)
            ->putJson(route('users.update', $person->id), $this->userPayload($person, ['roles' => [$customerRole->id]]))
            ->assertOk();

        $this->assertSame(0, DB::table('user_notifications')->count());
    }

    public function test_setting_a_new_password_in_users_tells_the_person(): void
    {
        $admin = $this->superAdmin();
        $person = $this->customer();
        $customerRole = Role::findByName(Role::CUSTOMER);
        $person->assignRole(Role::CUSTOMER);

        $this->actingAs($admin)
            ->putJson(route('users.update', $person->id), $this->userPayload($person, [
                'roles' => [$customerRole->id],
                'password' => 'A-new-Password-1',
                'password_confirmation' => 'A-new-Password-1',
            ]))
            ->assertOk();

        $this->assertCount(1, $this->rowsFor($person, Notifier::PASSWORD_RESET_BY_STAFF));
        $this->assertCount(0, $this->rowsFor($person, Notifier::ROLE_CHANGED));
    }

    public function test_registering_tells_the_watchers(): void
    {
        $this->seedPermissions();
        $watcher = $this->watcher();

        $this->post('/register', [
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'new.person@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Test User signed up', $this->rowsFor($watcher, Notifier::USER_REGISTERED)->first()->title);
    }

    /* ---- the feed and the page ----------------------------------------- */

    private function note(User $user, array $overrides = []): int
    {
        return (int) DB::table('user_notifications')->insertGetId($overrides + [
            'user_id' => $user->id,
            'type' => 'role_changed',
            'title' => 'A title',
            'body' => 'A body',
            'url' => '/profile',
            'created_at' => now(),
        ]);
    }

    public function test_the_first_poll_answers_the_count_and_the_newest_id_without_a_list(): void
    {
        $user = $this->customer();
        $this->note($user);
        $newest = $this->note($user);
        $this->note($user, ['read_at' => now()]);

        $this->actingAs($user)
            ->getJson(route('notifications.feed'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('unread', 2)
            ->assertJsonPath('latest_id', $newest + 1)
            ->assertJsonPath('items', []);
    }

    public function test_the_next_poll_returns_only_what_is_new(): void
    {
        $user = $this->customer();
        $old = $this->note($user, ['title' => 'Old']);
        $new = $this->note($user, ['title' => 'New']);

        $this->actingAs($user);

        $this->getJson(route('notifications.feed', ['after' => $old]))
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $new)
            ->assertJsonPath('items.0.title', 'New')
            ->assertJsonPath('items.0.open_url', route('notifications.open', $new));

        // Nothing newer than the newest: an empty answer.
        $this->getJson(route('notifications.feed', ['after' => $new]))->assertJsonPath('items', []);
    }

    public function test_the_feed_never_shows_someone_elses_notifications(): void
    {
        $mine = $this->customer();
        $other = $this->customer();
        $this->note($other);

        $this->actingAs($mine)
            ->getJson(route('notifications.feed', ['after' => 0]))
            ->assertJsonPath('unread', 0)
            ->assertJsonPath('latest_id', 0)
            ->assertJsonPath('items', []);
    }

    public function test_the_page_lists_my_notifications_newest_first_and_counts_the_unread(): void
    {
        $user = $this->customer();
        $this->note($user, ['title' => 'First one']);
        $this->note($user, ['title' => 'Second one', 'read_at' => now()]);
        $this->note($this->customer(), ['title' => 'Not mine']);

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSeeInOrder(['Second one', 'First one'])
            ->assertDontSee('Not mine')
            ->assertSee('1 unread')
            ->assertSee('Mark all as read');
    }

    public function test_an_empty_page_says_so(): void
    {
        $this->actingAs($this->customer())
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('No notifications yet')
            // The page's own "Mark all as read" form is not drawn (the bell's panel has a
            // hidden button of its own, which is not a form).
            ->assertDontSee('action="' . route('notifications.read-all') . '"', false);
    }

    public function test_the_page_is_numbered_with_a_total_and_previous_next(): void
    {
        $user = $this->customer();

        for ($i = 1; $i <= 45; $i++) {
            $this->note($user, ['title' => "Note {$i}"]);
        }

        // 45 rows, 20 a page: 3 pages, newest first.
        $this->actingAs($user)->get(route('notifications.index'))
            ->assertSee('Note 45')->assertDontSee('Note 25<', false)
            ->assertSee('Showing 1–20 of 45')
            ->assertSee('aria-current="page"', false)
            ->assertSee('?page=2', false)->assertSee('?page=3', false)
            ->assertSee('aria-disabled="true"', false)   // Previous is off on page 1
            ->assertSee('rel="next"', false)->assertDontSee('rel="prev"', false);

        $this->get(route('notifications.index', ['page' => 2]))
            ->assertSee('Note 25')->assertDontSee('Note 45<', false)->assertDontSee('Note 5<', false)
            ->assertSee('Showing 21–40 of 45')
            ->assertSee('rel="prev"', false)->assertSee('rel="next"', false);

        $this->get(route('notifications.index', ['page' => 3]))
            ->assertSee('Note 5<', false)->assertDontSee('Note 25<', false)
            ->assertSee('Showing 41–45 of 45')
            ->assertSee('rel="prev"', false)->assertDontSee('rel="next"', false);
    }

    public function test_the_total_counts_only_my_notifications(): void
    {
        $me = $this->customer();
        $other = $this->customer();

        for ($i = 1; $i <= 21; $i++) {
            $this->note($me);
        }

        for ($i = 1; $i <= 30; $i++) {
            $this->note($other);
        }

        $this->actingAs($me)->get(route('notifications.index'))->assertSee('of 21');
    }

    public function test_one_page_of_notifications_shows_no_page_controls(): void
    {
        $user = $this->customer();
        $this->note($user, ['title' => 'Only one']);

        $this->actingAs($user)->get(route('notifications.index'))
            ->assertSee('Only one')
            ->assertDontSee('Showing ')
            ->assertDontSee('rel="next"', false);
    }

    public function test_a_page_past_the_end_goes_to_the_last_page(): void
    {
        $user = $this->customer();

        for ($i = 1; $i <= 25; $i++) {
            $this->note($user);
        }

        $this->actingAs($user)->get(route('notifications.index', ['page' => 99]))
            ->assertRedirect(route('notifications.index', ['page' => 2]));

        // An empty inbox asked for page 5 lands on the (empty) first page.
        $this->actingAs($this->customer())->followingRedirects()->get(route('notifications.index', ['page' => 5]))
            ->assertOk()->assertSee('No notifications yet');
    }

    public function test_opening_one_marks_it_read_and_goes_to_its_page(): void
    {
        $user = $this->customer();
        $id = $this->note($user, ['url' => '/profile#section-9']);

        $this->actingAs($user)
            ->get(route('notifications.open', $id))
            ->assertRedirect('/profile#section-9');

        $this->assertNotNull(DB::table('user_notifications')->where('id', $id)->value('read_at'));
    }


    public function test_opening_one_again_keeps_the_first_read_time(): void
    {
        $user = $this->customer();
        $id = $this->note($user, ['read_at' => '2026-01-01 10:00:00']);

        $this->actingAs($user)->get(route('notifications.open', $id));

        $this->assertSame('2026-01-01 10:00:00', DB::table('user_notifications')->where('id', $id)->value('read_at'));
    }

    public function test_a_notification_without_a_link_returns_to_the_list(): void
    {
        $user = $this->customer();
        $id = $this->note($user, ['url' => null]);

        $this->actingAs($user)->get(route('notifications.open', $id))->assertRedirect(route('notifications.index'));
    }

    public function test_only_a_local_link_is_ever_followed(): void
    {
        $user = $this->customer();
        $this->actingAs($user);

        foreach (['https://evil.test/phish', '//evil.test', 'javascript:alert(1)'] as $url) {
            $id = $this->note($user, ['url' => $url]);

            $this->get(route('notifications.open', $id))->assertRedirect(route('notifications.index'));
        }
    }

    public function test_nobody_can_open_someone_elses_notification(): void
    {
        $owner = $this->customer();
        $id = $this->note($owner);

        $this->actingAs($this->customer())->get(route('notifications.open', $id))->assertNotFound();

        $this->assertNull(DB::table('user_notifications')->where('id', $id)->value('read_at'));
    }

    public function test_mark_all_as_read_touches_only_my_own(): void
    {
        $mine = $this->customer();
        $other = $this->customer();
        $this->note($mine);
        $this->note($mine);
        $theirs = $this->note($other);

        $this->actingAs($mine)->post(route('notifications.read-all'))->assertRedirect(route('notifications.index'));

        $this->assertSame(0, UserNotification::unreadCount($mine->id));
        $this->assertNull(DB::table('user_notifications')->where('id', $theirs)->value('read_at'));
    }

    public function test_mark_all_as_read_answers_json_for_ajax(): void
    {
        $user = $this->customer();
        $this->note($user);

        $this->actingAs($user)->postJson(route('notifications.read-all'))->assertOk()->assertJsonPath('status', 'success');
    }

    public function test_guests_cannot_reach_notifications(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
        $this->getJson(route('notifications.feed'))->assertUnauthorized();
        $this->post(route('notifications.read-all'))->assertRedirect(route('login'));
    }

    public function test_every_page_carries_the_bell_for_the_script(): void
    {
        $this->actingAs($this->customer())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-notif-badge', false)
            ->assertSee(route('notifications.feed'), false);
    }

    public function test_the_bell_panel_asks_for_the_latest_few_newest_first_with_their_read_state(): void
    {
        $user = $this->customer();
        $read = $this->note($user, ['title' => 'Already seen', 'read_at' => now()]);

        // Seven more: the panel lists six.
        for ($i = 1; $i <= 7; $i++) {
            $this->note($user, ['title' => 'Note ' . $i]);
        }

        $this->note($this->customer(), ['title' => 'Someone else']);

        $response = $this->actingAs($user)
            ->getJson(route('notifications.feed', ['recent' => 1]))
            ->assertOk()
            ->assertJsonCount(6, 'recent')
            ->assertJsonPath('items', [])
            ->assertJsonPath('recent.0.title', 'Note 7')
            ->assertJsonPath('recent.0.unread', true)
            ->assertJsonStructure(['recent' => [['id', 'title', 'body', 'open_url', 'unread', 'time']]]);

        $this->assertNotContains('Someone else', array_column($response->json('recent'), 'title'));

        // The seen one is the oldest, so it is outside the six.
        $this->assertNotContains($read, array_column($response->json('recent'), 'id'));

        // A person with only a read one sees it listed as read.
        $other = $this->customer();
        $this->note($other, ['title' => 'Old news', 'read_at' => now()]);

        $this->actingAs($other)
            ->getJson(route('notifications.feed', ['recent' => 1]))
            ->assertJsonCount(1, 'recent')
            ->assertJsonPath('recent.0.unread', false);
    }

    public function test_the_poll_does_not_read_the_list_unless_the_panel_asks(): void
    {
        $user = $this->customer();
        $this->note($user);

        $this->actingAs($user)
            ->getJson(route('notifications.feed', ['after' => 0]))
            ->assertJsonMissingPath('recent');
    }

    public function test_the_top_right_corner_has_the_bell_panel_and_the_account_menu_and_the_sidebar_does_not(): void
    {
        $user = $this->customer();

        $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

        // One corner per bar (phone + desktop): a bell with its panel, Profile and Log Out.
        $this->assertSame(2, substr_count($html, 'data-notif-panel'));
        $this->assertSame(2, substr_count($html, 'data-notif-bell'));
        $this->assertSame(1, substr_count($html, 'id="desktop-account"'));
        $this->assertSame(1, substr_count($html, 'id="phone-account"'));
        $this->assertSame(2, substr_count($html, 'action="' . route('logout') . '"'));
        $this->assertSame(2, substr_count($html, 'href="' . route('profile.edit') . '"'));
        $this->assertStringContainsString(route('notifications.read-all'), $html);

        // The sidebar's own bottom links are gone.
        $this->assertStringNotContainsString('title="Profile"', $html);
        $this->assertStringNotContainsString('title="Log Out"', $html);
    }


    /* ---- the watchers in System Configuration ------------------------- */

    private function settingsPayload(array $extra = []): array
    {
        return $extra;
    }

    public function test_the_configuration_page_offers_the_users_and_marks_the_watchers(): void
    {
        $watcher = $this->userWith();
        $other = $this->userWith();
        Setting::setNotificationWatchers([$watcher->id]);

        $this->actingAs($this->superAdmin())
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('id="notification-watchers"', false)
            ->assertSee('value="' . $watcher->id . '" selected', false)
            ->assertDontSee('value="' . $other->id . '" selected', false);
    }

    public function test_the_watchers_are_saved_and_can_be_changed_or_emptied(): void
    {
        $a = $this->userWith();
        $b = $this->userWith();
        $admin = $this->superAdmin();
        $this->actingAs($admin);

        $this->putJson(route('settings.update'), $this->settingsPayload(['notification_watchers' => ['', (string) $a->id, (string) $b->id]]))->assertOk();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], Setting::notificationWatchers());

        $this->putJson(route('settings.update'), $this->settingsPayload(['notification_watchers' => [(string) $b->id]]))->assertOk();
        $this->assertSame([$b->id], Setting::notificationWatchers());

        // Nobody picked: the form still sends its empty entry.
        $this->putJson(route('settings.update'), $this->settingsPayload(['notification_watchers' => ['']]))->assertOk();
        $this->assertSame([], Setting::notificationWatchers());
    }

    public function test_a_caller_that_sends_no_watchers_changes_nothing(): void
    {
        $a = $this->userWith();
        Setting::setNotificationWatchers([$a->id]);

        $this->actingAs($this->superAdmin())->putJson(route('settings.update'), $this->settingsPayload())->assertOk();

        $this->assertSame([$a->id], Setting::notificationWatchers());
    }

    public function test_an_unknown_or_deleted_user_cannot_be_picked(): void
    {
        $gone = $this->userWith();
        $gone->delete();
        $this->actingAs($this->superAdmin());

        $this->putJson(route('settings.update'), $this->settingsPayload(['notification_watchers' => [999999]]))
            ->assertStatus(422)->assertJsonValidationErrors('notification_watchers.0');
        $this->putJson(route('settings.update'), $this->settingsPayload(['notification_watchers' => [$gone->id]]))
            ->assertStatus(422);

        $this->assertSame([], Setting::notificationWatchers());
    }

    public function test_only_editors_can_change_the_watchers(): void
    {
        $viewer = $this->userWith('view settings');
        $target = $this->userWith();

        $this->actingAs($viewer)
            ->putJson(route('settings.update'), $this->settingsPayload(['notification_watchers' => [$target->id]]))
            ->assertForbidden();

        $this->assertSame([], Setting::notificationWatchers());
    }

    public function test_a_damaged_watcher_value_reads_as_nobody(): void
    {
        Setting::set(Setting::NOTIFICATION_WATCHERS, '{not json');
        $this->assertSame([], Setting::notificationWatchers());

        Setting::set(Setting::NOTIFICATION_WATCHERS, '"a string"');
        $this->assertSame([], Setting::notificationWatchers());
    }

    /* ---- housekeeping -------------------------------------------------- */

    public function test_the_prune_command_deletes_old_read_ones_and_very_old_ones(): void
    {
        $user = $this->customer();
        $freshUnread = $this->note($user);
        $freshRead = $this->note($user, ['read_at' => now()]);
        $oldRead = $this->note($user, ['read_at' => now()->subDays(40), 'created_at' => now()->subDays(40)]);
        $oldUnread = $this->note($user, ['created_at' => now()->subDays(40)]);
        $ancientUnread = $this->note($user, ['created_at' => now()->subDays(100)]);

        $this->artisan('notifications:prune')->assertSuccessful();

        $left = DB::table('user_notifications')->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$freshUnread, $freshRead, $oldUnread], $left);
        $this->assertNotContains($oldRead, $left);
        $this->assertNotContains($ancientUnread, $left);
    }

    public function test_the_prune_command_is_scheduled_daily(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->filter(fn ($event) => str_contains($event->command, 'notifications:prune'));

        $this->assertCount(1, $events);
    }

    public function test_the_polling_indexes_exist(): void
    {
        // The unread count, the list / poll and the prune each have their own index.
        $indexes = collect(Schema::getIndexes('user_notifications'))->pluck('columns', 'name');

        $this->assertSame(['user_id', 'read_at', 'id'], $indexes['user_notifications_unread_index']);
        $this->assertSame(['user_id', 'id'], $indexes['user_notifications_feed_index']);
        $this->assertSame(['created_at'], $indexes['user_notifications_created_index']);
    }
}
