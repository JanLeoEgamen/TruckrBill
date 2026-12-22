<?php

namespace App\Console\Commands;

use App\Models\Bill;
use Illuminate\Console\Command;

// An approved incident charge waits for the company's time to contest it (System Configuration -> Billing).
// When that time is over, a charge whose trip is already on a bill goes onto that bill; a trip not billed yet
// takes its charges when the weekly run makes its bill. Runs every hour, so a charge is on the bill soon after
// its time is over. A contested charge stays where it is until the contest is decided.
class ApplyIncidentCharges extends Command
{
    protected $signature = 'incidents:apply-charges';

    protected $description = 'Put approved incident charges, whose time to contest is over, onto the bills of their trips';

    public function handle(): int
    {
        $this->info(Bill::applyIncidentCharges() . ' charge(s) put on a bill.');

        return self::SUCCESS;
    }
}
