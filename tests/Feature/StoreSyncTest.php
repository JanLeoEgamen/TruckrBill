<?php

namespace Tests\Feature;

use App\Support\RateFinder;
use App\Support\StoreSync;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// Stores -> Sync: the stores follow the `customers_dbase` view of the `items` connection.
class StoreSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.items' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('items');

        Schema::connection('items')->create('customers_dbase', function (Blueprint $table) {
            foreach (['customer_number', 'bos_customer_name', 'ship_to_address', 'city', 'province', 'bos_location', 'distribution_channel'] as $column) {
                $table->string($column)->nullable();
            }
        });
    }

    private function customer(string $number, string $name, array $more = []): void
    {
        DB::connection('items')->table('customers_dbase')->insert(['customer_number' => $number, 'bos_customer_name' => $name] + $more);
    }

    // A store as the seeder leaves it.
    private function store(string $code, array $overrides = []): int
    {
        return (int) DB::table('stores')->insertGetId($overrides + [
            'code' => $code, 'name' => 'Seeded ' . $code, 'address' => 'Old street', 'city' => 'Imus', 'province' => 'Cavite',
            'location' => 'CAVITE', 'sale_type' => 'Outright', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function row(string $code): ?object
    {
        return DB::table('stores')->where('code', $code)->first();
    }

    private function sync(array $data = [])
    {
        return $this->actingAs($this->superAdmin())->postJson(route('stores.sync'), $data);
    }

    public function test_a_known_store_is_updated_and_a_new_one_added(): void
    {
        $id = $this->store('1001');
        $this->customer('1001', 'New  Name', ['ship_to_address' => 'New street', 'city' => 'Bacoor', 'province' => 'Cavite', 'bos_location' => 'BACOOR', 'distribution_channel' => 'CONSIGNMENT']);
        $this->customer('HO-C00002', 'Another Store', ['city' => 'Balagtas', 'province' => 'Bulacan', 'distribution_channel' => 'Outright']);

        $this->sync()->assertOk()->assertJsonPath('message', '1 store added. 1 store updated.');

        $updated = $this->row('1001');
        $this->assertSame($id, (int) $updated->id);
        $this->assertSame(
            ['New Name', 'New street', 'Bacoor', 'Cavite', 'BACOOR', 'Consignment'],
            [$updated->name, $updated->address, $updated->city, $updated->province, $updated->location, $updated->sale_type]
        );

        $added = $this->row('HO-C00002');
        $this->assertSame(['Another Store', null, 'Balagtas', 'Bulacan', null, 'Outright'], [$added->name, $added->address, $added->city, $added->province, $added->location, $added->sale_type]);
    }

    public function test_a_blank_in_the_customer_list_never_erases_what_the_store_has(): void
    {
        $this->store('1001');
        $this->customer('1001', 'New Name', ['ship_to_address' => null, 'city' => '', 'province' => '   ', 'bos_location' => '-', 'distribution_channel' => null]);

        $this->sync()->assertOk();

        $store = $this->row('1001');
        $this->assertSame(
            ['New Name', 'Old street', 'Imus', 'Cavite', 'CAVITE', 'Outright'],
            [$store->name, $store->address, $store->city, $store->province, $store->location, $store->sale_type]
        );
    }

    public function test_the_counter_type_and_mother_account_follow_the_list_and_never_blank(): void
    {
        Schema::connection('items')->table('customers_dbase', function (Blueprint $table) {
            $table->string('counter_type')->nullable();
            $table->string('is_mother_account')->nullable();
        });
        $this->store('1001', ['counter_type' => 'Autocounter', 'is_mother_account' => 'No']);
        $this->store('1002', ['counter_type' => 'Autocounter', 'is_mother_account' => 'Yes']);
        $this->customer('1001', 'One', ['counter_type' => 'FORE COUNTER', 'is_mother_account' => '1']);
        // Nothing the store can show: it keeps what it has. A new store takes what is spelled in a way we know.
        $this->customer('1002', 'Two', ['counter_type' => 'unknown', 'is_mother_account' => '']);
        $this->customer('1003', 'Three', ['counter_type' => 'auto-counter', 'is_mother_account' => 'false']);

        $this->sync()->assertOk();

        $this->assertSame(['Forecounter', 'Yes'], [$this->row('1001')->counter_type, $this->row('1001')->is_mother_account]);
        $this->assertSame(['Autocounter', 'Yes'], [$this->row('1002')->counter_type, $this->row('1002')->is_mother_account]);
        $this->assertSame(['Autocounter', 'No'], [$this->row('1003')->counter_type, $this->row('1003')->is_mother_account]);
    }

    public function test_a_list_without_those_columns_still_syncs_and_leaves_them_alone(): void
    {
        $this->store('1001', ['counter_type' => 'Forecounter', 'is_mother_account' => 'Yes']);
        $this->customer('1001', 'New Name');

        $this->sync()->assertOk();

        $this->assertSame(['New Name', 'Forecounter', 'Yes'], [$this->row('1001')->name, $this->row('1001')->counter_type, $this->row('1001')->is_mother_account]);
    }

    // The window's recipe: a mode for each field. A field not named is not touched.
    private function recipe(array $modes, array $more = []): array
    {
        return ['chosen' => 1, 'modes' => $modes] + $more;
    }

    public function test_only_the_fields_set_to_update_are_brought_in(): void
    {
        $this->store('1001');
        $this->customer('1001', 'New Name', ['ship_to_address' => 'New street', 'city' => 'Bacoor', 'province' => 'Laguna', 'distribution_channel' => 'CONSIGNMENT']);

        // The city and province drive prices: leave them alone, take the rest.
        $this->sync($this->recipe(['name' => 'update', 'address' => 'update', 'sale_type' => 'update', 'city' => 'skip', 'province' => 'skip']))->assertOk();

        $store = $this->row('1001');
        $this->assertSame(['New Name', 'New street', 'Consignment', 'Imus', 'Cavite'], [$store->name, $store->address, $store->sale_type, $store->city, $store->province]);
    }

    public function test_fill_empty_only_never_replaces_what_the_store_has(): void
    {
        $this->store('1001', ['address' => null, 'location' => '']);
        $this->customer('1001', 'New Name', ['ship_to_address' => 'New street', 'bos_location' => 'BACOOR', 'city' => 'Bacoor', 'distribution_channel' => 'CONSIGNMENT']);

        $this->sync($this->recipe(['name' => 'fill', 'address' => 'fill', 'location' => 'fill', 'city' => 'fill', 'sale_type' => 'update']))->assertOk();

        $store = $this->row('1001');
        // Name, city: had a value, kept. Address, area: were empty, filled. Sale type: update, replaced.
        $this->assertSame(['Seeded 1001', 'Imus', 'New street', 'BACOOR', 'Consignment'], [$store->name, $store->city, $store->address, $store->location, $store->sale_type]);
    }

    public function test_the_scope_keeps_our_list_or_adds_only_the_new_stores(): void
    {
        $this->store('1001');
        $this->customer('1001', 'New Name');
        $this->customer('1002', 'Another Store', ['city' => 'Balagtas', 'distribution_channel' => 'Outright']);
        $all = array_fill_keys(StoreSync::fields(), 'update');

        // Keep my list: the store I have is updated, nothing is added.
        $this->sync($this->recipe($all, ['scope' => 'existing', 'preview' => '1']))->assertOk()->assertJsonPath('message', '1 store to update.');
        $this->sync($this->recipe($all, ['scope' => 'existing']))->assertOk();
        $this->assertNull($this->row('1002'));
        $this->assertSame('New Name', $this->row('1001')->name);

        // Only the new ones: the store I have keeps its name; a new store comes with a name and the fields not skipped.
        DB::table('stores')->where('code', '1001')->update(['name' => 'Seeded 1001']);
        $this->sync($this->recipe(['city' => 'update', 'sale_type' => 'skip'], ['scope' => 'new']))->assertOk()->assertJsonPath('message', '1 store added.');
        $this->assertSame('Seeded 1001', $this->row('1001')->name);
        $added = $this->row('1002');
        $this->assertSame(['Another Store', 'Balagtas', null], [$added->name, $added->city, $added->sale_type]);
    }

    public function test_the_sync_can_be_limited_to_the_codes_typed(): void
    {
        $this->store('1001');
        $this->store('1003');
        $this->customer('1001', 'One');
        $this->customer('1002', 'Two');
        $this->customer('1003', 'Three');

        $this->sync(['codes' => " 1001,\n1002 ; 9999 ", 'preview' => '1'])->assertOk()
            ->assertJsonPath('message', '1 store to add. 1 store to update. 1 store you listed is not in the customer list.');
        $this->sync(['codes' => '1001, 1002'])->assertOk();

        // 1003 was not typed: left as it is, and the stores the list lacks are not reported.
        $this->assertSame(['One', 'Seeded 1003'], [$this->row('1001')->name, $this->row('1003')->name]);
        $this->assertSame('Two', $this->row('1002')->name);

        // Text with no code in it must not mean "every store".
        $this->sync(['codes' => str_repeat('x', 31)])->assertStatus(422);
        $this->assertSame('Seeded 1003', $this->row('1003')->name);
    }

    public function test_something_must_be_picked_and_only_real_fields_and_choices_are_accepted(): void
    {
        $this->store('1001');
        $this->customer('1001', 'New Name');

        $this->sync($this->recipe(['name' => 'skip'], ['scope' => 'existing']))->assertStatus(422)
            ->assertJsonPath('message', 'Nothing to do: choose a field to update or fill, or let new stores be added.');
        $this->sync($this->recipe(['code' => 'update']))->assertStatus(422);
        $this->sync($this->recipe(['name' => 'delete']))->assertStatus(422);
        $this->sync(['scope' => 'everything'])->assertStatus(422);
        $this->assertSame('Seeded 1001', $this->row('1001')->name);
    }
    public function test_the_preview_lists_what_will_change_and_a_real_sync_does_not(): void
    {
        $this->store('1001');
        $this->store('1003', ['name' => 'Same Name']);
        $this->customer('1001', 'New Name', ['city' => 'Bacoor', 'distribution_channel' => 'CONSIGNMENT']);
        $this->customer('1003', 'Same Name');
        $this->customer('1002', 'Another Store', ['city' => 'Balagtas', 'province' => 'Bulacan']);

        $details = $this->sync(['preview' => '1'])->assertOk()->json('details');

        $this->assertSame([['label' => 'Name', 'count' => 1], ['label' => 'City', 'count' => 1], ['label' => 'Sale type', 'count' => 1]], $details['fields']);
        $this->assertSame('1001', $details['changed'][0]['code']);
        $this->assertSame(
            [['label' => 'Name', 'field' => 'name', 'from' => 'Seeded 1001', 'to' => 'New Name'], ['label' => 'City', 'field' => 'city', 'from' => 'Imus', 'to' => 'Bacoor'], ['label' => 'Sale type', 'field' => 'sale_type', 'from' => 'Outright', 'to' => 'Consignment']],
            $details['changed'][0]['edits']
        );
        $this->assertCount(1, $details['changed']);
        $this->assertSame([0, 0], [$details['changed_more'], $details['new_more']]);
        $this->assertSame(['1002', 'Another Store', [['label' => 'City', 'value' => 'Balagtas'], ['label' => 'Province', 'value' => 'Bulacan']]], [$details['new'][0]['code'], $details['new'][0]['name'], $details['new'][0]['values']]);

        // Ticking fewer fields shortens the list the same way; the real run answers with the sentence only.
        $this->assertSame([['label' => 'City', 'count' => 1]], $this->sync($this->recipe(['city' => 'update'], ['preview' => '1']))->json('details.fields'));
        $this->assertNull($this->sync()->assertOk()->json('details'));
    }

    public function test_the_preview_lists_only_the_first_stores_and_counts_the_rest(): void
    {
        $this->store('1001');

        for ($i = 0; $i < StoreSync::SAMPLE + 5; $i++) {
            $this->customer('N' . $i, 'Store ' . $i);
        }

        $details = $this->sync(['preview' => '1'])->assertOk()->json('details');

        $this->assertCount(StoreSync::SAMPLE, $details['new']);
        $this->assertSame(5, $details['new_more']);
    }

    public function test_the_preview_saves_nothing(): void
    {
        $this->store('1001');
        $this->customer('1001', 'New Name');
        $this->customer('1002', 'Another Store');

        $this->sync(['preview' => '1'])->assertOk()->assertJsonPath('message', '1 store to add. 1 store to update.');

        $this->assertSame('Seeded 1001', $this->row('1001')->name);
        $this->assertNull($this->row('1002'));
    }

    public function test_no_store_is_removed_and_a_deleted_one_stays_deleted(): void
    {
        $this->store('1001', ['deleted_at' => now()]);
        $this->store('9999');
        $this->customer('1001', 'Back Again');

        $this->sync()->assertOk()->assertJsonPath('message', 'The stores are already up to date. 1 store not in the customer list, left as it is. 1 store deleted here, left deleted.');

        $this->assertNotNull($this->row('1001')->deleted_at);
        $this->assertSame('Seeded 1001', $this->row('1001')->name);
        $this->assertNull($this->row('9999')->deleted_at);
    }

    public function test_a_number_listed_twice_takes_the_row_with_the_stores_name_else_the_fullest(): void
    {
        $this->store('1001', ['name' => 'Right Name']);
        $this->customer('1001', 'Another Name', ['ship_to_address' => 'A', 'city' => 'B', 'province' => 'C']);
        $this->customer('1001', 'Right Name', ['city' => 'Bacoor']);
        $this->customer('1002', 'Reserved');
        $this->customer('1002', 'The Full One', ['city' => 'Bacoor', 'province' => 'Cavite']);

        $this->sync()->assertOk();

        $this->assertSame(['Right Name', 'Bacoor', 'Old street'], [$this->row('1001')->name, $this->row('1001')->city, $this->row('1001')->address]);
        $this->assertSame('The Full One', $this->row('1002')->name);

        // The same rows are picked again, so nothing keeps flipping.
        $this->sync(['preview' => '1'])->assertJsonPath('message', 'The stores are already up to date.');
    }

    public function test_it_asks_for_the_seeder_first(): void
    {
        $this->customer('1001', 'New Name');

        $this->sync()->assertStatus(422)->assertJsonPath('message', 'There are no stores yet. Run the seeder first (php artisan db:seed), then sync.');

        $this->assertSame(0, DB::table('stores')->count());
    }

    public function test_an_empty_or_unreadable_list_changes_nothing(): void
    {
        $this->store('1001');

        $this->sync()->assertStatus(422)->assertJsonPath('message', 'The customer list came back empty, so nothing was changed.');

        Schema::connection('items')->drop('customers_dbase');

        $this->sync()->assertStatus(422)->assertJsonPath('message', 'The customer database could not be read. Check the connection and try again.');
        $this->assertSame('Seeded 1001', $this->row('1001')->name);
    }

    public function test_it_says_when_the_customer_database_is_not_set_up(): void
    {
        config(['database.connections.items.database' => null]);

        $this->sync()->assertStatus(422)->assertJsonPath('message', 'The customer database is not set up yet (ITEMS_DB_* in .env).');
    }

    public function test_only_someone_who_may_edit_master_data_can_sync(): void
    {
        $this->store('1001');
        $this->customer('1001', 'New Name');
        $viewer = $this->userWith('view masterlists');

        $this->actingAs($viewer)->postJson(route('stores.sync'))->assertForbidden();
        $this->actingAs($viewer)->get(route('stores.index'))->assertOk()->assertDontSee('id="sync-stores"', false);
        $this->assertSame('Seeded 1001', $this->row('1001')->name);
    }

    public function test_the_button_is_on_the_stores_page_only(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get(route('stores.index'))->assertSee('id="sync-stores"', false)->assertSee('id="sync-stores-form"', false);
        $this->actingAs($admin)->get(route('trucks.index'))->assertDontSee('id="sync-stores', false);
    }

    // The customer list writes the enye; the rate sheet mostly does not. A sync must not change a price.
    public function test_a_place_written_with_or_without_the_enye_gets_the_same_rate(): void
    {
        $this->assertSame(RateFinder::key('City of Paranaque'), RateFinder::key('City of Parañaque'));
        $this->assertSame(RateFinder::key('Las Pinas City'), RateFinder::key('CITY OF LAS PIÑAS'));
        $this->assertSame(RateFinder::key('Paranaque'), RateFinder::key('City of ParaÃ±aque'));
    }
}
