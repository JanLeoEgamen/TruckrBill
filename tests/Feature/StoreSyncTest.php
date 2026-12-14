<?php

namespace Tests\Feature;

use App\Support\RateFinder;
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
