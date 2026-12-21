<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\BusinessRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesTruckingData;
use Tests\TestCase;

class MasterlistTest extends TestCase
{
    use MakesTruckingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTruckingData();
    }

    public function test_every_list_opens_and_feeds_its_table(): void
    {
        $this->actingAs($this->superAdmin());

        foreach (array_keys(config('masterlists.types')) as $type) {
            $this->get(route($type . '.index'))->assertOk()->assertSee('masterlist-table');
            $this->getJson(route($type . '.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertJsonStructure(['data']);
        }
    }

    // The search box says what it looks through, from the list's own text columns (not amounts or dates).
    public function test_the_search_box_names_what_a_list_searches(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get(route('stores.index'))->assertSee('placeholder="Search store code, name or city…"', false);
        $this->get(route('rates.index'))->assertSee('placeholder="Search depot, truck type or area…"', false);
        $this->get(route('truck-types.index'))->assertSee('placeholder="Search name…"', false);
        $this->get(route('users.index'))->assertSee('placeholder="Search name, email or role…"', false);
        $this->get(route('roles.index'))->assertSee('placeholder="Search by role name…"', false);
    }

    // The lists are links of the sidebar's Master Data group, only for someone who may view them.
    public function test_the_sidebar_has_a_master_data_group_with_every_list(): void
    {
        $page = $this->actingAs($this->userWith('view masterlists'))->get(route('truckers.index'));

        foreach (config('masterlists.types') as $type => $definition) {
            $page->assertSee('href="' . route($type . '.index') . '"', false);
        }

        $this->actingAs($this->userWith('view users'))->get(route('users.index'))
            ->assertDontSee('data-nav-group="master-data"', false);
    }

    // The page script escapes what it draws, so the feed must not escape a second time.
    public function test_the_feed_sends_text_as_it_is_saved(): void
    {
        DB::table('truckers')->where('id', $this->truckerId)->update(['company_name' => 'A & E Trucking']);

        $this->actingAs($this->superAdmin())
            ->getJson(route('truckers.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('data.0.company_name', 'A & E Trucking');
    }

    public function test_a_long_list_is_paged_and_searched_by_the_server(): void
    {
        $this->actingAs($this->superAdmin())
            ->getJson(route('stores.index', ['draw' => 1, 'start' => 0, 'length' => 10, 'search' => ['value' => 'tagaytay']]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.code', '200');
    }

    public function test_a_truck_can_be_added_changed_and_deleted(): void
    {
        $this->actingAs($this->superAdmin());
        $truck = ['plate_number' => 'new 111', 'trucker_id' => $this->truckerId, 'truck_type_id' => $this->truckTypeId('ELF')];

        $this->postJson(route('trucks.store'), $truck)->assertOk();
        $id = DB::table('trucks')->where('plate_number', 'NEW 111')->value('id');
        $this->assertNotNull($id);

        // The same plate twice, and a type that does not exist.
        $this->postJson(route('trucks.store'), $truck)->assertUnprocessable()->assertJsonValidationErrors('plate_number');
        $this->putJson(route('trucks.update', $id), ['truck_type_id' => 999] + $truck)->assertUnprocessable()->assertJsonValidationErrors('truck_type_id');

        $this->deleteJson(route('trucks.destroy', $id))->assertOk();
        $this->assertNotNull(DB::table('trucks')->where('id', $id)->value('deleted_at'));
    }

    public function test_a_record_in_use_cannot_be_deleted(): void
    {
        $this->actingAs($this->superAdmin())
            ->deleteJson(route('truckers.destroy', $this->truckerId))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Trucker cannot be deleted: it still has trucks.');
    }

    public function test_every_action_needs_its_permission(): void
    {
        $this->actingAs($this->userWith());

        foreach (array_keys(config('masterlists.types')) as $type) {
            $this->get(route($type . '.index'))->assertForbidden();
        }

        $this->actingAs($this->userWith('view masterlists'));
        $this->postJson(route('trucks.store'))->assertForbidden();
        $this->getJson(route('trucks.edit', $this->truckId))->assertForbidden();
        $this->putJson(route('trucks.update', $this->truckId))->assertForbidden();
        $this->deleteJson(route('trucks.destroy', $this->truckId))->assertForbidden();
        $this->get(route('truckers.accounts', $this->truckerId))->assertForbidden();
        $this->post(route('truckers.accounts.store', $this->truckerId))->assertForbidden();
        $this->delete(route('truckers.accounts.destroy', [$this->truckerId, 1]))->assertForbidden();
        $this->post(route('truckers.accounts.invite', $this->truckerId), ['email' => 'a@example.com'])->assertForbidden();

        // Linking an account is not the same as being allowed to create one.
        $this->actingAs($this->userWith('view masterlists', 'edit users'))
            ->post(route('truckers.accounts.invite', $this->truckerId), ['email' => 'a@example.com'])->assertForbidden();
    }

    // The dropdown offers the addresses kept for the company, minus those that already have an account.
    public function test_the_invite_form_offers_the_saved_emails_of_the_company(): void
    {
        $this->seed(BusinessRoleSeeder::class);
        DB::table('truckers')->where('id', $this->truckerId)->update(['contact_name' => 'Joy Cruz', 'contact_email' => 'Joy@Truck.test']);
        $driver = fn (string $code, string $name, ?string $email, int $trucker) => DB::table('drivers')->insert([
            'code' => $code, 'name' => $name, 'trucker_id' => $trucker, 'role' => 'Driver', 'email' => $email, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $other = (int) DB::table('truckers')->insertGetId(['code' => 'OTH', 'company_name' => 'Other Co', 'created_at' => now(), 'updated_at' => now()]);
        $driver('D1', 'Ben Reyes', 'ben@truck.test', $this->truckerId);
        $driver('D2', 'Has Account', 'has@truck.test', $this->truckerId);
        $driver('D3', 'No Email', null, $this->truckerId);
        $driver('D4', 'Someone Else', 'else@other.test', $other);
        User::factory()->create(['email' => 'has@truck.test']);

        $this->actingAs($this->superAdmin())->get(route('truckers.accounts', $this->truckerId))
            ->assertOk()
            ->assertSee('Send invite')
            ->assertSee('joy@truck.test')
            ->assertSee('ben@truck.test')
            ->assertDontSee('has@truck.test')
            ->assertDontSee('else@other.test');

        // Someone who may link accounts but not create users is not shown the form.
        $this->actingAs($this->userWith('view masterlists', 'edit users'))->get(route('truckers.accounts', $this->truckerId))
            ->assertOk()->assertDontSee('Send invite');
    }

    public function test_an_invited_person_signs_in_for_the_company_after_registering(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->seed(BusinessRoleSeeder::class);

        $this->actingAs($this->superAdmin())
            ->post(route('truckers.accounts.invite', $this->truckerId), ['email' => 'New.Driver@Truck.test'])
            ->assertSessionHasNoErrors();

        $mail = \Illuminate\Support\Facades\Mail::sent(\App\Mail\InvitationMail::class)->last();
        $this->assertNotNull($mail);
        parse_str(parse_url($mail->link, PHP_URL_QUERY), $query);
        auth()->logout();

        $this->post(route('register'), [
            'invite_token' => $query['invite'], 'first_name' => 'New', 'last_name' => 'Driver',
            'email' => 'new.driver@truck.test', 'password' => 'Passw0rd!', 'password_confirmation' => 'Passw0rd!',
        ])->assertSessionHasNoErrors();

        $person = User::where('email', 'new.driver@truck.test')->firstOrFail();
        $this->assertTrue($person->hasRole(Role::TRUCKER));
        $this->assertEquals($this->truckerId, $person->trucker_id);
    }

    public function test_an_invite_for_an_existing_account_is_refused(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->seed(BusinessRoleSeeder::class);
        User::factory()->create(['email' => 'taken@truck.test']);

        $this->actingAs($this->superAdmin())
            ->post(route('truckers.accounts.invite', $this->truckerId), ['email' => 'taken@truck.test'])
            ->assertSessionHasErrors('email');
        $this->post(route('truckers.accounts.invite', $this->truckerId), ['email' => 'not an email'])->assertSessionHasErrors('email');

        $this->assertSame(0, DB::table('invitations')->count());
        \Illuminate\Support\Facades\Mail::assertNothingSent();
    }

    public function test_a_trucker_account_can_be_linked_and_unlinked(): void
    {
        $admin = $this->superAdmin();
        $this->seed(BusinessRoleSeeder::class);
        $person = User::factory()->create();
        $person->assignRole(Role::TRUCKER);

        $this->actingAs($admin)->get(route('truckers.accounts', $this->truckerId))->assertOk()->assertSee($person->email);
        $this->post(route('truckers.accounts.store', $this->truckerId), ['user_id' => $person->id])->assertSessionHasNoErrors();
        $this->assertEquals($this->truckerId, DB::table('users')->where('id', $person->id)->value('trucker_id'));

        $this->delete(route('truckers.accounts.destroy', [$this->truckerId, $person->id]))->assertSessionHasNoErrors();
        $this->assertNull(DB::table('users')->where('id', $person->id)->value('trucker_id'));

        // Someone without the Trucker role cannot be linked.
        $this->post(route('truckers.accounts.store', $this->truckerId), ['user_id' => $admin->id])->assertSessionHasErrors('user_id');
    }
}
