<?php

namespace App\Console\Commands;

use App\Models\Bill;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

// Step 5: one bill per trucker for the closed, unbilled trips of the billing days set in System
// Configuration. Scheduled weekly (routes/console.php); safe to run again by hand.
class GenerateBills extends Command
{
    protected $signature = 'bills:generate
        {--from= : First delivery date to bill (Y-m-d); default: from System Configuration}
        {--to= : Last delivery date to bill (Y-m-d); default: from System Configuration}';

    protected $description = 'Make one bill per trucker from the closed trips that are not billed yet';

    public function handle(): int
    {
        [$from, $to] = Bill::weeklyRange();
        $from = $this->option('from') ? Carbon::parse($this->option('from')) : $from;
        $to = $this->option('to') ? Carbon::parse($this->option('to')) : $to;

        if ($from && $from->toDateString() > $to->toDateString()) {
            $this->error('The first date (' . $from->toDateString() . ') is after the last date (' . $to->toDateString() . ').');

            return self::FAILURE;
        }

        $result = Bill::generate($from, $to);

        $this->info(count($result['bills']) . ' bill(s) made for trips delivered ' . ($from ? 'from ' . $from->toDateString() . ' ' : '') . 'up to ' . $to->toDateString() . '.');

        foreach ($result['bills'] as $bill) {
            $this->line('  ' . $bill['number']);
        }

        if ($result['no_rate'] > 0) {
            $this->warn($result['no_rate'] . ' trip(s) have no rate and were left out.');
        }

        if ($result['no_code'] !== []) {
            $this->warn('Not billed, a VAT or withholding tax code is missing: ' . implode(', ', $result['no_code']) . '.');
        }

        if ($result['older'] > 0) {
            $this->warn($result['older'] . ' trip(s) delivered before ' . $from->toDateString() . ' are still not billed.');
        }

        return self::SUCCESS;
    }
}
