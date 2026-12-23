<?php

namespace App\Http\Controllers;

use App\Models\Masterlist;
use App\Models\Setting;
use App\Models\User;
use App\Support\Theme;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

// System configuration: the values the rest of the app starts from: the app's name and logo, its colour
// theme, the public support page, the privacy policy and terms of service, and who is notified. The page
// is laid out in tabs so a module can add its own settings beside them.
class SettingController extends Controller implements HasMiddleware
{
    // Each method only runs with the matching permission.
    public static function middleware(): array
    {
        return [
            new Middleware('permission:view settings', only: ['index']),
            new Middleware('permission:edit settings', only: ['update']),
        ];
    }

    // The configuration page.
    public function index()
    {
        return view('settings.index', [
            'brand' => Setting::brand(),
            // The colour theme: the picked one, the choices, their swatches and the CSS of each (for the live preview).
            'themeAccent' => Theme::current(),
            'themeDefault' => Theme::default(),
            'themes' => Theme::options(),
            'swatches' => Theme::swatches(),
            'themePreviews' => Theme::previews(),
            'support' => Setting::support(),
            // When bills are made and which trips they take.
            'billing' => [
                'run_day' => Setting::billingRunDay(), 'from_day' => Setting::billingFromDay(), 'to_day' => Setting::billingToDay(),
                'include_older' => Setting::billingIncludesOlder(),
                'contest_days' => Setting::incidentContestDays(),
                'archive_days' => Setting::tripArchiveDays(),
                'incident_gl_account' => (int) Setting::incidentGlAccount()?->id,
                'adjustment_gl_account' => (int) Setting::adjustmentGlAccount()?->id,
            ],
            // The GL accounts the incident charge account is picked from.
            'glAccounts' => Masterlist::options('gl_accounts', 'account_number', [], 'name'),
            'companyMode' => Setting::companyMode(),
            // Our own trucks: what happens to their pay.
            'internal' => [
                'after_close' => Setting::internalAfterClose(),
                'pay_period' => Setting::payPeriod(), 'pay_weekday' => Setting::payWeekday(),
                'pay_anchor' => Setting::payAnchor(), 'pay_month_day' => Setting::payMonthDay(),
            ],
            // The public legal pages (privacy, policy), each with its text and contact email.
            'legal' => collect(array_keys(Setting::LEGAL_PAGES))
                ->mapWithKeys(fn (string $page) => [$page => Setting::legalPage($page)])
                ->all(),
            'live' => Setting::live() + [
                // What is saved, not what it is cut down to while *Show maps* is off.
                'live_saved' => Setting::get(Setting::MAPS_LIVE) === '1',
                'arrived_saved' => Setting::get(Setting::MAPS_ARRIVED) === '1',
                'started_saved' => Setting::get(Setting::MAPS_STARTED) === '1',
            ],
            'maps' => Setting::maps() + [
                // What is typed, not what it falls back to: an empty box means "the built-in map".
                'style_saved' => (string) Setting::get(Setting::MAPS_STYLE),
                'lat_saved' => (string) Setting::get(Setting::MAPS_CENTER_LAT),
                'lng_saved' => (string) Setting::get(Setting::MAPS_CENTER_LNG),
                'style_default' => (string) config('maps.style'),
                'routing_saved' => Setting::get(Setting::MAPS_ROUTING) === '1',
                'router_saved' => (string) Setting::get(Setting::MAPS_ROUTER),
                'router_default' => (string) config('maps.router'),
            ],
            'emailNotifications' => Setting::emailNotifications(),
            // Mail is sent through the mailer of .env; `log` / `array` only record it.
            'mailer' => (string) config('mail.default'),
            // Who can be picked to receive every notification, and who is picked now.
            'users' => User::getAll(),
            'watchers' => Setting::notificationWatchers(),
        ]);
    }

