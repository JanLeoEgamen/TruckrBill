# Architecture

**TruckrBill** runs a trucking process from delivery schedule to payment: Logistics uploads a schedule, truckers confirm, the depot dispatches and closes trips, the app bills every Wednesday, and the bill is approved, checked and paid. It is a new web app that does what the TruckrBill AppSheet app does (they do not sync; see [plan.md](plan.md)), built on the platform shell of the Cucina Ordering Management System: sign in (form, Google, email invites), users, roles and permissions, System Configuration, notifications, the audit trail, soft navigation and the themed UI.

## Stack

| Layer | Choice |
|---|---|
| Backend | PHP ^8.2, Laravel 12 (monolith, server-rendered) |
| Auth | Laravel Breeze (session) |
| Permissions | spatie/laravel-permission ^8 |
| Google sign-in | laravel/socialite ^5 (optional, needs `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET`) |
| Documents | dompdf/dompdf ^3 (billing statement PDF), phpoffice/phpspreadsheet (Excel); both need `composer install` on the server, and `gd` for the logo on the PDF |
| Tables | yajra/laravel-datatables-oracle (server feed) + datatables.net (browser) |
| Frontend | Blade, Alpine.js 3, Tailwind 3, Vite 6, axios |
| DB / cache / queue / session | SQLite for tests and quick local runs, MySQL / MariaDB when deployed; `file` driver for cache and sessions (no network trip), `database` for the queue |
| Maps | MapLibre GL JS (npm `maplibre-gl`, a lazy chunk of about 310 KB gzipped, loaded only on a page with a map) drawing an OpenStreetMap style, OpenFreeMap by default (no key; the address is a setting); Nominatim for `truckrbill:geocode` |
| Tests | PHPUnit 11 (`php artisan test`), SQLite in-memory; Playwright for browser behaviour |

## Request flow

```
Route (routes/web.php, group: auth + profile.complete)
  → Controller::middleware()  permission:<name>          (authorisation)
  → Controller action         $request->validate()       (validation)
  → Model static method       DB query builder           (data access)
  → View (Blade) | JSON {status,message} | DataTables JSON
```

## Key conventions (follow them — the codebase is consistent)

