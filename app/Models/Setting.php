<?php

namespace App\Models;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

// System configuration: one row per key in `settings`. Like the other models it is a set
// of static query builder methods. A key that was never saved falls back to DEFAULTS, so
// the app works before anyone opens the configuration page.
class Setting
{
    protected const TABLE = 'settings';

    // Every row lives in the cache under this key (see all()).
    protected const CACHE_KEY = 'settings.all';

    // The keys the app knows, with the value used until one is saved.
    // The users who receive a copy of EVERY notification (a JSON list of user ids).
    public const NOTIFICATION_WATCHERS = 'notifications.watchers';

    // '1' = every notification is also sent by email; '0' = in-app only.
    public const EMAIL_NOTIFICATIONS = 'notifications.email_enabled';

    // The name shown on every page, the title bar and the emails, and the path (on the public
    // disk) of the uploaded logo. An empty logo = the built-in mark.
    public const APP_NAME = 'app.name';

    public const APP_LOGO = 'app.logo';

    // What the name is until an admin changes it: the name of the product, not .env's APP_NAME
    // (which is Laravel's "Laravel" on a fresh install).
    public const DEFAULT_APP_NAME = 'TruckrBill';

    // The colour theme (a key of config/themes.php), read through the Theme class in App\Support.
    public const THEME_ACCENT = 'theme.accent';

    // The two public legal pages, written by an admin in Markdown: the privacy policy (GET /privacy-policy)
    // and the terms of service (GET /terms-of-service). Each has its text (empty = the built-in
    // text in resources/legal/<page>.md) and an optional address people can write to.
    public const PRIVACY_POLICY_CONTENT = 'privacy_policy.content';

    public const PRIVACY_POLICY_CONTACT_EMAIL = 'privacy_policy.contact_email';

    public const TERMS_OF_SERVICE_CONTENT = 'terms_of_service.content';

    public const TERMS_OF_SERVICE_CONTACT_EMAIL = 'terms_of_service.contact_email';

    // page => the settings behind it.
    public const LEGAL_PAGES = [
        'privacy-policy' => ['content' => self::PRIVACY_POLICY_CONTENT, 'email' => self::PRIVACY_POLICY_CONTACT_EMAIL],
        'terms-of-service' => ['content' => self::TERMS_OF_SERVICE_CONTENT, 'email' => self::TERMS_OF_SERVICE_CONTACT_EMAIL],
    ];

    // The public support page (GET /support): a Markdown help text (empty = the built-in one in
    // resources/support/default.md) and the ways to reach whoever runs the service. All optional.
    public const SUPPORT_CONTENT = 'support.content';

    public const SUPPORT_EMAIL = 'support.email';

    public const SUPPORT_PHONE = 'support.phone';

    public const SUPPORT_HOURS = 'support.hours';

    // The longest page text. The value column is TEXT (65,535 BYTES) and a character can take
    // four, so 15,000 characters always fit.
    public const LEGAL_MAX_LENGTH = 15000;

    // The weekly run: the day it happens and the delivery days it bills, as ISO weekdays (1 = Monday).
    public const BILLING_RUN_DAY = 'billing.run_day';

    public const BILLING_FROM_DAY = 'billing.from_day';

    public const BILLING_TO_DAY = 'billing.to_day';

    // '1' = the run also takes older trips that were never billed. On by default: that is how Monday to
    // Wednesday deliveries, which are outside the default days, are billed the following Wednesday.
    public const BILLING_INCLUDE_OLDER = 'billing.include_older';

    // Days the company has to contest the charges of an incident report once they are approved; no bill takes
    // them before. 0 = no wait.
    public const INCIDENT_CONTEST_DAYS = 'incidents.contest_days';

    // Days after its delivery date a finished trip (see Trip::archivable) is archived by the daily run. 0 = never: people
    // archive by hand (the archive trips permission).
    public const TRIP_ARCHIVE_DAYS = 'trips.archive_days';

    // The GL account (id) every bill charge from an incident report is booked to. Empty until an admin picks one.
    public const INCIDENT_GL_ACCOUNT = 'incidents.gl_account_id';

    // The GL account (id) every approved billing adjustment is booked to, as a bill charge. Empty until an admin picks one.
    public const ADJUSTMENT_GL_ACCOUNT = 'adjustments.gl_account_id';

