<?php

namespace App\Models;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// The drivers and helpers of ONE company, for its own page (My Drivers). The rows are the ones of
// Master Data -> Drivers and crew, written through App\Models\Masterlist.
class Driver
{
    private const TABLE = 'drivers';

    // Drivers first, then crew, each by name. `plates`: the trucks they usually drive.
    public static function ofCompany(int $truckerId): Collection
    {
        $drivers = DB::table(self::TABLE)->whereNull('deleted_at')->where('trucker_id', $truckerId)
            ->orderByDesc('role')->orderBy('name')->orderBy('id')->get();

        $plates = DB::table('trucks')->whereNull('deleted_at')->whereIn('driver_id', $drivers->pluck('id')->all())
            ->orderBy('plate_number')->get(['driver_id', 'plate_number'])->groupBy('driver_id');

        // Who has a PIN, who is locked and when each last signed in: the status only, never the hash.
        $pins = DriverPass::statusOf($drivers->pluck('id'));

        return $drivers->each(function (object $driver) use ($plates, $pins) {
            $driver->plates = $plates->get($driver->id)?->pluck('plate_number')->implode(', ') ?? '';

            $pin = $pins->get($driver->id);
            $driver->has_pin = $pin !== null && $pin->pin_hash !== null;
            // Only whether a copy exists: the PIN itself is fetched when the trucker presses Show PIN.
            $driver->pin_visible = $driver->has_pin && $pin->pin_encrypted !== null;
            $driver->locked = $driver->has_pin && $pin->locked_until !== null && Carbon::parse($pin->locked_until)->isFuture();
            $driver->last_sign_in_at = $pin?->last_sign_in_at;
        });
    }

    // Another company's driver is not found.
    public static function findOfCompany(int $truckerId, int $id): ?object
    {
        return DB::table(self::TABLE)->whereNull('deleted_at')->where('trucker_id', $truckerId)->where('id', $id)->first();
    }

    // Codes are unique across every company and the trucker is not asked for one: the company's code
    // and a running number (ABC-D001). Deleted drivers keep theirs.
    public static function addToCompany(int $truckerId, array $attributes): void
    {
        DB::transaction(function () use ($truckerId, $attributes) {
            // The company is locked, so two adds at once cannot take the same number.
            $company = DB::table('truckers')->where('id', $truckerId)->lockForUpdate()->value('code');
            $prefix = $company . '-D';

            $last = DB::table(self::TABLE)->where('code', 'like', $prefix . '%')->pluck('code')
                ->map(fn (string $code) => (int) substr($code, strlen($prefix)))
                ->max() ?? 0;

            Masterlist::create('drivers', $attributes + [
                'trucker_id' => $truckerId,
                'code' => $prefix . str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT),
            ]);
        });
    }
}
