<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\BusinessRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

// Messages to everyone or to chosen roles, now or later. The test queue is `sync`, so the job runs inside
// the request; a message set for later is refused by claim() until its time.
class AnnouncementTest extends TestCase
{
    use RefreshDatabase;

    private function told(User $user, string $title): bool
    {
        return DB::table('user_notifications')->where('user_id', $user->id)->where('title', $title)->where('type', 'announcement')->exists();
    }

    public function test_an_announcement_to_everyone_reaches_the_bell_but_not_the_sender(): void
    {
        $sender = $this->userWith('send announcements');
        $other = $this->userWith();

        $this->actingAs($sender)->post(route('announcements.store'), ['title' => 'Holiday cut-off', 'message' => 'No pickups on Friday.', 'audience' => 'all'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($this->told($other, 'Holiday cut-off'));
        $this->assertFalse(DB::table('user_notifications')->where('user_id', $sender->id)->exists());

        $row = DB::table('announcements')->first();
        $this->assertNotNull($row->sent_at);
        $this->assertSame(1, (int) $row->recipients_count);
    }

    public function test_an_announcement_to_roles_reaches_only_those_roles(): void
    {
        $this->seedPermissions();
        $this->seed(BusinessRoleSeeder::class);

        $trucker = User::factory()->create();
        $trucker->assignRole(Role::TRUCKER);
        $depot = User::factory()->create();
        $depot->assignRole('Depot');
        $sender = $this->userWith('send announcements');

        $this->actingAs($sender)->post(route('announcements.store'), [
            'title' => 'New rates', 'message' => 'Read the rate sheet.', 'audience' => 'roles', 'roles' => [Role::findByName(Role::TRUCKER)->id],
        ])->assertSessionHasNoErrors();

        $this->assertTrue($this->told($trucker, 'New rates'));
        $this->assertFalse($this->told($depot, 'New rates'));
    }

    public function test_roles_are_required_when_the_audience_is_roles(): void
    {
        $this->actingAs($this->userWith('send announcements'))
            ->post(route('announcements.store'), ['title' => 'X', 'message' => 'Y', 'audience' => 'roles'])
            ->assertSessionHasErrors('roles');

        $this->assertSame(0, DB::table('announcements')->count());
    }

    public function test_a_later_one_waits_and_can_be_cancelled_and_a_sent_one_cannot(): void
    {
        $sender = $this->userWith('send announcements');
        $other = $this->userWith();

        $this->actingAs($sender)->post(route('announcements.store'), [
            'title' => 'Next week', 'message' => 'Heads up.', 'audience' => 'all', 'send_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();

        $waiting = DB::table('announcements')->first();
        $this->assertNull($waiting->sent_at);
        $this->assertFalse($this->told($other, 'Next week'));

        $this->delete(route('announcements.destroy', $waiting->id))->assertSessionHasNoErrors();
        $this->assertNull(Announcement::find((int) $waiting->id));

        $this->post(route('announcements.store'), ['title' => 'Now', 'message' => 'Now.', 'audience' => 'all']);
        $sent = DB::table('announcements')->where('title', 'Now')->first();
        $this->delete(route('announcements.destroy', $sent->id))->assertSessionHasErrors('announcement');
        $this->assertNotNull(Announcement::find((int) $sent->id));
    }

    public function test_a_second_job_for_the_same_announcement_sends_nothing(): void
    {
        $sender = $this->userWith('send announcements');
        $other = $this->userWith();

        $this->actingAs($sender)->post(route('announcements.store'), ['title' => 'Once', 'message' => 'Only once.', 'audience' => 'all']);
        \App\Support\Notifier::deliverAnnouncement(['id' => DB::table('announcements')->value('id')]);

        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $other->id)->where('title', 'Once')->count());
    }

    public function test_the_page_draws_and_the_actions_are_shut_without_the_permission(): void
    {
        $this->actingAs($this->superAdmin())->get(route('announcements.index'))->assertOk()->assertSee('No announcements yet.');

        $this->actingAs($this->userWith('view trips'));
        $this->get(route('announcements.index'))->assertForbidden();
        $this->post(route('announcements.store'), [])->assertForbidden();
        $this->delete(route('announcements.destroy', 1))->assertForbidden();
    }

    public function test_the_menu_shows_the_page_only_to_those_who_may_open_it(): void
    {
        $this->actingAs($this->userWith('send announcements'))->get(route('dashboard'))->assertSee(route('announcements.index'));
        $this->actingAs($this->userWith('view trips'))->get(route('dashboard'))->assertDontSee(route('announcements.index'));
    }

    public function test_the_business_roles_that_speak_for_the_company_get_the_permission(): void
    {
        $this->seedPermissions();
        $this->seed(BusinessRoleSeeder::class);

        $holds = fn (string $role) => Role::findByName($role)->hasPermissionTo('send announcements');

        $this->assertTrue($holds('Logistics'));
        $this->assertTrue($holds('Manager'));
        $this->assertFalse($holds(Role::TRUCKER));
        $this->assertFalse($holds('Depot'));
        $this->assertFalse($holds('Finance'));
    }

    public function test_an_existing_database_gets_the_permission_on_the_matching_roles(): void
    {
        $this->seedPermissions();
        $this->seed(BusinessRoleSeeder::class);
        DB::table('permissions')->where('name', 'send announcements')->delete();

        // The Manager held "approve-final bills" as a permission when this migration ran (it is a matrix level now).
        \Spatie\Permission\Models\Permission::findOrCreate('approve-final bills');
        \Spatie\Permission\Models\Role::findByName('Manager')->givePermissionTo('approve-final bills');

        $migration = require database_path('migrations/2026_12_22_000002_create_announcements_table.php');
        (new ReflectionMethod($migration, 'grant'))->invoke($migration);

        $holders = DB::table('role_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')
            ->where('permissions.name', 'send announcements')->pluck('roles.name')->sort()->values()->all();

        $this->assertSame(['Logistics', 'Manager', 'Super Admin'], $holders);
    }
}
