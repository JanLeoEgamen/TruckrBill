<?php

namespace Tests\Feature;

use App\Jobs\DeliverNotification;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// The queue half of notifications: the request only pushes a job, the job writes the
// rows, and a job that fails can never break the change that raised it. (Who is told what
// lives in NotificationTest.)
class NotificationQueueTest extends TestCase
{
    use RefreshDatabase;

    private function watcher(): User
    {
        $user = $this->userWith();
        Setting::setNotificationWatchers(array_merge(Setting::notificationWatchers(), [$user->id]));

        return $user;
    }

    // Staff give a person the Customer role through the real endpoint. Returns the person.
    private function changeRole(User $admin, ?User $person = null): User
    {
        $person ??= $this->userWith();

        $this->actingAs($admin)->putJson(route('users.update', $person->id), [
            'first_name' => $person->first_name,
            'last_name' => $person->last_name,
            'email' => $person->email,
            'roles' => [Role::findByName(Role::CUSTOMER)->id],
        ])->assertOk();

        return $person;
    }

    /* ---- the request only pushes a job ---------------------------------- */

    public function test_a_role_change_pushes_one_job_on_the_notifications_queue_and_writes_nothing_itself(): void
    {
        Queue::fake();
        $admin = $this->superAdmin();
        $this->watcher();

        $person = $this->changeRole($admin);

        Queue::assertPushedOn('notifications', DeliverNotification::class, function (DeliverNotification $job) use ($person, $admin) {
            return $job->kind === 'user'
                && $job->data['user_id'] === $person->id
                && $job->data['event'] === Notifier::ROLE_CHANGED
                && $job->actorId === $admin->id;
        });
        Queue::assertPushed(DeliverNotification::class, 1);
        $this->assertSame(0, DB::table('user_notifications')->count(), 'the worker writes them, not the request');
    }

    public function test_the_queue_name_comes_from_config(): void
    {
        config(['notifications.queue' => 'rush']);

        $this->assertSame('rush', (new DeliverNotification('user', ['user_id' => 1, 'event' => 'x']))->queue);
    }

    public function test_the_worker_run_writes_the_rows(): void
    {
        Queue::fake();
        $admin = $this->superAdmin();
        $watcher = $this->watcher();
        $person = $this->changeRole($admin);

        Queue::assertPushed(DeliverNotification::class, function (DeliverNotification $job) {
            $job->handle();

            return true;
        });

        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $person->id)->count());
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $watcher->id)->count());
    }

    public function test_the_job_retries_three_times_with_backoff_and_logs_when_it_gives_up(): void
    {
        $job = new DeliverNotification('user', ['user_id' => 7, 'event' => Notifier::ROLE_CHANGED]);

        $this->assertSame(3, $job->tries);
        $this->assertSame([5, 30], $job->backoff());

        Log::spy();
        $job->failed(new \RuntimeException('boom'));

        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => $message === 'Notification could not be delivered' && $context['error'] === 'boom');
    }

    public function test_a_job_that_fails_never_fails_the_change(): void
    {
        $admin = $this->superAdmin();
        $person = $this->userWith();

        Schema::drop('user_notifications'); // the sync queue runs the job in the request and it fails

        $this->changeRole($admin, $person);

        $this->assertTrue($person->fresh()->hasRole(Role::CUSTOMER));
    }
}
