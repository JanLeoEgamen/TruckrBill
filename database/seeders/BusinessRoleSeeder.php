<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

// The job roles (Trucker, Logistics, Depot, Depot Head, Manager, Finance) and the depots with their profit
// centers. Each is created only when missing, so running it again never undoes an admin's change,
// except one: a permission in Role::NOT_FOR_TRUCKERS is taken off the Trucker role.
// Run after PermissionSeeder.
class BusinessRoleSeeder extends Seeder
{
    private const DEPOTS = [
        'PLARIDEL' => 'BVBNEGDEPLA',
        'STA ROSA' => 'BVBNEGDESTA',
        'MADERA' => 'BVBNEGFAPDMDFA',
        'SAN PASCUAL' => 'BVBNEGFAPDSPFA',
        'VICTORY' => 'VICTORY EGG FARM',
    ];

    public function run(): void
    {
        $now = now();

        foreach (Role::BUSINESS_ROLES as $name => $permissions) {
            if (DB::table('roles')->where('name', $name)->where('guard_name', 'web')->exists()) {
                continue;
            }

            $roleId = (int) DB::table('roles')->insertGetId(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);

            Role::syncRolePermissions($roleId, DB::table('permissions')->whereIn('name', $permissions)->pluck('id')->all());
        }

        $this->repairTruckerRole();

        foreach (self::DEPOTS as $name => $profitCenter) {
            DB::table('depots')->insertOrIgnore(['name' => $name, 'profit_center' => $profitCenter, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    private function repairTruckerRole(): void
    {
        $removed = DB::table('role_has_permissions')
            ->whereIn('role_id', DB::table('roles')->where('name', Role::TRUCKER)->where('guard_name', 'web')->select('id'))
            ->whereIn('permission_id', DB::table('permissions')->whereIn('name', Role::NOT_FOR_TRUCKERS)->select('id'))
            ->delete();

        if ($removed) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $this->command?->warn('The Trucker role could see every company: ' . $removed . ' permission(s) removed.');
        }
    }
}
