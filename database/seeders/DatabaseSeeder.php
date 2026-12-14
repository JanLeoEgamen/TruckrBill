<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Permissions and the Super Admin / Customer roles, then the first accounts (the owner
        // from .env, and the developer login on a local setup). A module with starter data of its
        // own (lookup lists, default rows) adds its seeder here.
        $this->call(PermissionSeeder::class);
        $this->call(BusinessRoleSeeder::class);
        $this->call(UserSeeder::class);
        // Last, so a bad spreadsheet cannot leave the app without an account to sign in with.
        $this->call(MasterlistSeeder::class);
    }
}
