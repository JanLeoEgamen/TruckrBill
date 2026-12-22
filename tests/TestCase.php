<?php

namespace Tests;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // The permission list is seeded once per test, not once per call.
    private bool $permissionsSeeded = false;

    // The tests WIPE the database they run on, so they refuse anything but the in-memory one. This
    // runs before RefreshDatabase. A cached config (`php artisan optimize`, run while the tests were
    // going) once pointed them at the developer's own database, and it was emptied.
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            throw new \RuntimeException("Tests stopped: they would wipe the {$connection} database \"{$database}\". They only run on SQLite in memory (phpunit.xml).");
        }

        return $app;
    }

    // Create the permissions the app checks, count(Role::PERMISSIONS), and the Super Admin and Customer roles.
    protected function seedPermissions(): void
    {
        if ($this->permissionsSeeded) {
            return;
        }

        $this->seed(PermissionSeeder::class);

        $this->permissionsSeeded = true;
    }

    // A user holding every permission. The CRUD routes are gated with
    // `permission:<name>`, so a plain factory user only ever gets 403.
    protected function superAdmin(): User
    {
        $this->seedPermissions();

        $user = User::factory()->create();
        $user->assignRole(Role::SUPER_ADMIN);

        return $user;
    }

    // The proof file a Served stop needs before its trip can close (a backload needs none).
    protected function proofFor(int ...$stopIds): void
    {
        foreach ($stopIds as $stopId) {
            \Illuminate\Support\Facades\DB::table('trip_stop_documents')->insert([
                'trip_stop_id' => $stopId, 'path' => 'stop-documents/proof.pdf', 'name' => 'proof.pdf',
                'uploaded_by' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    // A user holding exactly the given permissions, for the 403 cases.
    protected function userWith(string ...$permissions): User
    {
        $this->seedPermissions();

        $user = User::factory()->create();

        if ($permissions !== []) {
            $user->givePermissionTo($permissions);
        }

        return $user;
    }
}