    // Save the configuration.
    public function update(Request $request)
    {
        // "  Acme  " is "Acme"; a name of spaces only is empty and fails `required`.
        if (is_string($request->input('app_name'))) {
            $request->merge(['app_name' => trim($request->input('app_name'))]);
        }

        $validated = $request->validate([
            // The name shown on every page and in the emails. Sent by the form; a caller that
            // leaves it out changes nothing.
            'app_name' => ['sometimes', 'required', 'string', 'max:60'],
            // The logo: a raster picture only. NOT svg: an uploaded svg opened on its own URL
            // runs its scripts on this site's origin, and `image` (without allow_svg) refuses it.
            'app_logo' => ['nullable', 'file', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'remove_app_logo' => ['sometimes', 'boolean'],
            // The colour theme: one of the blocks of config/themes.php. A caller that leaves it out changes nothing.
            'theme_accent' => ['sometimes', 'required', Rule::in(array_keys(Theme::all()))],
            // Billing. A caller that leaves a field out changes nothing.
            'bill_run_day' => ['sometimes', 'required', 'integer', 'between:1,7'],
            'bill_from_day' => ['sometimes', 'required', 'integer', 'between:1,7'],
            'bill_to_day' => ['sometimes', 'required', 'integer', 'between:1,7'],
            'bill_include_older' => ['sometimes', 'boolean'],
            // Days the company can contest the approved charges of an incident report.
            'incident_contest_days' => ['sometimes', 'required', 'integer', 'between:0,30'],
            // Days after delivery a finished trip is archived by the daily run; 0 = by hand only.
            'trip_archive_days' => ['sometimes', 'required', 'integer', 'between:0,3650'],
            // The account every bill charge from an incident report is booked to.
            'incident_gl_account_id' => ['sometimes', 'nullable', 'integer', Rule::exists('gl_accounts', 'id')->whereNull('deleted_at')],
            // The account every approved billing adjustment is booked to.
            'adjustment_gl_account_id' => ['sometimes', 'nullable', 'integer', Rule::exists('gl_accounts', 'id')->whereNull('deleted_at')],
            // How an account of several companies sees them.
            'company_mode' => ['sometimes', 'required', Rule::in(array_keys(Setting::COMPANY_MODES))],
            // Our own trucks.
            'internal_after_close' => ['sometimes', 'required', Rule::in(array_keys(Setting::AFTER_CLOSE_CHOICES))],
            // The pay period of the pay summary.
            'internal_pay_period' => ['sometimes', 'required', Rule::in(array_keys(Setting::PAY_PERIODS))],
            'internal_pay_weekday' => ['sometimes', 'required', 'integer', 'between:1,7'],
            'internal_pay_anchor' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'internal_pay_month_day' => ['sometimes', 'required', 'integer', 'between:1,28'],
            // The users who get a copy of every notification. The form always sends the
            // key (an empty entry when nobody is picked), so leaving it out - an older
            // caller - changes nothing.
            'notification_watchers' => ['nullable', 'array'],
            'notification_watchers.*' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            // Also send every notification by email. The form always sends 0 or 1; a
            // caller that leaves it out changes nothing.
            'email_notifications' => ['sometimes', 'boolean'],
            // Maps. The style is fetched by every visitor's browser, so it has to be https; empty = the built-in
            // one. The centre is a pair: both or neither (these two have no "sometimes", or a lone one would pass). The other fields: a caller that leaves one out changes nothing.
            'maps_enabled' => ['sometimes', 'boolean'],
            'maps_public_tracking' => ['sometimes', 'boolean'],
            'maps_style' => ['sometimes', 'nullable', 'string', 'max:300', 'url:https'],
            // Roads between the stops: a switch and the address of the routing server (https, like the style).
            'maps_routing' => ['sometimes', 'boolean'],
            'maps_router' => ['sometimes', 'nullable', 'string', 'max:300', 'url:https'],
            // Live position: the switches, how often the phone reports (seconds), who may see it and how long it is kept.
            'maps_live' => ['sometimes', 'boolean'],
            'maps_live_public' => ['sometimes', 'boolean'],
            'maps_arrived' => ['sometimes', 'boolean'],
            'maps_started' => ['sometimes', 'boolean'],
            'maps_live_interval' => ['sometimes', 'integer', 'between:30,300'],
            'maps_live_audience' => ['sometimes', Rule::in(array_keys(Setting::LIVE_AUDIENCES))],
            'maps_live_keep_days' => ['sometimes', 'integer', 'between:0,90'],
            'maps_center_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:maps_center_lng'],
            'maps_center_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:maps_center_lat'],
            // The public support page (GET /support): a Markdown help text (empty = the built-in one)
            // and how to reach whoever runs the service. All optional; a caller that leaves a field out changes nothing.
            'support_content' => ['sometimes', 'nullable', 'string', 'max:' . Setting::LEGAL_MAX_LENGTH],
            'support_email' => ['sometimes', 'nullable', 'email', 'max:120'],
            // Digits with the usual separators: +63 (2) 8123-4567, 0917 123 4567.
            'support_phone' => ['sometimes', 'nullable', 'string', 'max:40', 'regex:/^[0-9+()\-.\s]*$/'],
            'support_hours' => ['sometimes', 'nullable', 'string', 'max:120'],
            // The public legal pages (GET /privacy-policy, GET /terms-of-service): Markdown text, and the address
            // people can write to. An empty text goes back to the built-in one. A caller that leaves
            // a field out changes nothing.
            'privacy_policy_content' => ['sometimes', 'nullable', 'string', 'max:' . Setting::LEGAL_MAX_LENGTH],
            'privacy_policy_contact_email' => ['sometimes', 'nullable', 'email', 'max:120'],
            'terms_of_service_content' => ['sometimes', 'nullable', 'string', 'max:' . Setting::LEGAL_MAX_LENGTH],
            'terms_of_service_contact_email' => ['sometimes', 'nullable', 'email', 'max:120'],
        ], [
            'app_name.required' => 'The app name cannot be empty.',
            'app_name.max' => 'The app name can have at most 60 characters.',
            'app_logo.image' => 'The logo must be a picture (JPG, PNG or WebP).',
            'app_logo.mimes' => 'The logo must be a JPG, PNG or WebP picture.',
            'app_logo.max' => 'The logo can be at most 2 MB.',
            'theme_accent.in' => 'Pick one of the colour themes in the list.',
            'theme_accent.required' => 'Pick a colour theme.',
            'internal_pay_anchor.required' => 'Pick a date a two-week pay period starts on.',
            'internal_pay_anchor.date_format' => 'Pick a date a two-week pay period starts on.',
            'notification_watchers.*.exists' => 'One of the picked users does not exist any more.',
            'incident_contest_days.between' => 'The time to contest incident charges is 0 to 30 days.',
            'incident_gl_account_id.exists' => 'Pick one of the GL accounts in the list.',
            'adjustment_gl_account_id.exists' => 'Pick one of the GL accounts in the list.',
            'incident_contest_days.integer' => 'The time to contest incident charges is a whole number of days.',
            'trip_archive_days.between' => 'Archive finished trips after 0 to 3650 days (0 = only by hand).',
            'trip_archive_days.integer' => 'The days before a finished trip is archived is a whole number.',
            'maps_style.url' => 'The map style must be a web address that starts with https://.',
            'maps_style.max' => 'The map style address can have at most :max characters.',
            'maps_router.url' => 'The route server must be a web address that starts with https://.',
            'maps_router.max' => 'The route server address can have at most :max characters.',
            'maps_live_interval.between' => 'The live position is sent every 30 to 300 seconds.',
            'maps_live_interval.integer' => 'The live position interval is a whole number of seconds.',
            'maps_live_keep_days.between' => 'The live trail is kept for 0 to 90 days.',
            'maps_live_keep_days.integer' => 'The live trail days are a whole number.',
            'maps_center_lat.between' => 'The map centre latitude is between -90 and 90.',
            'maps_center_lng.between' => 'The map centre longitude is between -180 and 180.',
            'maps_center_lat.required_with' => 'Give both the latitude and the longitude of the map centre, or leave both empty.',
            'maps_center_lng.required_with' => 'Give both the latitude and the longitude of the map centre, or leave both empty.',
            'support_content.max' => 'The support page can have at most :max characters.',
            'support_email.email' => 'The support email must be a valid email address.',
            'support_phone.regex' => 'The support phone can only hold digits, spaces and + ( ) - .',
            'support_phone.max' => 'The support phone can have at most :max characters.',
            'support_hours.max' => 'The support hours can have at most :max characters.',
            'privacy_policy_content.max' => 'The privacy policy can have at most :max characters.',
            'privacy_policy_contact_email.email' => 'The privacy contact must be a valid email address.',
            'terms_of_service_content.max' => 'The terms of service can have at most :max characters.',
            'terms_of_service_contact_email.email' => 'The terms of service contact must be a valid email address.',
        ]);

