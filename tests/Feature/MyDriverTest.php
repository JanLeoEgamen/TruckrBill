<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\BusinessRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// A trucker looks after their own company's drivers and helpers, and nobody else's.
class MyDriverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->seed(BusinessRoleSeeder::class);
    }

    public function test_only_the_accounts_own_company_is_listed(): void
    {
        [$account, $company] = $this->truckerOf('AAA');
        $this->driver($company, 'AAA-1', 'Own Driver');
        $this->driver($this->company('BBB'), 'BBB-1', 'Other Driver');

        $this->actingAs($account)->get(route('my-drivers.index'))
            ->assertOk()
            ->assertSee('Own Driver')
            ->assertDontSee('Other Driver');
    }

    public function test_a_new_driver_gets_the_company_and_the_next_code(): void
    {
        [$account, $company] = $this->truckerOf('AAA');
        // A removed driver keeps their code.
        $this->driver($company, 'AAA-D004', 'Gone', ['deleted_at' => now()]);
        $other = $this->company('BBB');

        // The company and the code in the request are ignored.
        $this->actingAs($account)
            ->post(route('my-drivers.store'), ['name' => 'Pedro Test', 'role' => 'Driver', 'mobile' => '09170000000', 'trucker_id' => $other, 'code' => 'ZZZ'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('drivers', ['name' => 'Pedro Test', 'trucker_id' => $company, 'code' => 'AAA-D005', 'mobile' => '09170000000', 'email' => null]);
    }

    public function test_a_name_and_a_known_role_are_required(): void
    {
        [$account] = $this->truckerOf('AAA');

        $this->actingAs($account)
            ->post(route('my-drivers.store'), ['name' => '', 'role' => 'Owner'])
            ->assertSessionHasErrors(['name', 'role']);

        $this->assertDatabaseCount('drivers', 0);
    }

    public function test_a_driver_can_be_edited_and_removed(): void
    {
        [$account, $company] = $this->truckerOf('AAA');
        $id = $this->driver($company, 'AAA-1', 'Pedro Test');

        $this->actingAs($account)
            ->put(route('my-drivers.update', $id), ['name' => 'Pedro D. Test', 'role' => 'Crew'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('drivers', ['id' => $id, 'name' => 'Pedro D. Test', 'role' => 'Crew', 'code' => 'AAA-1']);

        $this->actingAs($account)->delete(route('my-drivers.destroy', $id))->assertSessionHasNoErrors();

        $this->assertNotNull(DB::table('drivers')->where('id', $id)->value('deleted_at'));
    }

    public function test_another_companys_driver_cannot_be_touched(): void
    {
        [$account] = $this->truckerOf('AAA');
        $id = $this->driver($this->company('BBB'), 'BBB-1', 'Other Driver');

        $this->actingAs($account)->put(route('my-drivers.update', $id), ['name' => 'Mine now', 'role' => 'Driver'])->assertNotFound();
        $this->actingAs($account)->delete(route('my-drivers.destroy', $id))->assertNotFound();

        $this->assertDatabaseHas('drivers', ['id' => $id, 'name' => 'Other Driver', 'deleted_at' => null]);
    }

    public function test_the_usual_driver_of_a_truck_cannot_be_removed(): void
    {
        [$account, $company] = $this->truckerOf('AAA');
        $id = $this->driver($company, 'AAA-1', 'Pedro Test');
        $type = DB::table('truck_types')->insertGetId(['name' => 'TEST VAN']);
        DB::table('trucks')->insert(['plate_number' => 'ABC 1234', 'trucker_id' => $company, 'truck_type_id' => $type, 'driver_id' => $id]);

        $this->actingAs($account)->get(route('my-drivers.index'))->assertSee('ABC 1234');
        $this->actingAs($account)->delete(route('my-drivers.destroy', $id))->assertSessionHasErrors('driver');

        $this->assertDatabaseHas('drivers', ['id' => $id, 'deleted_at' => null]);
    }

    public function test_an_account_with_no_company_sees_and_changes_nothing(): void
    {
        $account = User::factory()->create();
        $account->assignRole(Role::TRUCKER);
        $id = $this->driver($this->company('AAA'), 'AAA-1', 'Pedro Test');

        $this->actingAs($account)->get(route('my-drivers.index'))
            ->assertOk()
            ->assertSee('not linked to a trucking company')
            ->assertDontSee('Pedro Test');
        $this->actingAs($account)->post(route('my-drivers.store'), ['name' => 'X', 'role' => 'Driver'])->assertForbidden();
        $this->actingAs($account)->put(route('my-drivers.update', $id), ['name' => 'X', 'role' => 'Driver'])->assertNotFound();
        $this->actingAs($account)->delete(route('my-drivers.destroy', $id))->assertNotFound();
    }

    public function test_it_needs_the_permission(): void
    {
        $user = $this->userWith('view masterlists', 'edit masterlists');

        $this->actingAs($user)->get(route('my-drivers.index'))->assertForbidden();
        $this->actingAs($user)->post(route('my-drivers.store'), [])->assertForbidden();
        $this->actingAs($user)->put(route('my-drivers.update', 1), [])->assertForbidden();
        $this->actingAs($user)->delete(route('my-drivers.destroy', 1))->assertForbidden();
    }

    public function test_the_menu_shows_it_only_to_an_account_with_a_company(): void
    {
        [$account] = $this->truckerOf('AAA');

        $this->actingAs($account)->get(route('my-drivers.index'))->assertSee('href="' . route('my-drivers.index') . '"', false);
        $this->actingAs($this->superAdmin())->get(route('dashboard'))->assertDontSee(route('my-drivers.index'), false);
    }

    public function test_the_migration_gives_it_to_an_existing_trucker_role(): void
    {
        $permission = DB::table('permissions')->where('name', 'manage drivers')->value('id');
        DB::table('role_has_permissions')->where('permission_id', $permission)->delete();
        DB::table('permissions')->where('id', $permission)->delete();

        (require database_path('migrations/2026_12_17_000001_add_manage_drivers_permission.php'))->up();

        $holders = DB::table('role_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')
            ->where('permissions.name', 'manage drivers')
            ->pluck('roles.name')->all();

        $this->assertContains(Role::TRUCKER, $holders);
        $this->assertNotContains('Logistics', $holders);
    }

    // [an account with the Trucker role, the id of its company]
    private function truckerOf(string $code): array
    {
        $company = $this->company($code);
        $account = User::factory()->create();
        $account->assignRole(Role::TRUCKER);
        DB::table('users')->where('id', $account->id)->update(['trucker_id' => $company]);

        return [$account->fresh(), $company];
    }

    private function company(string $code): int
    {
        return (int) DB::table('truckers')->insertGetId(['code' => $code, 'company_name' => $code . ' Trucking']);
    }

    private function driver(int $company, string $code, string $name, array $more = []): int
    {
        return (int) DB::table('drivers')->insertGetId($more + ['code' => $code, 'trucker_id' => $company, 'name' => $name, 'role' => 'Driver']);
    }
}