1. **Query-builder models.** `app/Models/*` expose `public static` methods (`getAll`, `findById`, `create…`, `update…`, `delete…`) over `DB::table()`. Eloquent is only kept where a package needs it (`User`, `Role`). Define table/column constants at the top of the model.
2. **IDs in routes are raw ints** (`{id}` + `whereNumber`); controllers cast with `(int) $id`.
3. **Responses** use `Controller::successResponse()` / `errorResponse()`; never invent another JSON shape. Validation errors stay Laravel-default 422.
4. **Authorisation lives in the controller's `middleware()`**, one `permission:` entry per action. **Handing out access** is also judged by `App\Support\AccessGuard`: nobody gives, changes or removes more than they have ([security.md](security.md#privilege-rules-appsupportaccessguard)). Any new write to users or roles must ask it.
5. **Soft deletes** (and `is_active` where a record can be switched off); reads filter `deleted_at IS NULL`.
6. **Business rules in the controller + model, not the view.**
7. **Money** (when a module has some) is `decimal(10,2)`; line prices are copied onto the line at the time.
8. **A controller that refuses with a redirect flashes an error** (`withErrors(...)`): the audit trail reads "redirected back with errors" as `failed`.
9. **Soft navigation.** Links and forms of a signed-in page do not reload the browser (a controller still answers a form with a redirect and a flash message): `resources/js/ui/soft-nav.js` swaps `#page-root` and starts / stops the page's script module (`pages/*.js`, `export default start`, named by `<x-page-module>`). Keep a signed-in view's page area free of `<script>` tags and keep page state inside `start()`; see [frontend.md](frontend.md).
10. **Comments explain *why*, in plain sentences**; the codebase uses `' . '` string concatenation with spaces (Pint's default would rewrite it — do **not** run `pint` over existing files).
11. **Nothing product-specific is typed in code:** the app's name and logo are settings (`Setting::appName()`, `<x-application-logo>`).

## Domain model (the shell)

- `User` has many roles (spatie); a user has `first_name` + `last_name` (no `name` column), an optional `google_id`, and `profile_completed_at` (null = a Google sign-up that must finish `/complete-profile`). Soft deleted users keep their row and email.
- `Role` ↔ `Permission` (many to many). `Role::PERMISSIONS` is the one list of permissions; *Super Admin* holds them all; *Customer* is the role every self-registered account gets (`User::giveCustomerRole()`), with `Role::CUSTOMER_PERMISSIONS` (empty until the product has something for end users; the name "Customer" is a placeholder). **Access rules:** `AccessGuard` (security.md).
- **Invitations** (`Invitation`, `UserController::invite`, `RegisteredUserController`): an email with a one-time link that registers that address with a chosen role. The role comes from the token in the link, never from the address; `AccessGuard` is asked when sending AND when the link is used; the input is named `invite_token` so the audit trail hides it; **"Continue with Google" works for an invite too** (`GoogleAuthController`: the token waits in the session, `Invitation::usable()` is asked again on return, the Google email must be the invited address); `SendInvitations` stays encrypted and `tries = 1`.
- **Settings** (`Setting`, table `settings`): one row per key with defaults in `Setting::DEFAULTS`, read from ONE cached array.
- **Navigation** (`App\Support\Navigation`, `OverviewController`): the sidebar's groups (Operations, Master Data, Access) and their pages, in ONE list with each page's route, icon, label, permission and a line of what it is for. `layouts/navigation.blade.php` draws the menu from it and `GET /overview/{group}` (the page behind a group's title) draws a card per page from it, both through `Navigation::for($user)` (only what that person may open). `App\Support\OverviewMetrics` gives the overview its stat cards and charts (a trucker account counts only its own company; one query per table, the charts reuse the counts, ONE query for all the Master Data lists; uncached on purpose). **A new page is one entry in `Navigation::all()`** (plus its `ABOUT` line, and a metric in `OverviewMetrics` if a number helps); Master Data lists come from `config/masterlists.php` by themselves.
- **Notifications** (`UserNotification`, `Notifier`): see below.
- **Audit trail** (`AuditLog`, `AuditTrail` middleware): see below.
- Today's events in `Notifier`: `user_registered` (staff only: the watchers hear that someone signed up, by form or Google), `role_changed` (the person is told their access changed), `password_reset_by_staff`.

## Domain model (trucking)

- **Master data** (`Masterlist`, one model + one controller for all the lists, described in `config/masterlists.php`, GL accounts included (truckers, tax codes and charges pick from them): a new field is an entry there plus a column): truckers, internal truckers, trucks, drivers, stores, rates, depots, truck types. *Truckers* and *Internal truckers* are two lists over one table (`split` on `fleet`), so trucks, drivers and trips keep one `trucker_id`. A trip keeps its own `truck_type_id`: price and show a trip from that, never from its truck.
- **My Drivers** (`MyDriverController`, model `Driver`): a trucker's own page over the same `drivers` rows as Master Data, always limited to `users.trucker_id` (writes go through `Masterlist`). The app makes the driver's code. A page about the account's own company is marked `company` in `Navigation::all()`, which hides its link from accounts with no company.
- **Rate history** (`RateHistory`; `history` on the rates list in `config/masterlists.php`): the Rates page lists one row per depot, truck type and place (`RateHistory::currentIds()`, applied in `Masterlist::listed()`; every date stays its own `rates` row, so pricing and the import are unchanged; *Download current rates* holds the same one row per place, `SheetImport::downloadIds()`). It keeps who added each rate (`rates.created_by`) and every change of its price (`rate_histories`). A new price is normally a new rate with a later start date, so the history of a rate is all the start dates of the same depot, truck type and place. **A new way of writing `rates.amount` must call `RateHistory::record()`.** The salary matrix has none.
- **Tax codes** (`TaxCode`, `TaxCodeController` extending `MasterlistController`, table `tax_codes`): the VAT and withholding codes of BOS, each with its rate. A trucker holds one of each; `Bill::generate` takes the rates from them and copies code, name and rate onto the bill. The page is a `standalone` entry of `config/masterlists.php` under the settings permissions.
- **Driver pass** (`DriverPass`, `DriverPassController` public, `DriverAccessController` for the trucker, tables `driver_links` and `driver_pins`): a driver is **not a `User`**. A company has ONE login link; the driver picks their name from the drivers that have a PIN and types it, and the phone keeps an encrypted cookie (`{driver, version, issued}`, 30 days) that is re-checked in one query on every request (`DriverPass::fromRequest`). A new PIN, *Turn off* or *Sign everyone out* raises `driver_pins.session_version` and so signs the phones out; five wrong PINs lock one driver for 15 minutes. The trucker looks after it all on My Drivers with `manage drivers` (no permission of its own). The driver's trips come from `Trip::forDriver` / `Trip::stopsOf` and the controller picks the fields (a trip row holds the rate). A trip belongs to a driver only through `trips.driver_id` (the truck's usual driver): see known-issues T15. Security rules: [security.md](security.md).
- **Store sync** (`StoreSync`, `StoreSyncController`): stores follow the company customer list of another database (the `items` connection, read only, the one Cucina syncs from). Matched by customer number; adds and updates, never removes, never overwrites a value with a blank.
- **Import from Excel** (`ExcelImport`, `MasterlistImportController`): a list gets it with `import` in `config/masterlists.php` (routes, button and window follow). A template (blank or what is there now) is filled in, checked, then saved all or nothing; nothing is ever deleted. **Price lists** (`SheetImport`: `RateImport`, `SalaryRateImport`) identify a record by everything but its money, places compared as trips are priced. **Record lists** (`ListImport`: truckers, internal truckers, trucks, drivers and crew) take their columns and rules from the list definition, match by code / plate, and an empty cell keeps what is there.
- **Trip** (`Trip`, `TripController`): one truck, one day, many stops. `ScheduleImport` turns the CSV into trips (`edit()` applies a person's fixes to the cached preview rows, copies of one stop together; `ScheduleController::storeTrip` builds the same rows for a trip added by hand, so both share the checks and the pricing); `RateFinder` prices a stop (depot + truck type, price in effect that day: city, else province, else the area's lowest), a trip takes its highest stop rate, no match is null and shown as "No rate".
- **Maps** (`App\Support\MapPins`, `config/maps.php`, settings `maps.*`, `resources/js/ui/map.js`): stores and depots carry a pin (`latitude`, `longitude`, `geo_source`; Master Data `pin` key draws a map in the form to drop it). `MapPins::forTrip` picks what a trip's map is told (the numbered stores, and the depot only where the viewer may see it); `MapPins::forWaiting` gives the Waiting stops page one pin per store (with its stop ids, so a press on the pin changes the list's own tick boxes: `pages/waiting-map.js` follows `waiting:pick` from `waiting-stops.js`); `<x-trip-map>` draws it on the trip page and, with *Map on the tracking link* on, on the tracking link (no depot). `Setting::maps()` is the one read of the switches, the style address and the centre, with the config as fallback. **Off means off**: with *Show maps* off no view prints a map and no browser asks a tile server. `php artisan truckrbill:geocode` fills the pins of stores from their addresses (see [api.md](api.md#maps--no-routes-of-their-own)). There is no live position: a truck's place is not tracked, and the depot marks results at the depot, so no delivery location is recorded either.
- **Tracking link** (`TripTrackingController`, `trips.share_token`): a public, read only page of one trip for whoever has the link (no sign in, no prices); what it prints and when it ends is in [security.md](security.md). It shows the statuses and delivery results the depot records; there is no GPS.
- **Stop files** (`StopDocument`, `StopDocumentController`): several documents per stop, added and removed in the background on the trip page (`manage trips` or `dispatch trips`), and read on the bill page.
- **Incident** (`Incident`, `IncidentController`): a problem reported on a trip (accident, breakdown, delay, damaged or missing goods), *Open* until Logistics writes what was done. It keeps its own truck and company, and tells the `resolve incidents` holders (and the company, when staff report it). It changes nothing on the trip. Its charges are `bill_charges` rows with an `incident_id`: on the trip's bill, or with no bill until `Bill::generate` takes them.
- **Bill** (`Bill`, `BillController`, `BillFlow`): one per trucker per run. `bills:generate` is scheduled daily at 06:00 and only passes on the run day set in System Configuration (default Wednesday); it bills the delivery days set there (default Thursday to Sunday before the run, `Bill::period()`), plus every older unbilled trip (a switch, on by default: Monday to Wednesday deliveries are billed the following Wednesday). **`BillFlow::STEPS` is the whole workflow**: each button, the status it moves from and to, and the permission. Routes are made from it, so a new step is one entry.
- **Our own trucks** (a trucker with `fleet` = *Internal*): the trip is *Confirmed* on upload, priced from `salary_rates` by `SalaryFinder`, and its `rate` is what its driver and helpers are paid (`CrewPay`: allowance, backload deduction, crew amount shared by the helpers). The setting *After a trip is closed* is copied onto the trip as `pay_mode` when it closes, so a later change never pays a trip twice: `summary` = **Crew Pay** page (`CrewPayReport`; its weekly, biweekly or monthly periods are `App\Support\PayPeriod`, a view over delivery dates, never stored on a trip), `bill` = the normal bill flow, `show` = neither. **A new query for trips to bill must use `Bill::billable()`.**
- State changes go through `Trip::change()` / `Bill::change()`: lock the row, re-check the status, then write. Refusals throw `RuleViolation`.
- People are told through `Notifier::work()` (one generic event with a recipient rule: a trucker company or a permission), called after the transaction.
- `BosExport` builds the 20 column BOS upload sheet; `Xlsx` reads and writes `.xlsx` without a library.
- `BillStatement` is a bill on paper: one `data()` feeds the print page and the PDF (`bills/statement.blade.php`, PDF made by dompdf) and the Excel file (PhpSpreadsheet). A new amount or line on a bill goes into it, or the paper disagrees with the screen.

## Adding a module

A module is written like the rest. In one change:

1. Migration(s) (never edit an applied one), model (static query builder), factory, seeder data if needed → [database.md](database.md).
2. Permissions in `Role::PERMISSIONS` (+ `PERMISSION_SECTIONS` for the Roles page layout), `PermissionSeeder` rerun, a data migration for existing databases, a row in security.md's catalogue.
3. Controller with a `middleware()` entry per action, routes inside the `['auth', 'profile.complete']` group of `routes/web.php`, → [api.md](api.md).
4. View(s), a page module in `resources/js/pages/` named by `<x-page-module>`, a sidebar group or link in `layouts/navigation.blade.php`, a guide entry in `config/guides.php` → [frontend.md](frontend.md).
5. If it has `{id}` pages: its route prefix in `config/audit.php` `subjects` and readable names in `actions`.
6. If it should tell people something: a `Notifier` constant + method + two texts (person / watcher) + a `NotificationTest` case.
7. If it has something to show on the dashboard: a widget (below).
8. If a deletion must not orphan records: a refusal in `UserController` / `ProfileController::destroy` (the Profile page already has the place for it).
9. Tests (a 403 for every action), `docs/changelog.md`, known-issues for what is left.

**A table that grows per row of trade** (orders, trips, bills) must be paged by the server, not loaded whole: use `App\Support\ServerTable` (it reads `draw` / `start` / `length` / `search` and a whitelisted sort, caps the length, limits the search to 6 words and escapes `LIKE` wildcards) with a `staffPage()` in the model, `->filter(fn () => null)->order(fn () => null)` and `setTotalRecords` / `setFilteredRecords` on yajra, and a `serverSide: true` DataTable in the page module. A request without `draw` returns everything (scripts, tests). The shell's own tables (users, roles) are client side on purpose.

## Notifications

In-app notifications (a bell with an unread badge and a **Notifications** page), written by `App\Support\Notifier` into `user_notifications` (`UserNotification` model, query builder). Call **one** method **after** the event has been saved and its transaction has committed — never inside the transaction:

| Event | Called from | The person | Watchers |
|---|---|---|---|
| `userRegistered` | `RegisteredUserController::store`, `GoogleAuthController::callback` (a new account) | — | "Jane signed up" |
| `roleChanged` | `UserController::update` (roles differ) | "Your access was updated" | copy, in staff words |
| `passwordResetByStaff` | `UserController::update` (a password was set) | "Your password was changed" | copy |

**Watchers** are the users picked in System Configuration → Notifications (`Setting::notificationWatchers()`): they get a copy of every event, except the one they caused themselves, and the staff-only events. A person who is also a watcher gets one notification, in their own words.

**Queued, so a rush cannot hurt:** the request only pushes a small job (`App\Jobs\DeliverNotification`, one row in `jobs`) on the `notifications` queue (`config/notifications.php`, env `NOTIFICATIONS_QUEUE`) with `Bus::dispatch()` **inside `rescue()`** (never `Job::dispatch()`: its `PendingDispatch` only fires in its destructor, after `rescue()` has returned, and a push failure would escape into the request), so a customer never waits and a notification that cannot even be queued never fails the change. A **queue worker does the rest**: 3 tries with 5 s / 30 s backoff, a `failed()` log line when it gives up, failed jobs pruned after a week (`queue:prune-failed`). **Retry-safe:** the ONE bulk insert (`UserNotification::insertMany`) is a single statement and comes after everything that can fail. Do not add a per-recipient query or a per-recipient job. A **running queue worker keeps the old code**: after changing a job, `Notifier` or a text, run `php artisan queue:restart` (a hand-started `queue:work` then EXITS and must be started again; `composer dev` uses `queue:listen`, which reloads code per job).

**Plain AJAX, no websocket:** the bell polls `GET /notifications/feed?after=N` about every second (a count + an indexed range read, paused while the tab is hidden); opening it lists the latest 6. Reverb / websockets were tried and removed on purpose: one less long-running process. Read rows are pruned daily by `notifications:prune`.


**Email copy (optional, default off):** `Notifier::email()` pushes ONE `App\Jobs\SendNotificationEmails` (`tries = 1`: a retry would email everyone twice) after the bell rows, inside `rescue()`; the worker sends a `NotificationMail` (markdown view `emails/notification`) to each person. The mail server comes from `.env` (`MAIL_*`; the default `log` mailer only writes to the log). It is built from the rows `mailRow()` produces, so a new event gets email for free.

**How every email looks:** the CSS is `resources/views/mail/truckrbill.blade.php` (`mail.markdown.theme`; a Blade view so it prints the saved theme's colours), the frame is `resources/views/vendor/mail` (band with logo and name, label, footer; the reset password view is `vendor/notifications/email.blade.php`). The logo is **attached to the email** (`$message->embed`, passed as `:mailer-message`), not linked, and the built-in mark uses `public/images/logo-email.png` because mail clients do not draw SVG (redraw it when `logo.svg` changes). The sender name is the app's name (a `MessageSending` listener in `AppServiceProvider`); the address is `MAIL_FROM_ADDRESS`. Run `php artisan view:clear` after editing a mail view: Laravel can keep serving the old plain-text part.

**Running it (one long-lived process besides the web server):** `php artisan queue:work --queue=notifications,default --tries=3 --max-time=3600` under Supervisor / systemd, restarted on every deploy (`php artisan queue:restart`), plus the scheduler cron. `composer dev` starts the worker locally. Without the worker nobody is notified (the change still works; jobs wait in `jobs`; check `failed_jobs` first when "I got no notification"). **Never run production with `QUEUE_CONNECTION=sync`**: the request then delivers every notification and email itself. On cPanel / shared hosting keep `database` and run the worker from cron every minute: `* * * * * cd /home/USER/app && php artisan queue:work --queue=notifications,default --tries=3 --stop-when-empty --max-time=55`.

## Dashboard widgets

The dashboard is built from **widgets**, each behind its own permission, listed in **`config/dashboard.php`** (one entry per graph, list or number card: `permission`, optional `requires`, `row` / `label` for the Roles page, `view`, `data` = a `[class, method]` callable; no closures, `config:cache` cannot store them). **There are nine** (classes under `Dashboard\`): `Today` (today's deliveries, or the next day with some), `WorkQueue` (counts of the trips and bills this person has to act on), `Reminders` (no trips tomorrow, trips without a rate, stops without a truck), `TripCalendar` (a month of trips per day), `Money` (not yet paid, paid this month, delivered this month), `BillPipeline` (unfinished bills by stage and the oldest wait; `Money` reuses its rows), `WeeklyTrend` (closed trips and cost per week, 8 weeks), `DeliverySuccess` (stops served against backloads, same weeks) and `TruckerComparison` (per company: trips, cost, backloads, and declines from `trip_declines`; same weeks). `DashboardController` passes `App\Support\Dashboard::widgetsFor($user)` to the view: **only the widgets the user may see, and only their data is read**, so `@can` in the view is presentation and this class is the gate. A data method returns `null` for "nothing to show" and the widget is left out. **Adding a widget:** registry entry → permission in `Role::PERMISSIONS` (a new `row` also in `Role::PERMISSION_SECTIONS`) → data method (a class under `App\Support\Dashboard\`) → partial in `resources/views/dashboard/widgets/` (the first two, `today` and `work-queue`, share the top row of `dashboard.blade.php`; any other stacks under them) → tests both ways → security.md. A personal widget takes the user it is given, never an id from a request. Add a permission only together with its widget. Queries a widget shares should be read once through `App\Support\Memo` (read-only passes only) and cached with `TableCache` with **no clock inside** (filter by time after the cache). Date SQL that differs between SQLite and MySQL goes in `App\Support\Sql`.

## Audit trail

Every person's activity is written to `audit_logs` (`AuditLog` model, query builder, append only) by **one middleware, not by calls in controllers**: `App\Http\Middleware\AuditTrail` is in the `web` group, so a new route is covered the moment it exists. `handle()` notes who is acting and, for a route whose prefix is in `config/audit.php` `subjects`, the record as it was (label + values); `terminate()` runs after the response and writes the entry with the final status and the record's after-state diff. Sign in / out / failed sign in / lockout / registration / password reset come from Laravel's auth events (`App\Listeners\AuditAuthEvents`, subscribed in `AppServiceProvider`). The logic is in `App\Support\Audit`. Both entry points are inside `rescue()`: **an audit failure is logged and never reaches the request**. Viewing is `AuditLogController` (list, one entry, CSV; `view audit-logs`), retention is `audit:prune` (daily, `AUDIT_RETENTION_DAYS`). Rules, privacy and what is never stored: [security.md](security.md#audit-trail). A new action needs no audit code; a new state change that should read well adds a line to `config/audit.php` `actions`, and a new `{id}` resource adds its prefix to `subjects`.

## Help and Support page, legal pages

**Installable app (PWA):** `GET /manifest.webmanifest` and `GET /offline` (`PwaController`, public) plus `public/sw.js` (a plain file at the root) and `resources/js/ui/pwa.js` make the app installable and give it an offline page. The manifest is built from the settings (app name, theme accent, logo) like the rest of the branding; the worker keeps only `/offline` and the hashed `/build/*` files and never a page of the app (security.md). Details: [frontend.md](frontend.md#installable-app-pwa).

`GET /support` (`SupportController`, no login, no form: visitors who cannot sign in need it most) is configured in **System Configuration → Public pages**: `support.email`, `support.phone`, `support.hours` (each shown only when set) and `support.content`, a Markdown FAQ that defaults to the built-in `resources/support/default.md`. Support is deliberately **not** a ticket system: people are sent to the owner's own email / phone. `GET /privacy-policy` and `GET /terms-of-service` (one `LegalPageController::show()`, route default `page`; pages are listed in `Setting::LEGAL_PAGES`) show an admin-written Markdown text, else the built-in `resources/legal/<page>.md` (`{app_name}` becomes the app's name). All Markdown goes through `App\Support\SafeMarkdown` (raw HTML escaped, unsafe links dropped) and the shell is `<x-public-page>`. The form's text boxes are prefilled with the built-in text, and `Setting::setLegalPage()` stores "equal to built-in" as empty and writes only changed values ("Last updated" is the rows' `updated_at`). **The built-in FAQ and legal texts are written for the shell: update them when the product starts collecting something new, or a menu label / flow they quote changes.** A third public page = a `LEGAL_PAGES` entry + defaults + a title in `LegalPageController::TITLES` + a route + a card include.

## Performance: queries are the cost

When the database is on another machine, **each query is a network round trip** (measured with a remote MySQL: ~350 ms; PHP itself is under 5 ms), so an endpoint's time is its number of queries. `php scripts/profile-endpoints.php` times every GET endpoint in-process and prints ms, query count and ms in queries (`--only=users --sql` lists the SQL). What keeps requests cheap:

- **Sessions and cache are files** (`SESSION_DRIVER=file`, `CACHE_STORE=file`), not tables.
- **`Setting` reads one cached array** (`Setting::all()`, key `settings.all`) instead of a query per key; `Setting::set()` forgets it after commit. Never `DB::table('settings')` for a read.
- **The bell poll (`UserNotification::state()`) is cached per person** (60 s at most) and forgotten by `insertMany` / `markRead` / `markAllRead`: any new write to `user_notifications` must `Cache::forget('notifications.state.' . $id)`.
- **`DB_PERSISTENT=true`** keeps the MySQL connection between web requests of a PHP worker (`AppServiceProvider::sendConnectionSetupOnce()` sends the charset / strict mode once). Leave it off behind a connection pooler.
- **The signed-in user is cached** (`App\Auth\CachedUserProvider` + `App\Support\AuthCache`, `AUTH_CACHE_TTL`, 300 s, 0 = off): identifying the person and the `permission:` middleware cost **no query**. Never served stale (see next point).
- **Cached reads are dropped by the write, not by you** (`App\Support\TableCache`, `AuthCache`): ONE listener (`TableCache::watch`, `AppServiceProvider`) notes every table any non-SELECT statement writes and gives it a new version before the next cached read (and again at commit / request end / job end), so master data and the signed-in user are never stale after a normal write. **When you add a cached read:** use `TableCache::remember([tables], 'key', fn)`; it must not depend on `now()`, the auth user or a request value; name EVERY table it reads, joins included, plus tables a foreign-key CASCADE writes (the listener cannot see a cascade); never build the key from text a user types (cache-file spam). **Never do cache (or any database) work inside a `DB::listen` callback**: with `CACHE_STORE=database` it replaced `lastInsertId` and `migrate:fresh --seed` died with a foreign key error. In production with several app servers set `AUTH_CACHE_TTL=0` and use a shared cache (Redis).
- **No per-row queries in a loop:** read the existing rows ONCE (`whereIn` + `keyBy`), `insert()` new ones as ONE array, wrap a whole save in `DB::transaction`, and validate a posted id list with one `exists` rule over the array, not `'ids.*' => 'exists:...'` (one query per element).
- **Speed traps a big database shows** (and small samples and the tests hide): never `column IN (subquery)` on a computed value; group on ids first and join names to the result; check new grouped queries on a **throwaway** MariaDB (`ONLY_FULL_GROUP_BY`).
- **The web server compresses and caches** (`public/.htaccess`, Apache; each rule inside an `<IfModule>`): text responses through `mod_deflate`, `/build/*` with a one-year `immutable` cache header. On nginx put the same in the server block.
- **Finding out why a request is slow on a server** (`SERVER_TIMING=true`, `App\Http\Middleware\ServerTiming`, off by default): people who can `view audit-logs` get a `Server-Timing` header (boot, total, db + query count, how PHP runs: `fpm-fcgi` is PHP-FPM; and whether OPcache is on for the website). "Waiting for server response" minus `total` is time before PHP started: that gap is the host. Under PHP-FPM the browser is released before after-response work; on cPanel switch the domain to PHP-FPM.
- **`php artisan perf:check`** (run it on the server) times a database SELECT, an INSERT with its own commit, the same inserts in one transaction, a cache write / read and a file write, and prints the PHP / cache / session / queue settings and whether config + routes are cached and OPcache is loaded. It uses a scratch table of its own and touches no app table.
- **In production** run `php artisan optimize` on every deploy with `APP_DEBUG=false`; `public/hot` (the Vite dev server) makes every page slow: delete it and `npm run build`. **On Windows, PHP without OPcache makes every local request 300 ms+** (`php -m` must list `Zend OPcache`).

## Directory map

```
app/Http/Controllers/   Users, Roles, Settings, Audit logs, Notifications, Invitations, Dashboard, Profile, public pages, Auth/ + Controller.php (shared badges/responses)
app/Models/             query-builder models (User, Role as Eloquent for the package) + Setting, UserNotification, AuditLog, Invitation
app/Support/            AccessGuard (nobody hands out more access than they have), Notifier (who is told what), Audit (the audit trail's logic), SafeMarkdown, Theme (the colour theme as CSS variables), Dashboard (which widgets a user gets), ServerTable, TableCache / AuthCache / Memo (cached reads), Sql (per-driver date SQL), Navigation (the sidebar's groups and pages)
app/Auth/               CachedUserProvider
app/Console/Commands/   bills:generate, truckrbill:import, notifications:prune, audit:prune, perf:check
app/Http/Middleware/    AuditTrail (every request), EnsureProfileIsComplete, ServerTiming        app/Listeners/  AuditAuthEvents
app/Jobs/               DeliverNotification, SendNotificationEmails, SendInvitations (queued)   app/Mail/  NotificationMail, InvitationMail
config/                 seed.php (the owner account), themes.php (colour themes), dashboard.php (widget registry), audit.php, notifications.php, guides.php (page guides)
database/migrations/    schema (eight baseline files)   database/seeders/   PermissionSeeder, UserSeeder   database/factories/  UserFactory
resources/js/pages/     one module per page (default export `start`): audit-logs, roles, settings, users
resources/js/ui/        shared UI, incl. soft-nav.js (page swap)
resources/views/        Blade   resources/legal/  built-in legal texts   resources/support/  built-in FAQ
routes/web.php          all app routes    routes/auth.php    Breeze routes    routes/console.php  the schedule
tests/Feature/          feature tests     tests/TestCase.php helpers superAdmin() / userWith()
tests/Browser/          Playwright browser tests on a throwaway database (npm run test:browser)
docs/                   project docs      scripts/harness.php docs-drift + test harness   scripts/profile-endpoints.php ms + queries per endpoint
```

## Related docs

[api.md](api.md) · [database.md](database.md) · [security.md](security.md) · [frontend.md](frontend.md) · [testing.md](testing.md) · [harness.md](harness.md) · [known-issues.md](known-issues.md)
