<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

// The driver pass: one login link per trucking company (`driver_links`) and a PIN per driver
// (`driver_pins`). A driver is no `User`: they pick their name on the company's page, type the PIN, and
// the phone keeps an encrypted cookie for SESSION_DAYS. Static query builder, like the other models.
class DriverPass
{
    public const COOKIE = 'truckrbill_driver';

    // Wrong PINs in a row that lock one driver, and for how long.
    public const MAX_TRIES = 5;

    // A PIN is exactly this many numbers (the keypad on the driver's phone has this many dots).
    public const PIN_LENGTH = 6;

    public const LOCK_MINUTES = 15;

    // How long a phone stays signed in.
    public const SESSION_DAYS = 30;

    /* -------- The company's link -------- */

    public static function linkOf(int $truckerId): ?object
    {
        return DB::table('driver_links')->where('trucker_id', $truckerId)->first();
    }

    // Makes the link, or replaces it: the old address stops working at once.
    public static function makeLink(int $truckerId): void
    {
        $token = Str::random(40);

        DB::transaction(function () use ($truckerId, $token) {
            $has = DB::table('driver_links')->where('trucker_id', $truckerId)->lockForUpdate()->exists();

            if ($has) {
                DB::table('driver_links')->where('trucker_id', $truckerId)->update(['token' => $token, 'updated_at' => now()]);
            } else {
                DB::table('driver_links')->insert(['trucker_id' => $truckerId, 'token' => $token, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    public static function removeLink(int $truckerId): void
    {
        DB::table('driver_links')->where('trucker_id', $truckerId)->delete();
    }

    // The company behind a link, or null (unknown link, or the company is deleted).
    public static function companyOfLink(string $token): ?object
    {
        return DB::table('driver_links')
            ->join('truckers', 'truckers.id', '=', 'driver_links.trucker_id')
            ->whereNull('truckers.deleted_at')
            ->where('driver_links.token', $token)
            ->first(['truckers.id', 'truckers.company_name']);
    }

    /* -------- A driver's PIN -------- */

    // A PIN anyone would try first: 000000, 123456, 654321, 123123, 121212.
    public static function weak(string $pin): bool
    {
        return preg_match('/^(\d)\1+$/', $pin) === 1
            || str_contains('0123456789', $pin)
            || str_contains('9876543210', $pin)
            || preg_match('/^(\d{2,3})\1$/', $pin) === 1
            || preg_match('/^(\d{2})\1\1$/', $pin) === 1;
    }

    // Sets the PIN (and gives access). Every phone that was signed in as this driver is signed out.
    // Sign in checks the hash; the encrypted copy is only so the trucker can look at the PIN again.
    public static function setPin(int $driverId, string $pin): void
    {
        self::change($driverId, self::secret($pin), true);
    }

    private static function secret(string $pin): array
    {
        return ['pin_hash' => Hash::make($pin), 'pin_encrypted' => Crypt::encryptString($pin)];
    }

    // A random PIN the server would accept (not an easy one).
    public static function randomPin(): string
    {
        do {
            $pin = str_pad((string) random_int(0, 10 ** self::PIN_LENGTH - 1), self::PIN_LENGTH, '0', STR_PAD_LEFT);
        } while (self::weak($pin));

        return $pin;
    }

    // The PIN as the trucker typed or generated it, or null (no sign in, or it was given before the copy existed).
    public static function revealPin(int $driverId): ?string
    {
        $stored = DB::table('driver_pins')->where('driver_id', $driverId)->whereNotNull('pin_hash')->value('pin_encrypted');

        if ($stored === null) {
            return null;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            // The app key changed: the copy is useless, the PIN still signs in.
            return null;
        }
    }

    // A PIN for every driver of the company that has no sign in. One lock, one insert for the new rows.
    // Drivers that already have a PIN are left alone (their phones stay signed in). Returns who got one.
    public static function generateMissing(int $truckerId): array
    {
        return DB::transaction(function () use ($truckerId) {
            $drivers = DB::table('drivers')->whereNull('deleted_at')->where('trucker_id', $truckerId)->where('role', 'Driver')
                ->orderBy('name')->orderBy('id')->get(['id', 'name']);
            $rows = DB::table('driver_pins')->whereIn('driver_id', $drivers->pluck('id')->all())->lockForUpdate()->get()->keyBy('driver_id');

            $new = [];
            $done = [];

            foreach ($drivers as $driver) {
                $row = $rows->get($driver->id);

                if ($row && $row->pin_hash !== null) {
                    continue;
                }

                $changes = self::secret(self::randomPin()) + ['failed_tries' => 0, 'locked_until' => null, 'updated_at' => now()];

                if ($row) {
                    DB::table('driver_pins')->where('driver_id', $driver->id)->update($changes + ['session_version' => $row->session_version + 1]);
                } else {
                    $new[] = $changes + ['driver_id' => $driver->id, 'session_version' => 1, 'created_at' => now()];
                }

                $done[] = $driver->name;
            }

            if ($new) {
                DB::table('driver_pins')->insert($new);
            }

            return $done;
        });
    }

    // Access off: no PIN works and every phone is signed out. The row stays so an old cookie can
    // never match a later PIN (the version only goes up).
    public static function turnOff(int $driverId): void
    {
        self::change($driverId, ['pin_hash' => null, 'pin_encrypted' => null], true);
    }

    public static function unlock(int $driverId): void
    {
        DB::table('driver_pins')->where('driver_id', $driverId)->update(['failed_tries' => 0, 'locked_until' => null]);
    }

    // Signs every driver of the company out, on every phone. Their PINs keep working.
    public static function signOutCompany(int $truckerId): void
    {
        DB::table('driver_pins')
            ->whereIn('driver_id', DB::table('drivers')->where('trucker_id', $truckerId)->select('id'))
            ->increment('session_version');
    }

    private static function change(int $driverId, array $changes, bool $endSessions): void
    {
        DB::transaction(function () use ($driverId, $changes, $endSessions) {
            $row = DB::table('driver_pins')->where('driver_id', $driverId)->lockForUpdate()->first();
            $reset = ['failed_tries' => 0, 'locked_until' => null, 'updated_at' => now()];

            if ($row) {
                DB::table('driver_pins')->where('driver_id', $driverId)->update($changes + $reset + [
                    'session_version' => $row->session_version + ($endSessions ? 1 : 0),
                ]);
            } else {
                DB::table('driver_pins')->insert($changes + $reset + ['driver_id' => $driverId, 'created_at' => now()]);
            }
        });
    }

    // Checks a PIN. ['ok', version], ['wrong'] or ['locked', Carbon until]. The row is locked, so two
    // phones guessing at once still count every try. Five wrong ones lock this driver for a while.
    public static function check(int $driverId, string $pin): array
    {
        return DB::transaction(function () use ($driverId, $pin) {
            $row = DB::table('driver_pins')->where('driver_id', $driverId)->lockForUpdate()->first();

            if (! $row || $row->pin_hash === null) {
                return ['wrong'];
            }

            if ($row->locked_until !== null && Carbon::parse($row->locked_until)->isFuture()) {
                return ['locked', Carbon::parse($row->locked_until)];
            }

            if (Hash::check($pin, $row->pin_hash)) {
                DB::table('driver_pins')->where('driver_id', $driverId)
                    ->update(['failed_tries' => 0, 'locked_until' => null, 'last_sign_in_at' => now()]);

                return ['ok', (int) $row->session_version];
            }

            if ($row->failed_tries + 1 >= self::MAX_TRIES) {
                $until = now()->addMinutes(self::LOCK_MINUTES);
                DB::table('driver_pins')->where('driver_id', $driverId)->update(['failed_tries' => 0, 'locked_until' => $until]);

                return ['locked', $until];
            }

            DB::table('driver_pins')->where('driver_id', $driverId)->increment('failed_tries');

            return ['wrong'];
        });
    }

    /* -------- Who may sign in on a company's page -------- */

    // The drivers that have a PIN, for the name list: id and the short name. Helpers (role Crew) never.
    public static function pickList(int $truckerId): Collection
    {
        $drivers = DB::table('drivers')
            ->join('driver_pins', 'driver_pins.driver_id', '=', 'drivers.id')
            ->whereNull('drivers.deleted_at')
            ->where('drivers.trucker_id', $truckerId)->where('drivers.role', 'Driver')
            ->whereNotNull('driver_pins.pin_hash')
            ->orderBy('drivers.name')->orderBy('drivers.id')
            ->get(['drivers.id', 'drivers.name', 'drivers.code']);

        $short = $drivers->map(fn (object $driver) => self::shortName($driver->name));
        $twice = $short->duplicates()->all();

        // Two "Juan D." on one list: the driver's code tells them apart.
        return $drivers->map(fn (object $driver, int $index) => (object) [
            'id' => $driver->id,
            'label' => $short[$index] . (in_array($short[$index], $twice, true) ? ' (' . $driver->code . ')' : ''),
        ]);
    }

    // "Juan Dela Cruz" is listed as "Juan C.": a stranger with the link sees no full names.
    public static function shortName(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($words) < 2) {
            return $words[0] ?? '';
        }

        return $words[0] . ' ' . mb_strtoupper(mb_substr(end($words), 0, 1)) . '.';
    }

    // A driver of this company who may sign in. Anything else (another company, a helper, a deleted
    // or switched off driver) is null, and the page answers the same as for a wrong PIN.
    public static function signInTarget(int $truckerId, int $driverId): ?object
    {
        return DB::table('drivers')
            ->whereNull('deleted_at')->where('trucker_id', $truckerId)->where('role', 'Driver')->where('id', $driverId)
            ->first(['id']);
    }

    /* -------- The phone's cookie -------- */

    public static function cookie(int $driverId, int $version): Cookie
    {
        return cookie(self::COOKIE, json_encode(['d' => $driverId, 'v' => $version, 't' => now()->timestamp]), self::SESSION_DAYS * 24 * 60);
    }

    // The driver this phone is signed in as, or null. One query: the PIN must still be on, with the
    // same version, and the driver and the company must still be there.
    public static function fromRequest(Request $request): ?object
    {
        $value = $request->cookie(self::COOKIE);
        $data = is_string($value) ? json_decode($value, true) : null;

        if (! is_array($data) || ! is_int($data['d'] ?? null) || ! is_int($data['v'] ?? null) || ! is_int($data['t'] ?? null)) {
            return null;
        }

        if (now()->timestamp - $data['t'] > self::SESSION_DAYS * 86400) {
            return null;
        }

        return DB::table('drivers')
            ->join('driver_pins', 'driver_pins.driver_id', '=', 'drivers.id')
            ->join('truckers', 'truckers.id', '=', 'drivers.trucker_id')
            ->whereNull('drivers.deleted_at')->whereNull('truckers.deleted_at')
            ->where('drivers.role', 'Driver')->where('drivers.id', $data['d'])
            ->whereNotNull('driver_pins.pin_hash')->where('driver_pins.session_version', $data['v'])
            ->first(['drivers.id', 'drivers.name', 'drivers.trucker_id', 'truckers.company_name']);
    }

    /* -------- For the trucker's page -------- */

    // driver id => the PIN row, for the drivers of one company.
    public static function statusOf(Collection $driverIds): Collection
    {
        return DB::table('driver_pins')->whereIn('driver_id', $driverIds->all())->get()->keyBy('driver_id');
    }
}
