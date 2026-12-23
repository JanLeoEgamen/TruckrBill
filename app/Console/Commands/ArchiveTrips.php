<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Models\Trip;
use Illuminate\Console\Command;

// Hides finished trips from the Trips list once they are older than the days set in System Configuration -> Old trips.
// 0 days there means nobody is archived automatically; --days overrides the setting for one run. A trip a person brought
// back is skipped (trips.unarchived_at). It only sets a flag: bills, reports and the trip page are untouched.
class ArchiveTrips extends Command
{
    protected $signature = 'trips:archive {--days= : Archive trips delivered more than this many days ago (default: the setting)}';

    protected $description = 'Archive finished trips older than the days set in System Configuration';

    public function handle(): int
    {
        $days = $this->option('days') !== null ? (int) $this->option('days') : Setting::tripArchiveDays();

        if ($days < 1) {
            $this->info('Automatic archiving is off (System Configuration, Old trips). Nothing done.');

            return self::SUCCESS;
        }

        $this->info(Trip::archiveOlderThan($days) . ' trip(s) archived.');

        return self::SUCCESS;
    }
}