    // How an account that signs in for several trucking companies sees them: one at a time (it switches in the account
    // menu) or every company together in the same lists. See App\Support\CompanyScope.
    public const COMPANY_MODE = 'trucker.company_mode';

    public const COMPANY_MODES = [
        'switch' => 'One company at a time (the account switches in its menu)',
        'combined' => 'All its companies combined',
    ];

    // What happens to the driver and crew pay of our own trucks once a trip is closed.
    public const INTERNAL_AFTER_CLOSE = 'internal.after_close';

    // How long a pay period of the pay summary is, and where one starts: the weekday (weekly), a date
    // a period starts on (biweekly) or the day of the month (monthly). See App\Support\PayPeriod.
    public const INTERNAL_PAY_PERIOD = 'internal.pay_period';

    public const INTERNAL_PAY_WEEKDAY = 'internal.pay_weekday';

    public const INTERNAL_PAY_ANCHOR = 'internal.pay_anchor';

    public const INTERNAL_PAY_MONTH_DAY = 'internal.pay_month_day';

    public const PAY_PERIODS = [
        'weekly' => 'Weekly',
        'biweekly' => 'Biweekly (every two weeks)',
        'monthly' => 'Monthly',
    ];

    public const AFTER_CLOSE_CHOICES = [
        'summary' => 'Pay summary (Crew Pay page)',
        'bill' => 'Same bill flow as other truckers',
        'show' => 'Only show it on the trip',
    ];

    // Maps (config/maps.php holds what each falls back to). Off = no map is drawn anywhere and nothing is
    // asked of the tile server. `public` = the tracking link also shows one. The style is the address of a
    // MapLibre style JSON; empty = the one in config/maps.php.
    public const MAPS_ENABLED = 'maps.enabled';

    public const MAPS_PUBLIC_TRACKING = 'maps.public_tracking';

    public const MAPS_STYLE = 'maps.style';
    // Draw the planned route along the roads (the browser asks the router address) instead of straight lines.
    public const MAPS_ROUTING = 'maps.routing';
    public const MAPS_ROUTER = 'maps.router';

    public const MAPS_CENTER_LAT = 'maps.center_lat';

    public const MAPS_CENTER_LNG = 'maps.center_lng';

    // Live position (see Setting::live()): the driver's phone reports where the truck is while its trip is on the road.
    public const MAPS_LIVE = 'maps.live';

    public const MAPS_LIVE_INTERVAL = 'maps.live_interval';

    public const MAPS_LIVE_AUDIENCE = 'maps.live_audience';

    public const MAPS_LIVE_PUBLIC = 'maps.live_public';

    public const MAPS_LIVE_KEEP_DAYS = 'maps.live_keep_days';

    public const MAPS_ARRIVED = 'maps.arrived';

    public const MAPS_STARTED = 'maps.started';

    public const LIVE_AUDIENCES = ['staff' => 'Staff only', 'company' => 'Staff and the trucker\'s own company'];

