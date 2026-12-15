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
