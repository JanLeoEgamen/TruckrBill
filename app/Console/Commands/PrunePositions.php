<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Models\TripPosition;
use Illuminate\Console\Command;

// The truck's trail is personal data: keep it only as long as System Configuration -> Maps says (default 7
// days). It runs even while live position is switched off, so what was recorded does not stay for ever.
// "0 days" means only the latest point of a trip is kept, and that is done when a point is saved; here it
// still clears what is older than a day.
class PrunePositions extends Command
{
    protected $signature = 'positions:prune {--days= : Delete points older than this (default: the setting)}';

    protected $description = 'Delete truck positions older than the number of days kept in System Configuration';

    public function handle(): int
    {
        $days = $this->option('days') !== null ? (int) $this->option('days') : Setting::live()['keep'];

        $this->info(TripPosition::prune(max(1, $days)) . ' position(s) deleted.');

        return self::SUCCESS;
    }
}
