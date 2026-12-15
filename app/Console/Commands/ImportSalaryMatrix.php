<?php

namespace App\Console\Commands;

use App\Support\RuleViolation;
use App\Support\SalaryMatrix;
use App\Support\Xlsx;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Load the driver and crew pay of our own trucks from the salary matrix spreadsheet. Safe to run again:
// a row with the same depot, truck type, destination and start date is updated, never duplicated.
class ImportSalaryMatrix extends Command
{
    protected $signature = 'truckrbill:import-salary {file : The salary matrix .xlsx}
        {--from= : The day the amounts start (Y-m-d); default 1 January of this year}
        {--dry-run : Show what would be imported, save nothing}';

    protected $description = 'Import the driver and crew salary matrix of our own trucks';

    // The name MasterlistSeeder looks for. The command itself takes any file.
    public const FILE = 'table eggs salary matrix.xlsx';

    public function handle(): int
    {
        $file = $this->argument('file');

        if (! is_file($file)) {
            $this->error('Missing file: ' . $file);

            return self::FAILURE;
        }

        $from = $this->option('from') ? Carbon::parse($this->option('from'))->toDateString() : now()->startOfYear()->toDateString();

        try {
            $matrix = SalaryMatrix::read(Xlsx::grid($file));
        } catch (RuleViolation $violation) {
            $this->error($violation->getMessage());

            return self::FAILURE;
        }

        DB::beginTransaction();
        [$added, $updated] = SalaryMatrix::save($matrix['rates'], $from);
        $this->option('dry-run') ? DB::rollBack() : DB::commit();

        foreach ($matrix['conflicts'] as $conflict) {
            $this->warn('Two amounts in the file, the first is used: ' . $conflict);
        }

        $this->info(($this->option('dry-run') ? 'Would add ' : 'Added ') . $added . ' and update ' . $updated . ' salary rates, starting ' . $from . '.');

        return self::SUCCESS;
    }
}