    public const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public const DEFAULTS = [
        self::BILLING_RUN_DAY => '3',
        self::BILLING_FROM_DAY => '4',
        self::BILLING_TO_DAY => '7',
        self::BILLING_INCLUDE_OLDER => '1',
        self::INCIDENT_CONTEST_DAYS => '5',
        self::INCIDENT_GL_ACCOUNT => '',
        self::ADJUSTMENT_GL_ACCOUNT => '',
        self::TRIP_ARCHIVE_DAYS => '0',
        self::COMPANY_MODE => 'switch',
        self::INTERNAL_AFTER_CLOSE => 'summary',
        self::INTERNAL_PAY_PERIOD => 'weekly',
        self::INTERNAL_PAY_WEEKDAY => '1',
        self::INTERNAL_PAY_ANCHOR => '2026-01-05',
        self::INTERNAL_PAY_MONTH_DAY => '1',
        self::SUPPORT_CONTENT => '',
        self::SUPPORT_EMAIL => '',
        self::SUPPORT_PHONE => '',
        self::SUPPORT_HOURS => '',
        self::PRIVACY_POLICY_CONTENT => '',
        self::PRIVACY_POLICY_CONTACT_EMAIL => '',
        self::TERMS_OF_SERVICE_CONTENT => '',
        self::TERMS_OF_SERVICE_CONTACT_EMAIL => '',
        self::APP_NAME => self::DEFAULT_APP_NAME,
        self::APP_LOGO => '',
        // The original ink look until an admin picks a colour (an unknown value also reads as this).
        self::THEME_ACCENT => 'emerald',
        self::MAPS_ENABLED => '1',
        self::MAPS_PUBLIC_TRACKING => '1',
        self::MAPS_STYLE => '',
        self::MAPS_ROUTING => '1',
        self::MAPS_ROUTER => '',
        self::MAPS_CENTER_LAT => '',
        self::MAPS_CENTER_LNG => '',
        // Recording where people are is opt in: all off until an admin turns it on.
        self::MAPS_LIVE => '0',
        self::MAPS_LIVE_INTERVAL => '60',
        self::MAPS_LIVE_AUDIENCE => 'staff',
        self::MAPS_LIVE_PUBLIC => '0',
        self::MAPS_LIVE_KEEP_DAYS => '7',
        self::MAPS_ARRIVED => '0',
        self::MAPS_STARTED => '0',
        self::NOTIFICATION_WATCHERS => '[]',
        // Off until an admin turns it on: mail has to be set up in .env first.
        self::EMAIL_NOTIFICATIONS => '0',
    ];

    /* -------- Reads -------- */

    // One setting: the saved value, else the key's default (null for an unknown key).
    public static function get(string $key): ?string
    {
        $value = self::all()[$key]['value'] ?? null;

        return $value ?? (self::DEFAULTS[$key] ?? null);
    }