        // The new logo is written BEFORE the transaction (a file cannot be rolled back) and the
        // old one is deleted only AFTER the row points at the new one, so a failed save never
        // leaves the app without its logo; a failed save removes the new file again.
        $previousLogo = (string) Setting::get(Setting::APP_LOGO);
        $newLogo = $request->hasFile('app_logo') ? $request->file('app_logo')->store('branding', 'public') : null;
        $logoChanged = $newLogo !== null || ($request->boolean('remove_app_logo') && $previousLogo !== '');

        try {
            $this->saveSettings($validated, $request, $newLogo, $logoChanged);
        } catch (Throwable $error) {
            if ($newLogo !== null) {
                Storage::disk('public')->delete($newLogo);
            }

            throw $error;
        }

        if ($logoChanged && $previousLogo !== '') {
            Storage::disk('public')->delete($previousLogo);
        }

        return $this->successResponse('System configuration saved.');
    }

    // Every write of one save, in one transaction.
    protected function saveSettings(array $validated, Request $request, ?string $newLogo, bool $logoChanged): void
    {
        DB::transaction(function () use ($validated, $request, $newLogo, $logoChanged) {
            if (array_key_exists('app_name', $validated)) {
                Setting::setAppName($validated['app_name']);
            }

            if (array_key_exists('theme_accent', $validated)) {
                Setting::setThemeAccent($validated['theme_accent']);
            }

            if ($logoChanged) {
                // A new file replaces it; otherwise "remove" went back to the built-in mark.
                Setting::setAppLogo($newLogo);
            }

            $billing = [
                'bill_run_day' => Setting::BILLING_RUN_DAY, 'bill_from_day' => Setting::BILLING_FROM_DAY, 'bill_to_day' => Setting::BILLING_TO_DAY,
                'bill_include_older' => Setting::BILLING_INCLUDE_OLDER,
                'incident_contest_days' => Setting::INCIDENT_CONTEST_DAYS,
                'trip_archive_days' => Setting::TRIP_ARCHIVE_DAYS,
                'incident_gl_account_id' => Setting::INCIDENT_GL_ACCOUNT,
                'adjustment_gl_account_id' => Setting::ADJUSTMENT_GL_ACCOUNT,
                'company_mode' => Setting::COMPANY_MODE,
                'internal_after_close' => Setting::INTERNAL_AFTER_CLOSE,
                'internal_pay_period' => Setting::INTERNAL_PAY_PERIOD,
                'internal_pay_weekday' => Setting::INTERNAL_PAY_WEEKDAY,
                'internal_pay_anchor' => Setting::INTERNAL_PAY_ANCHOR,
                'internal_pay_month_day' => Setting::INTERNAL_PAY_MONTH_DAY,
            ];

            foreach ($billing as $field => $key) {
                if (array_key_exists($field, $validated)) {
                    Setting::setBilling($key, trim((string) $validated[$field]));
                }
            }

            if ($request->has('email_notifications')) {
                Setting::setEmailNotifications($request->boolean('email_notifications'));
            }

            foreach (['maps_enabled' => Setting::MAPS_ENABLED, 'maps_public_tracking' => Setting::MAPS_PUBLIC_TRACKING, 'maps_routing' => Setting::MAPS_ROUTING] as $field => $key) {
                if ($request->has($field)) {
                    Setting::set($key, $request->boolean($field) ? '1' : '0');
                }
            }

            foreach (['maps_live' => Setting::MAPS_LIVE, 'maps_live_public' => Setting::MAPS_LIVE_PUBLIC, 'maps_arrived' => Setting::MAPS_ARRIVED, 'maps_started' => Setting::MAPS_STARTED] as $field => $key) {
                if ($request->has($field)) {
                    Setting::set($key, $request->boolean($field) ? '1' : '0');
                }
            }

            foreach (['maps_live_interval' => Setting::MAPS_LIVE_INTERVAL, 'maps_live_audience' => Setting::MAPS_LIVE_AUDIENCE, 'maps_live_keep_days' => Setting::MAPS_LIVE_KEEP_DAYS] as $field => $key) {
                if (array_key_exists($field, $validated)) {
                    Setting::set($key, (string) $validated[$field]);
                }
            }

            foreach (['maps_style' => Setting::MAPS_STYLE, 'maps_router' => Setting::MAPS_ROUTER, 'maps_center_lat' => Setting::MAPS_CENTER_LAT, 'maps_center_lng' => Setting::MAPS_CENTER_LNG] as $field => $key) {
                if (array_key_exists($field, $validated)) {
                    Setting::set($key, trim((string) $validated[$field]));
                }
            }

            $supportFields = ['support_content', 'support_email', 'support_phone', 'support_hours'];

            if (array_intersect($supportFields, array_keys($validated)) !== []) {
                $value = fn (string $key) => array_key_exists($key, $validated) ? (string) $validated[$key] : null;

                Setting::setSupport($value('support_content'), $value('support_email'), $value('support_phone'), $value('support_hours'));
            }

            foreach (array_keys(Setting::LEGAL_PAGES) as $page) {
                // 'privacy-policy' -> privacy_policy_content / privacy_policy_contact_email
                $field = str_replace('-', '_', $page);
                $content = $field . '_content';
                $email = $field . '_contact_email';

                if (array_key_exists($content, $validated) || array_key_exists($email, $validated)) {
                    Setting::setLegalPage(
                        $page,
                        array_key_exists($content, $validated) ? (string) $validated[$content] : null,
                        array_key_exists($email, $validated) ? (string) $validated[$email] : null,
                    );
                }
            }

            if ($request->has('notification_watchers')) {
                Setting::setNotificationWatchers($validated['notification_watchers'] ?? []);
            }

        });
    }
}
