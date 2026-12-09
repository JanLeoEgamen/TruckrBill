<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// With the database on another machine every query is a network trip, so the hot paths (read on
// every request, or polled every second by the bell) are kept off the database. These tests pin
// that, and that the caches are never stale after a write.
class QueryBudgetTest extends TestCase
{
    use RefreshDatabase;

    private function queriesDuring(callable $work): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $work();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_settings_are_read_with_one_query_and_never_stale(): void
    {
        Setting::set(Setting::APP_NAME, 'First');
        Cache::flush();

        $this->assertSame(1, $this->queriesDuring(function () {
            Setting::get(Setting::APP_NAME);
            Setting::get(Setting::THEME_ACCENT);
            Setting::emailNotifications();
            Setting::support();
        }));

        Setting::setAppName('Second');

        $this->assertSame('Second', Setting::appName(), 'a save is read back at once');
    }

    public function test_a_setting_saved_inside_a_transaction_is_cached_only_after_the_commit(): void
    {
        Setting::get(Setting::APP_NAME); // warms the cache

        DB::transaction(function () {
            Setting::setAppName('Inside');
            Setting::get(Setting::APP_NAME); // a read inside must not pin the old value
        });

        $this->assertSame('Inside', Setting::get(Setting::APP_NAME));
    }

    public function test_the_bell_poll_costs_no_notification_query_until_something_changes(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('unread', 0);

        $notificationQueries = function () use ($user) {
            $count = 0;
            DB::listen(function ($query) use (&$count) {
                if (str_contains($query->sql, 'user_notifications')) {
                    $count++;
                }
            });
            $this->actingAs($user)->getJson(route('notifications.feed', ['after' => 0]))->assertOk();

            return $count;
        };

        $this->assertSame(0, $notificationQueries());

        UserNotification::insertMany([['user_id' => $user->id, 'type' => 'test', 'title' => 'Hello']]);

        $this->actingAs($user)->getJson(route('notifications.feed', ['after' => 0]))
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('items.0.title', 'Hello');

        $this->assertTrue(UserNotification::markAllRead($user->id) === 1);

        $this->actingAs($user)->getJson(route('notifications.feed'))->assertJsonPath('unread', 0);
    }
    // A list page that costs a query per row is what makes a remote database feel slow: the number of
    // queries of the users feed must not depend on how many users there are.
    public function test_the_users_feed_costs_the_same_number_of_queries_for_any_number_of_users(): void
    {
        $admin = $this->superAdmin();
        $feed = fn () => $this->queriesDuring(fn () => $this->actingAs($admin)->getJson(route('users.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk());

        \App\Models\User::factory()->count(2)->create();
        $feed(); // warm-up: the first request also loads the permissions
        \App\Models\User::factory()->count(1)->create();
        $few = $feed();

        \App\Models\User::factory()->count(30)->create();
        $many = $feed();

        $this->assertSame($few, $many, "3 users ran $few queries, 33 users ran $many");
    }
}
