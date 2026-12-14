<?php

namespace Database\Seeders;

use App\Console\Commands\ImportMasterData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// The starting master data, from the two spreadsheets in config('seed.masterlist_folder'), through
// `truckrbill:import`. The spreadsheets hold real company data and are not in the repository, so
// without them the seed carries on. It only fills an empty database: running it again never puts the
// spreadsheet's old values back over a change made in the app. Run after BusinessRoleSeeder.
class MasterlistSeeder extends Seeder
{
    public function run(): void
    {
        $folder = rtrim((string) config('seed.masterlist_folder'), '/\\');

        if ($folder === '') {
            return;
        }

        if (DB::table('truckers')->exists() || DB::table('stores')->exists()) {
            $this->command?->info('Master data is already there: not loaded again (use truckrbill:import to update it).');

            return;
        }

        if (! is_file($folder . DIRECTORY_SEPARATOR . ImportMasterData::MASTER) && ! is_file($folder . DIRECTORY_SEPARATOR . ImportMasterData::STORES)) {
            $this->command?->warn('No master data loaded: put "' . ImportMasterData::MASTER . '" and "' . ImportMasterData::STORES . '" in ' . $folder);

            return;
        }

        // The command names a missing file or sheet itself.
        $this->command
            ? $this->command->call('truckrbill:import', ['folder' => $folder])
            : Artisan::call('truckrbill:import', ['folder' => $folder]);
    }
}
