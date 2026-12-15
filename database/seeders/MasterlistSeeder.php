<?php

namespace Database\Seeders;

use App\Console\Commands\ImportMasterData;
use App\Console\Commands\ImportSalaryMatrix;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// The starting master data, from the spreadsheets in config('seed.masterlist_folder'), through
// `truckrbill:import` and `truckrbill:import-salary`. They hold real company data and are not in the
// repository, so without them the seed carries on. Each part only fills an empty table: running it
// again never puts a spreadsheet's old values back over a change made in the app. Run after
// BusinessRoleSeeder.
class MasterlistSeeder extends Seeder
{
    public function run(): void
    {
        $folder = rtrim((string) config('seed.masterlist_folder'), '/\\');

        if ($folder === '') {
            return;
        }

        // The salary matrix second: it reuses the depots and truck types the master data made.
        $this->masterData($folder);
        $this->salaryMatrix($folder);
    }

    private function masterData(string $folder): void
    {
        if (DB::table('truckers')->exists() || DB::table('stores')->exists()) {
            $this->command?->info('Master data is already there: not loaded again (use truckrbill:import to update it).');

            return;
        }

        if (! is_file($folder . DIRECTORY_SEPARATOR . ImportMasterData::MASTER) && ! is_file($folder . DIRECTORY_SEPARATOR . ImportMasterData::STORES)) {
            $this->command?->warn('No master data loaded: put "' . ImportMasterData::MASTER . '" and "' . ImportMasterData::STORES . '" in ' . $folder);

            return;
        }

        // The command names a missing file or sheet itself.
        $this->import('truckrbill:import', ['folder' => $folder]);
    }

    private function salaryMatrix(string $folder): void
    {
        if (DB::table('salary_rates')->exists()) {
            $this->command?->info('The salary matrix is already there: not loaded again (use truckrbill:import-salary to update it).');

            return;
        }

        $file = $folder . DIRECTORY_SEPARATOR . ImportSalaryMatrix::FILE;

        if (! is_file($file)) {
            $this->command?->warn('No salary matrix loaded: put "' . ImportSalaryMatrix::FILE . '" in ' . $folder);

            return;
        }

        $this->import('truckrbill:import-salary', ['file' => $file]);
    }

    private function import(string $command, array $arguments): void
    {
        $this->command
            ? $this->command->call($command, $arguments)
            : Artisan::call($command, $arguments);
    }
}
