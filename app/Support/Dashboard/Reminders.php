<?php

namespace App\Support\Dashboard;

use App\Models\Bill;
use App\Models\User;
use Illuminate\Support\Facades\DB;

// "Worth a look": things nobody is told about but that will be a problem later. For staff who
// schedule trips; each line only for someone who can do something about it.
class Reminders
{
    public static function forUser(User $user): ?array
    {
        if (! $user->can('view trips')) {
            return null;
        }

        $lines = [];
        $upload = $user->can('upload trips');
        $manage = $user->can('manage trips');

        if (($upload || $manage) && ! DB::table('trips')->where('status', '!=', 'cancelled')->whereDate('delivery_date', now()->addDay()->toDateString())->exists()) {
            $lines[] = ['text' => __('No trips are scheduled for tomorrow.'), 'url' => $upload ? route('schedule.create') : route('trips.index')];
        }

        if ($manage) {
            // Rates are not the depot's to see ("view rates"), nor are the trips that have none.
            $noRate = $user->can('view rates')
                ? Bill::billable(DB::table('trips'))->where('status', '!=', 'cancelled')->whereNull('bill_id')->whereNull('rate')->count()
                : 0;

            if ($noRate) {
                $lines[] = ['text' => trans_choice(':count trip has no rate, so it cannot be billed.|:count trips have no rate, so they cannot be billed.', $noRate), 'url' => route('trips.index', ['rate' => 'none'])];
            }

            $waiting = DB::table('trip_stops')->whereNull('trip_id')->whereNull('disposition')->count();

            if ($waiting) {
                $lines[] = ['text' => trans_choice(':count store is waiting for a truck.|:count stores are waiting for a truck.', $waiting), 'url' => route('trips.unassigned')];
            }
        }

        return $lines ? ['lines' => $lines] : null;
    }
}