    // Every saved row as [key => ['value', 'updated_at']] from ONE query, then kept in the cache.
    // The table is small and read on every request (name, logo, switches); with a database on
    // another machine each query is a network trip. set() forgets it (after commit) on every change.
    protected static function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => DB::table(self::TABLE)
            ->get(['key', 'value', 'updated_at'])
            ->mapWithKeys(fn (object $row) => [$row->key => ['value' => $row->value, 'updated_at' => $row->updated_at]])
            ->all());
    }

    // The app's name and logo: ['name' => string, 'logo' => ?path, 'logo_url' => ?url].
    //
    // It is read on EVERY page (layouts, welcome, error pages, emails), so:
    //  - the two keys come in ONE query, remembered for the rest of the web request (not in the
    //    console: a queue worker lives for hours and must see a change; the tests count as web),
    //    and every set() forgets it, so a save is never read back stale;
    //  - it can never fail: an error page asks too, and a database that is down must not turn a
    //    500 into a second error, so any problem reads as the defaults;
    //  - a logo whose file is gone (uploads not copied to a new server) reads as "no logo" instead
    //    of a broken picture.
    public static function brand(): array
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        if ($request && $request->attributes->has('brand')) {
            return $request->attributes->get('brand');
        }

        $brand = ['name' => self::DEFAULT_APP_NAME, 'logo' => null, 'logo_url' => null];

        try {
            $name = trim((string) (self::all()[self::APP_NAME]['value'] ?? ''));
            $logo = trim((string) (self::all()[self::APP_LOGO]['value'] ?? ''));

            if ($name !== '') {
                $brand['name'] = $name;
            }

            if ($logo !== '' && Storage::disk('public')->exists($logo)) {
                $brand['logo'] = $logo;
                $brand['logo_url'] = Storage::disk('public')->url($logo);
            }
        } catch (Throwable $error) {
            // The defaults above stand.
        }

        $request?->attributes->set('brand', $brand);

        return $brand;
    }

    public static function appName(): string
    {
        return self::brand()['name'];
    }

    // The URL of the uploaded logo, or null when the built-in mark is used.
    public static function appLogoUrl(): ?string
    {
        return self::brand()['logo_url'];
    }

    // Is the email copy of notifications switched on?
    public static function emailNotifications(): bool
    {
        return self::get(self::EMAIL_NOTIFICATIONS) === '1';
    }

    // The built-in text of a legal page (Markdown, with {app_name}); '' if the file cannot be read.
    public static function defaultLegalContent(string $page): string
    {
        $text = @file_get_contents(resource_path('legal/' . $page . '.md'));

        return $text === false ? '' : str_replace("\r\n", "\n", trim($text));
    }

    // A legal page as the public page and the configuration form need it ($page: a key of LEGAL_PAGES):
    //   content       the Markdown to show (what was saved, else the built-in text)
    //   custom        true when an admin saved their own text
    //   contact_email the address to write to, or '' for none
    //   updated_at    when the text or the address last changed (null while nothing was saved)
    public static function legalPage(string $page): array
    {
        $keys = self::LEGAL_PAGES[$page];

        $saved = trim((string) self::get($keys['content']));
        $email = trim((string) self::get($keys['email']));

        $rows = collect(array_values($keys))->map(fn (string $key) => self::all()[$key]['updated_at'] ?? null)->filter();

        return [
            'content' => $saved !== '' ? $saved : self::defaultLegalContent($page),
            'custom' => $saved !== '',
            'contact_email' => $email,
            'updated_at' => $rows->isEmpty() ? null : Carbon::parse($rows->max()),
        ];
    }
    // The built-in help text of the support page (Markdown, with {app_name}); '' if unreadable.
    public static function defaultSupportContent(): string
    {
        $text = @file_get_contents(resource_path('support/default.md'));

        return $text === false ? '' : str_replace("\r\n", "\n", trim($text));
    }

    // The support page as the public page and the configuration form need it:
    //   content   the Markdown to show (what was saved, else the built-in text)
    //   custom    true when an admin saved their own text
    //   email, phone, hours   how to reach the shop ('' = not given)
    public static function support(): array
    {
        $saved = trim((string) self::get(self::SUPPORT_CONTENT));

        return [
            'content' => $saved !== '' ? $saved : self::defaultSupportContent(),
            'custom' => $saved !== '',
            'email' => trim((string) self::get(self::SUPPORT_EMAIL)),
            'phone' => trim((string) self::get(self::SUPPORT_PHONE)),
            'hours' => trim((string) self::get(self::SUPPORT_HOURS)),
        ];
    }

    // The ids of the users who receive every notification, as ints. A damaged
    // value reads as "nobody" rather than breaking a notification.
    public static function notificationWatchers(): array
    {
        return self::userIdList(self::NOTIFICATION_WATCHERS);
    }

    // A setting that holds a JSON list of user ids.
    protected static function userIdList(string $key): array
    {
        $ids = json_decode((string) self::get($key), true);

        return is_array($ids)
            ? array_values(array_unique(array_filter(array_map('intval', $ids))))
            : [];
    }

    /* -------- Writes -------- */

    // Save the app name (the caller has trimmed and validated it).
    public static function setAppName(string $name): void
    {
        self::set(self::APP_NAME, $name);
    }

    // Save the logo's path on the public disk; null goes back to the built-in mark.
    public static function setAppLogo(?string $path): void
    {
        self::set(self::APP_LOGO, $path ?? '');
    }

    public static function billingRunDay(): int
    {
        return self::weekday(self::BILLING_RUN_DAY);
    }

    public static function billingFromDay(): int
    {
        return self::weekday(self::BILLING_FROM_DAY);
    }

    public static function billingToDay(): int
    {
        return self::weekday(self::BILLING_TO_DAY);
    }

    public static function billingIncludesOlder(): bool
    {
        return self::get(self::BILLING_INCLUDE_OLDER) === '1';
    }

    // Whole days, 0 to 30. A bad saved value reads as the default.
    public static function incidentContestDays(): int
    {
        $days = self::get(self::INCIDENT_CONTEST_DAYS);

        return is_numeric($days) ? max(0, min(30, (int) $days)) : 5;
    }

    // Whole days, 0 (off) to 3650. A bad saved value reads as off, so nothing is ever archived by mistake.
    public static function tripArchiveDays(): int
    {
        $days = self::get(self::TRIP_ARCHIVE_DAYS);

        return is_numeric($days) ? max(0, min(3650, (int) $days)) : 0;
    }

    // The account for incident charges: its number and name are copied onto each charge. Null until one is picked,
    // and again if the account is deleted afterwards (nothing is then booked to a dead account).
    public static function incidentGlAccount(): ?object
    {
        $id = self::get(self::INCIDENT_GL_ACCOUNT);

        return is_numeric($id) && (int) $id > 0 ? Masterlist::find('gl-accounts', (int) $id) : null;
    }

    // The account for approved billing adjustments, as above: null until picked, and again if the account is deleted.
    public static function adjustmentGlAccount(): ?object
    {
        $id = self::get(self::ADJUSTMENT_GL_ACCOUNT);

        return is_numeric($id) && (int) $id > 0 ? Masterlist::find('gl-accounts', (int) $id) : null;
    }

    public static function companyMode(): string
    {
        $mode = (string) self::get(self::COMPANY_MODE);

        return isset(self::COMPANY_MODES[$mode]) ? $mode : 'switch';
    }

    public static function internalAfterClose(): string
    {
        $mode = (string) self::get(self::INTERNAL_AFTER_CLOSE);

        return isset(self::AFTER_CLOSE_CHOICES[$mode]) ? $mode : 'summary';
    }

    public static function payPeriod(): string
    {
        $period = (string) self::get(self::INTERNAL_PAY_PERIOD);

        return isset(self::PAY_PERIODS[$period]) ? $period : 'weekly';
    }

    public static function payWeekday(): int
    {
        return self::weekday(self::INTERNAL_PAY_WEEKDAY);
    }

    // A date (Y-m-d) on which a two-week period starts.
    public static function payAnchor(): string
    {
        $date = (string) self::get(self::INTERNAL_PAY_ANCHOR);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : self::DEFAULTS[self::INTERNAL_PAY_ANCHOR];
    }

    // 1 to 28, so that every month has it.
    public static function payMonthDay(): int
    {
        return max(1, min(28, (int) self::get(self::INTERNAL_PAY_MONTH_DAY)));
    }

    // A stored value that is not a weekday reads as the default: Bill::period() counts days until it finds it.
    private static function weekday(string $key): int
    {
        $day = (int) self::get($key);

        return isset(self::WEEKDAYS[$day]) ? $day : (int) self::DEFAULTS[$key];
    }

    public static function setBilling(string $key, string $value): void
    {
        self::set($key, $value);
    }

    // How maps are drawn: ['enabled', 'public', 'style', 'routing', 'router', 'lat', 'lng', 'zoom']. A bad or empty saved value
    // reads as the config default, so a typo in the settings can never leave a blank map or a thrown error.
    public static function maps(): array
    {
        $fallback = config('maps.center');
        $style = trim((string) self::get(self::MAPS_STYLE));
        $router = trim((string) self::get(self::MAPS_ROUTER));
        $lat = self::get(self::MAPS_CENTER_LAT);
        $lng = self::get(self::MAPS_CENTER_LNG);
        $centered = is_numeric($lat) && is_numeric($lng) && abs((float) $lat) <= 90 && abs((float) $lng) <= 180;

        return [
            'enabled' => self::get(self::MAPS_ENABLED) === '1',
            'public' => self::get(self::MAPS_PUBLIC_TRACKING) === '1',
            'style' => str_starts_with($style, 'https://') ? $style : (string) config('maps.style'),
            // Road routes need the maps themselves, so with *Show maps* off this is off too.
            'routing' => self::get(self::MAPS_ENABLED) === '1' && self::get(self::MAPS_ROUTING) === '1',
            'router' => rtrim(str_starts_with($router, 'https://') ? $router : (string) config('maps.router'), '/'),
            'lat' => $centered ? (float) $lat : (float) $fallback['lat'],
            'lng' => $centered ? (float) $lng : (float) $fallback['lng'],
            // A custom centre is a place a person looked at, so it is closer than the whole country.
            'zoom' => $centered ? 8 : (int) $fallback['zoom'],
        ];
    }

    // Live position and the "I arrived" button: ['enabled', 'interval' (seconds), 'audience', 'public', 'keep' (days, 0 = only the latest
    // point), 'arrived']. Both are part of the maps, so with *Show maps* off they are off too (off means off: no button, no
    // point accepted). A bad saved value reads as its default.
    public static function live(): array
    {
        $maps = self::get(self::MAPS_ENABLED) === '1';
        $interval = self::get(self::MAPS_LIVE_INTERVAL);
        $keep = self::get(self::MAPS_LIVE_KEEP_DAYS);
        $audience = (string) self::get(self::MAPS_LIVE_AUDIENCE);

        return [
            'enabled' => $maps && self::get(self::MAPS_LIVE) === '1',
            'interval' => is_numeric($interval) ? max(30, min(300, (int) $interval)) : 60,
            'audience' => isset(self::LIVE_AUDIENCES[$audience]) ? $audience : 'staff',
            'public' => self::get(self::MAPS_LIVE_PUBLIC) === '1',
            'keep' => is_numeric($keep) ? max(0, min(90, (int) $keep)) : 7,
            'arrived' => $maps && self::get(self::MAPS_ARRIVED) === '1',
            // The Start trip button: the time and place the driver left are kept with the trip.
            'started' => $maps && self::get(self::MAPS_STARTED) === '1',
        ];
    }

    // Switch the email copy of notifications on or off.
    public static function setEmailNotifications(bool $enabled): void
    {
        self::set(self::EMAIL_NOTIFICATIONS, $enabled ? '1' : '0');
    }

    // Save the colour theme (the caller has validated it against config/themes.php).
    public static function setThemeAccent(string $slug): void
    {
        self::set(self::THEME_ACCENT, $slug);
    }

    // Save a legal page (the caller has validated both). Only a value that really changed is
    // written, so "last updated" moves when the page does and not on every save of the form. The
    // text equal to the built-in one, or empty, is stored as '' (= keep following the built-in
    // text). A null argument leaves that value alone.
    public static function setLegalPage(string $page, ?string $content, ?string $contactEmail): void
    {
        $keys = self::LEGAL_PAGES[$page];
        $values = [];

        if ($content !== null) {
            $content = trim(str_replace("\r\n", "\n", $content));
            $values[$keys['content']] = $content === self::defaultLegalContent($page) ? '' : $content;
        }

        if ($contactEmail !== null) {
            $values[$keys['email']] = trim($contactEmail);
        }

        DB::transaction(function () use ($values) {
            foreach ($values as $key => $value) {
                if ((string) self::get($key) !== $value) {
                    self::set($key, $value);
                }
            }
        });
    }
    // Save the support page (the caller has validated everything). As for the legal pages, text equal
    // to the built-in one is stored as '' (= keep following it) and only a changed value is written.
    // A null argument leaves that value alone.
    public static function setSupport(?string $content, ?string $email, ?string $phone, ?string $hours): void
    {
        $values = [];

        if ($content !== null) {
            $content = trim(str_replace("\r\n", "\n", $content));
            $values[self::SUPPORT_CONTENT] = $content === self::defaultSupportContent() ? '' : $content;
        }

        foreach ([self::SUPPORT_EMAIL => $email, self::SUPPORT_PHONE => $phone, self::SUPPORT_HOURS => $hours] as $key => $value) {
            if ($value !== null) {
                $values[$key] = trim($value);
            }
        }

        DB::transaction(function () use ($values) {
            foreach ($values as $key => $value) {
                if ((string) self::get($key) !== $value) {
                    self::set($key, $value);
                }
            }
        });
    }

    // Save who receives every notification.
    public static function setNotificationWatchers(array $userIds): void
    {
        self::set(self::NOTIFICATION_WATCHERS, json_encode(array_values(array_unique(array_filter(array_map('intval', $userIds))))));
    }

    // Save one setting (insert, or replace the value of the existing key).
    public static function set(string $key, ?string $value): void
    {
        // The name / logo remembered for this request (see brand()) may be the one just replaced.
        request()->attributes->remove('brand');

        $now = now();

        // Not updateOrInsert: it would rewrite created_at on every save.
        $changed = DB::table(self::TABLE)->where('key', $key)->update(['value' => $value, 'updated_at' => $now]);

        if ($changed === 0 && ! DB::table(self::TABLE)->where('key', $key)->exists()) {
            DB::table(self::TABLE)->insert(['key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now]);
        }

        // Forget the cached rows once the write is visible to others (inside a transaction: at its
        // commit), or a request in between could cache the old value for good.
        DB::afterCommit(fn () => Cache::forget(self::CACHE_KEY));
    }
}
