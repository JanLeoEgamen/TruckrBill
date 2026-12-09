<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Support\TableCache;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// Master data (roles, the users feed) is cached WITH its tables (TableCache): the write that
// changes a table is what drops the read, whoever wrote it (Eloquent, the query builder, a soft
// delete). A cached read that survives a write would show staff a table that lies, so each way of
// writing is covered, plus the one thing that must NOT be cached: what depends on the clock.
class TableCacheTest extends TestCase
{
    use RefreshDatabase;

    private function queries(callable $work): int
    {
        $count = 0;
        DB::listen(function () use (&$count) {
            $count++;
        });
        $work();

        return $count;
    }

    public function test_a_second_read_costs_no_query(): void
    {
        $this->seedPermissions();
        User::factory()->create();
        User::getAll();
        Role::options();

        $this->assertSame(0, $this->queries(fn () => User::getAll()));
        $this->assertSame(0, $this->queries(fn () => Role::options()));
    }

    public function test_every_kind_of_write_is_seen_by_the_next_read(): void
    {
        $this->assertCount(0, User::getAll());

        $user = User::factory()->create(['first_name' => 'Maria', 'last_name' => 'Santos']); // Eloquent insert
        $this->assertSame(['Maria'], User::getAll()->pluck('first_name')->all());

        DB::table('users')->where('id', $user->id)->update(['first_name' => 'Mario']); // query builder
        $this->assertSame(['Mario'], User::getAll()->pluck('first_name')->all());

        DB::table('users')->where('id', $user->id)->update(['deleted_at' => now()]); // soft delete
        $this->assertCount(0, User::getAll());
    }

    public function test_a_read_that_joins_another_table_follows_that_table_too(): void
    {
        $this->seedPermissions();
        $user = User::factory()->create();
        $user->assignRole(Role::CUSTOMER);
        $this->assertSame([Role::CUSTOMER], User::getAll()->firstWhere('id', $user->id)->role_names);

        DB::table('roles')->where('name', Role::CUSTOMER)->update(['name' => 'Client']);

        $this->assertSame(['Client'], User::getAll()->firstWhere('id', $user->id)->role_names);
    }

    public function test_the_users_feed_follows_a_role_change(): void
    {
        $this->seedPermissions();
        $user = User::factory()->create();
        $this->assertSame([], User::getAll()->firstWhere('id', $user->id)->role_names);

        $user->assignRole(Role::SUPER_ADMIN);

        $this->assertSame([Role::SUPER_ADMIN], User::getAll()->firstWhere('id', $user->id)->role_names);
    }

    public function test_the_role_list_follows_a_new_role(): void
    {
        $this->seedPermissions();
        $before = count(Role::options());

        DB::table('roles')->insert(['name' => 'Support', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertCount($before + 1, Role::options());
    }

    public function test_a_cached_value_is_kept_until_a_table_it_names_is_written(): void
    {
        $calls = 0;
        $read = function () use (&$calls) {
            return TableCache::remember(['users'], 'test.calls', function () use (&$calls) {
                return ++$calls;
            });
        };

        $this->assertSame(1, $read());
        $this->assertSame(1, $read(), 'served from the cache');

        // A table it does NOT name leaves it alone.
        $this->seedPermissions();
        $this->assertSame(1, $read());

        User::factory()->create();
        $this->assertSame(2, $read(), 'a write to a named table gives a new version');
    }
    public function test_the_database_cache_driver_cannot_disturb_the_id_of_an_insert(): void
    {
        // The listener used to write the cache INSIDE the statement event: with the database driver on
        // SQLite that insert replaced the id insertGetId was about to read (migrate:fresh --seed died
        // with a foreign key error because the role got the wrong id).
        config(['cache.default' => 'database']);
        Cache::forgetDriver('database');

        $id = DB::table('roles')->insertGetId(['name' => 'Cook', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame($id, (int) DB::table('roles')->where('name', 'Cook')->value('id'));
    }

    public function test_a_missing_cache_table_never_breaks_a_write(): void
    {
        // migrate:fresh writes rows while the cache table is not there yet.
        config(['cache.default' => 'database']);
        Cache::forgetDriver('database');
        Schema::drop('cache');

        User::factory()->create();
        TableCache::settle();

        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_finishing_a_migration_starts_the_cache_from_nothing(): void
    {
        User::factory()->create();
        $this->assertCount(1, User::getAll());

        // Rows changed behind the listener's back (what migrate:fresh does to a file cache).
        DB::connection()->getPdo()->exec('delete from users');
        $this->assertCount(1, User::getAll(), 'still served from the cache');

        event(new MigrationsEnded('up', []));

        $this->assertCount(0, User::getAll());
    }
}
