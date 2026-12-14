<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\BusinessRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// A trucker may only ever see their own company, whatever is ticked on the Roles page.
class TruckerRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->seed(BusinessRoleSeeder::class);
    }

    public function test_the_trucker_role_cannot_be_given_a_permission_that_shows_every_company(): void
    {
        $admin = $this->superAdmin();
        $id = $this->truckerRoleId();
        $before = Role::permissionIds($id);

        foreach (Role::NOT_FOR_TRUCKERS as $permission) {
            $this->actingAs($admin)
                ->putJson(route('roles.update', $id), ['name' => Role::TRUCKER, 'permissions' => [...$before, $this->permissionId($permission)]])
                ->assertStatus(422)
                ->assertJsonValidationErrors('permissions');
        }

        $this->assertEqualsCanonicalizing($before, Role::permissionIds($id));
    }

    public function test_renaming_the_trucker_role_in_the_same_save_does_not_get_round_it(): void
    {
        $this->actingAs($this->superAdmin())
            ->putJson(route('roles.update', $this->truckerRoleId()), ['name' => 'Haulers', 'permissions' => [$this->permissionId('view trips')]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('permissions');
    }

    public function test_other_roles_can_still_be_given_them(): void
    {
        $id = (int) DB::table('roles')->where('name', 'Finance')->value('id');

        $this->actingAs($this->superAdmin())
            ->putJson(route('roles.update', $id), ['name' => 'Finance', 'permissions' => [$this->permissionId('view trips')]])
            ->assertOk();
    }

    public function test_the_seeder_takes_them_off_a_trucker_role_that_has_them(): void
    {
        $id = $this->truckerRoleId();
        $before = Role::permissionIds($id);
        Role::syncRolePermissions($id, [...$before, $this->permissionId('view trips'), $this->permissionId('view bills')]);

        $this->seed(BusinessRoleSeeder::class);

        $this->assertEqualsCanonicalizing($before, Role::permissionIds($id));
    }

    public function test_an_account_with_no_company_is_told_why_its_lists_are_empty(): void
    {
        $account = User::factory()->create();
        $account->assignRole(Role::TRUCKER);

        foreach (['trips.index', 'bills.index'] as $page) {
            $this->actingAs($account)->get(route($page))
                ->assertOk()
                ->assertSee('not linked to a trucking company');
        }
    }

    private function truckerRoleId(): int
    {
        return (int) DB::table('roles')->where('name', Role::TRUCKER)->value('id');
    }

    private function permissionId(string $name): int
    {
        return (int) DB::table('permissions')->where('name', $name)->value('id');
    }
}
