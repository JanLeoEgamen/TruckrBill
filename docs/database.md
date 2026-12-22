# Database

SQLite by default for tests (in-memory) and quick local runs; MySQL / MariaDB when the app is deployed (`.env` `DB_CONNECTION`). The schema is portable (the code avoids SQLite-only SQL; date SQL that differs per driver goes in `App\Support\Sql`).
Source of truth: `database/migrations/`. `scripts/harness.php` fails if a created table is missing here (write each as `` `table` ``).

## Conventions

- Primary keys: `id` by default; a domain table may use a descriptive name (`invitations.invitation_id`). Pick one style per module and keep it.
- A table people can remove has `deleted_at` (soft delete) and, where it makes sense, `is_active` (bool) + timestamps. Always filter `whereNull('deleted_at')`.
- Models are thin: reads/writes are **static query-builder methods** (`User::getAll()`, `Setting::set()`), returning `stdClass`/arrays, not Eloquent chains. Eloquent stays only for `User` and `Role` (packages need it).
- **Never `$table->timestamp('x')` NOT NULL without a default**: MariaDB < 10.10 (XAMPP) silently adds `ON UPDATE CURRENT_TIMESTAMP`. Use `dateTime()`. The tests run on SQLite and cannot show it (nor `ONLY_FULL_GROUP_BY`): check new grouped queries and migrations on a **throwaway** MariaDB / MySQL database, never `php artisan test` against one.
- Never edit an applied migration; add a new one with a later date prefix. The starting schema was written as eight baseline files (`0001_01_01_000000` … `000007`); a database created from an older copy of the template needs `migrate:fresh`.
- `2026_12_11_000004_add_dashboard_permissions` is data only: on an existing database it gives the three new dashboard permissions to every role that already has `view work-queue`.
- `2026_12_11_000005_add_money_dashboard_permissions` is data only: it gives `view dashboard-money` and `view dashboard-pipeline` to every role that already has `approve-final bills`.
- `2026_12_11_000006_add_trend_dashboard_permissions` is data only: the same for `view dashboard-trend` and `view dashboard-delivery`.
- `2026_12_11_000008_add_trucker_dashboard_permission` is data only: the same for `view dashboard-truckers`.
- `2026_12_18_000004_add_trucker_to_invitations` adds `invitations.trucker_id` (nullable): an invite sent from a trucker's Accounts page carries the company.
- `2026_12_22_000012_create_trucker_user_table` creates `trucker_user` (an account can sign in for several companies, a company has many accounts) and copies every existing `users.trucker_id` into it. `users.trucker_id` stays and now means the ACTIVE company: the one every page is scoped to.
- `2026_12_14_000012_add_crew_pay_permission` is data only: it gives `view crew-pay` to every role that has `upload trips`, `approve-final bills` or `process bills`.
- `2026_12_16_000002_add_trip_share_token` adds `trips.share_token`; `2026_12_16_000003_add_share_trips_permission` is data only: it gives `share trips` to every role that has `manage trips` or `upload trips`.
- `2026_12_17_000001_add_manage_drivers_permission` is data only: it gives `manage drivers` to every role that has `confirm trips`.
- `2026_12_18_000001_create_driver_pass_tables` creates `driver_links` and `driver_pins` (the driver pass). No data migration: it reuses `manage drivers`, so a trucker already has what it needs.
- `2026_12_22_000001_add_pin_encrypted_to_driver_pins` adds the nullable `pin_encrypted` column (a PIN already given has no copy until it is set again).
- `2026_12_21_000001_add_trip_start_record` adds `started_at`, `started_latitude`, `started_longitude` to `trips` (the driver's *Start trip* button; only written while `maps.started` is on).
- `2026_12_18_000003_create_live_position_tables` creates `trip_positions` and adds `arrived_at`, `arrived_latitude`, `arrived_longitude` to `trip_stops` (live position and *I arrived*). Settings: `maps.live`, `maps.live_interval`, `maps.live_audience`, `maps.live_public`, `maps.live_keep_days`, `maps.arrived` (no migration: defaults in `Setting::DEFAULTS`, all off).
- Money (when a module has some) is `decimal(10,2)`; copy a price onto the line that uses it.

## Tables

### Auth & permissions
| Table | Notes |
|---|---|
| `users` | `id`, `first_name`, `last_name` (default `''`; there is **no `name` column**: read the `$user->name` accessor, and `User::fullNameSql($alias)` in query builder selects), `email` (unique, **soft deleted rows included**: Google sign-in must look with `withTrashed()`), `google_id?` (unique; Google's stable `sub`), `email_verified_at?`, `profile_completed_at?` (null = a Google sign-up that has not finished `/complete-profile`), `password`, `remember_token`, timestamps, `deleted_at`. |
| `password_reset_tokens`, `sessions` | Created with `users`. Sessions are **files** by default (`SESSION_DRIVER=file`); the table exists for `SESSION_DRIVER=database`. |
| `invitations` | Pending email invites (`Invitation` model): `invitation_id`, `email` (unique), `token_hash` (SHA-256, unique: reading the table gives no usable link), `role_id` → roles (cascade), `trucker_id` → truckers (nullable, cascade: the company an invite from a trucker's Accounts page signs the new account into), `invited_by` → users (cascade), `expires_at`. **No soft delete, no timestamps**: a used or cancelled invite is deleted. |
| `trucker_user` | The trucking companies an account may sign in for (`TruckerUser` model): `id`, `user_id` (cascade), `trucker_id` (cascade), `created_at`, unique (`user_id`, `trucker_id`). **`users.trucker_id` is the active one and must be null or one of these**: write it only through `TruckerUser::link` / `unlink` / `switch`. "The accounts of a company" is `TruckerUser::ids()` (the list plus anyone who has it active). |
| `permissions`, `roles`, `model_has_permissions`, `model_has_roles`, `role_has_permissions` | Spatie. Role/permission rows are written via the query builder; the `PermissionRegistrar` cache must be forgotten after direct writes (`User::giveCustomerRole()` and the Role model do). |

### Infrastructure
| Table | Notes |
|---|---|
| `cache`, `cache_locks` | Used only when `CACHE_STORE=database` (default is `file`). |
| `jobs`, `job_batches`, `failed_jobs` | The queue (`QUEUE_CONNECTION=database`): notifications, emails, invitations. `failed_jobs` is the first place to look for "I got no notification"; failed rows are pruned after a week. |

### Trucking
Money is `decimal(10,2)`. Master data is soft deleted.

| Table | Columns / notes |
|---|---|
| `depots` | `name` (unique), `profit_center` (the BOS cost center), `latitude?` / `longitude?` (`decimal(10,7)`, the map pin; placed by hand on Master Data), `geo_source?` (`manual` when a pin is set). |
| `truckers` | The trucking companies: `code` (unique; starts the bill number), `company_name`, `address`, `bos_code`, `vat_code_id?`, `wtax_code_id?` (both → `tax_codes`; without both the billing run skips the trucker), `gl_account_id?` (→ `gl_accounts`), `contact_name`, `contact_email`, `fleet?` (`Internal` = our own trucks, listed under *Internal truckers*; null or `Outside` = a company that bills us, listed under *Truckers*). |
| `salary_rates` | Driver and crew pay of our own trucks, per trip: `depot_id`, `truck_type_id`, `destination` (matched with the store's name, city, province, then area: `App\Support\SalaryFinder`), `driver_pay`, `crew_pay`, `effective_date`; soft deleted. |
| `tax_codes` | `type` (`VAT` / `Withholding`), `code` (unique), `description`, `rate`, `gl_account_id?` (→ `gl_accounts`), `vat_relief?`, `vat_relief_category?`; soft deleted. The migration that creates it loads the 5 BOS input tax codes and the 29 withholding codes, links truckers from their old typed codes and drops those columns (it stops first, changing nothing, if a trucker holds a code that is not in the list). |
| `drivers` | Drivers and helpers: `code` (unique), `trucker_id`, `name`, `role`, `mobile`, `email`. |
| `truck_types` | `name` (unique, upper case); soft deleted. The migration that creates it loads L300, ELF, CLOSE VAN and SEMI-CLOSED plus any other type trucks or rates held, moves them to `truck_type_id` and gives each existing trip its truck's type. |
| `trucks` | `plate_number` (unique), `trucker_id`, `truck_type_id`, `capacity_pcs`, `capacity_box`, `driver_id`. |
| `stores` | `code` (unique; the `store_code` of a schedule file), `name`, `address`, `city`, `province`, `location`, `sale_type`, `latitude?` / `longitude?` (`decimal(10,7)`, the map pin), `geo_source?` (`address` and `city` are from `truckrbill:geocode` — `city` is only the middle of the town, drawn as approximate —, `manual` is a person's and the geocoder never changes it; null = no pin), `geo_tried_at?` (the geocoder looked and found nothing: it does not ask again without `--retry`). |
| `rates` | `depot_id`, `truck_type_id`, `location`, `province`, `city?` (null = whole province), `amount`, `effective_date`. Which one applies: `App\Support\RateFinder`. `created_by?` → users (null on delete): who added it (drawer or Excel import; null for `truckrbill:import` and older rows). |
| `rate_histories` | One row per **change** of a rate's price (not on create): `rate_id` (cascade), `old_amount`, `new_amount`, `changed_by?` → users (null on delete; null from `truckrbill:import`), `changed_at`. Append only; written by `RateHistory::record()` (edit drawer, Excel import, `truckrbill:import`). Changes before migration `2026_12_16_000001` are unknown. |
| `trips` | One truck on one day: `delivery_date`, `depot_id`, `truck_id`, `truck_type_id` (**copied** from the truck when the trip is uploaded or reassigned: it prices the trip and does not follow a later change of the truck), `trucker_id`, `share_token?` (unique, 40 characters: the tracking link; null = not shared), `driver_id`, `helper`, `call_time`, `trip_number`, `total_boxes`, `total_pcs`, `rate?` (null = no rate found), `rate_locked` (typed by a person: repricing leaves it), `requested_rate`, `status` (`pending`, `rate_requested`, `confirmed`, `declined`, `dispatched`, `closed`, `cancelled`), `reason`, `signature_path`, who / when for confirm, dispatch and close, `bill_id?`. Our own trucks: `is_internal` (copied from the trucker), `driver_pay?` / `crew_pay?` (matrix amounts, or typed: `rate_locked`), `pay_mode?` (`summary` / `bill` / `show`, copied from the setting at closing). `rate` of an internal trip = what is paid (`App\Support\CrewPay`). |
| `trip_stops` | `trip_id?` (null = waiting for a truck), `store_id`, `depot_id`, `delivery_date`, `rate`, `result` (null, `served`, `backload`), `remarks`. `arrived_at?`, `arrived_latitude?`, `arrived_longitude?` (the driver pressed *I arrived*; the place only when the phone gave one; shown only while *I arrived button* is on). |
| `trip_stop_documents` | Files of a stop: `trip_stop_id` (cascade), `path` (private disk, `stop-documents/`), `name` (the original file name), `uploaded_by?`. They stay with the stop when it moves to another trip; a backload's waiting copy starts with none. |
| `trip_positions` | Where a truck was while its trip was on the road, as the driver's phone reported it (live position): `trip_id` (cascade), `driver_id?` (no foreign key: a removed driver must not erase the trail), `latitude`, `longitude` (decimal 10,7), `accuracy?` (metres), `recorded_at`; indexed on `(trip_id, recorded_at)` and `recorded_at`. Personal data: kept for `maps.live_keep_days` (default 7; `0` = only the latest point of a trip), deleted nightly by `positions:prune`. |
| `schedule_drafts` | A checked schedule file kept for later (**Save as draft**): `user_id` (cascade; each draft is its owner's only), `name` (the file name), `rows` (JSON of the rows `ScheduleImport::read` made, not the check result: it is run again on opening), `row_count`. Deleted by its owner, or used up when submitted. At most 20 per user (`ScheduleDraft::MAX_PER_USER`). |
| `driver_links` | A company's one **driver login link** (`DriverPass`): `trucker_id` (unique, cascade), `token` (40 characters, unique; **the secret**, kept as is so the trucker can copy it again). No row = the link is off; *New link* overwrites the token. Kept apart from `truckers` so no Master Data list, export or audit diff can carry it. |
| `driver_pins` | A driver's sign in, one row per driver who ever had a PIN: `driver_id` (unique, cascade), `pin_hash` (`Hash::make`; **null = access off**), `pin_encrypted` (`Crypt::encryptString` copy so *Show PIN* can read it again; null for a PIN given before 2026-12-22 and when access is off), `session_version` (goes up on every new PIN, turn off or sign out, so old phones stop matching; never reset), `failed_tries` (wrong PINs in a row, back to 0 on a right one or a lock), `locked_until`, `last_sign_in_at`. Kept apart from `drivers` so Master Data never holds a hash. Only a driver of role *Driver* can sign in. |
| `trip_declines` | Who declined which trip, append only: `trip_id` (cascade), `trucker_id` (cascade), `reason?`, `created_at`. Reassigning a trip wipes the decline from the trip itself, so the dashboard counts them here. The migration copies in the trips that are declined at that moment. |
| `incidents` | A problem on a trip: `trip_id` (cascade), `truck_id` and `trucker_id` (**copied** from the trip when reported), `store_id?`, `gl_account_id?` (picked on the report; *Add charge* starts with it), `type` (`Incident::TYPES`), `happened_at`, `location?`, `description`, `photos?` (JSON list of paths), `status` (`open`, `resolved`), `reported_by?`, `resolved_by?`, `resolved_at?`, `resolution?`. |
| `bills` | `number` (unique: trucker code + 6 digits), `trucker_id`, `period_start` / `period_end`, `status` (`App\Support\BillFlow::STATUSES`), `is_vat`, `vat_code`, `vat_code_name`, `vat_rate`, `wtax_code`, `wtax_name`, `wtax_rate` (**copied** from the trucker's tax codes when the bill is made; the BOS export reads these), `subtotal`, `vat_amount`, `total`, `wtax_amount`, `charges_amount` (sum of `bill_charges`, inside `total`), `adjustment_amount`, `adjustment_remarks`, `si_number`, `si_files` (JSON list of the invoice's file paths on the private disk), `rfp_number`, `reason`. |
| `gl_accounts` | The accounts truckers, tax codes and charges pick from: `account_number?` (unique; the *GL Account* of a BOS line; null only for one made before numbers existed), `name`; soft deleted. A charge copies the name into `description` and the number into `gl_account`. The migration `number_gl_accounts` turns the numbers typed on truckers and tax codes into accounts (14100010 is named *Input VAT*), links them and drops the typed columns. |
| `bill_charges` | Charges typed onto a bill or an incident report: `bill_id?` (cascade; null = from an incident, not on a bill yet), `incident_id?` (cascade), `user_id?` (who added / proposed it), `approval` (`proposed`, `approved`, `rejected`; **default `approved`**, so ordinary bill charges and every charge from before approval existed count as approved; a charge from an incident is written `proposed`), `approved_by?`, `approved_at?` (who decided, also for a rejection), `reject_reason?` (≤ 500; a contest that was accepted writes it too), `apply_after?` (the company may contest until then and no bill takes the charge before; null = no wait), `description` (≤ 150), `amount` (below zero = a deduction), `remarks?` (≤ 255), `gl_account?` (the account number), `description` and `gl_account` of a new charge are **copied** from `gl_accounts`, `created_at`. Removing one deletes the row; `bill_events` keeps what was on a bill. |
| `bill_events` | The history of a bill: `bill_id` (cascade), `user_id?` (null = the app), `action`, `status`, `remarks`, `created_at`. |

`users.trucker_id?` says which company an account signs in for.

### Settings, notifications, audit
| Table | Columns / notes |
|---|---|
| `incident_contests` | The company's dispute of the charges of an incident report: `incident_id` (**unique**: one contest each; cascade), `filed_by?`, `reason` (≤ 1000), `photos?` (JSON list of paths, private disk), `status` (`open`, `accepted`, `denied`), `decided_by?`, `decided_at?`, `decision_note?` (≤ 1000), timestamps. |
| `settings` | System configuration, one row per key: `key` (primary), `value?` (text), timestamps. `trucker.company_mode` (`switch` default / `combined`): how an account of several companies sees them. **No soft delete**: a setting is replaced, and an unsaved key falls back to `Setting::DEFAULTS`. Read through `Setting::get()` (ONE cached array, never `DB::table('settings')` for a read). Keys: `app.name` (default *TruckrBill*), `app.logo` (path on the `public` disk, empty = built-in mark), `internal.pay_period` (`weekly`; else `biweekly`, `monthly`), `internal.pay_weekday` (`1`), `internal.pay_anchor` (`2026-01-05`, a date a two-week period starts on), `internal.pay_month_day` (`1`, at most 28), `theme.accent` (default `emerald`; a key of `config/themes.php`), `billing.run_day` (`3` = Wednesday), `billing.from_day` (`4` = Thursday) and `billing.to_day` (`7` = Sunday) as ISO weekdays, `internal.after_close` (`summary` default / `bill` / `show`), `billing.include_older` (`1` = the weekly run also takes older unbilled trips, so Monday to Wednesday deliveries are billed the following Wednesday; `0` = only the delivery days), `notifications.watchers` (JSON list of user ids), `notifications.email_enabled` (`0` / `1`, default `0`), `support.content` / `support.email` / `support.phone` / `support.hours`, `privacy_policy.content` / `privacy_policy.contact_email`, `terms_of_service.content` / `terms_of_service.contact_email` (empty content = the built-in text). A module adds its keys to `Setting::DEFAULTS`. |
| `user_notifications` | In-app notifications, one row per person told (`UserNotification`; **not** Laravel's own `notifications` table): `id`, `user_id` → users (cascade), `type` (≤ 40: `user_registered`, `role_changed`, `password_reset_by_staff`, …), `title` (160), `body?` (500), `url?` (255, a local path), `record_id?`, `read_at?`, `created_at`. Indexes serve the bell's poll (`user_id, read_at, id`) and the list (`user_id, id`); `created_at` serves the daily prune. Every write must `Cache::forget('notifications.state.' . $id)`. |
| `audit_logs` | The audit trail, one row per thing a person did (`AuditLog`, append only): `id`, `user_id?` + `user_name?` (160) + `user_email?` (191) (**copies**, so the row reads right after the account is deleted; no foreign key), `event` (`auth` / `action` / `view` / `system`), `action` (route name or `METHOD path`), `description` (255, the readable sentence), `subject_type?` / `subject_id?` / `subject_label?` (the record, label copied before the request ran), `method?`, `path?`, `outcome` (`success` / `failed` / `denied` / `error`), `status?` (HTTP), `message?`, `changes?` (JSON `{field: [before, after]}`), `input?` (JSON, secrets `[hidden]`), `ip?`, `user_agent?`, `created_at`. Indexes: user, subject, created_at, event, outcome (each with `id` where it helps sorting). |

## Relationships (summary)

```
users *─* roles *─* permissions         (spatie pivots)
users 1─* user_notifications            (cascade)
users 1─* invitations (invited_by)      invitations *─1 roles
audit_logs → users                      (no foreign key: copies of name / email)
truckers 1─* trucks, drivers, trips, bills, users      truckers 1─1 driver_links      drivers 1─1 driver_pins
truck_types 1─* trucks, rates, trips   depots 1─* rates, trips        trips 1─* trip_stops *─1 stores
trip_stops 1─* trip_stop_documents
trips 1─* trip_declines *─1 truckers
trips 1─* incidents *─1 trucks, truckers, stores
incidents 1─* bill_charges      incidents 1─1 incident_contests
depots, truck_types 1─* salary_rates
rates 1─* rate_histories
bills 1─* trips, bill_events
```

## Seeding

`php artisan migrate:fresh --seed` (or `db:seed`) runs `DatabaseSeeder`: `PermissionSeeder` (every permission in `Role::PERMISSIONS`, the *Super Admin* role with all of them and the *Customer* role with `Role::CUSTOMER_PERMISSIONS`; it gives **no account** a role) → `UserSeeder` (the owner from `SEED_OWNER_EMAIL` / `SEED_OWNER_PASSWORD` in `config/seed.php`, and `test@example.com` / `password` only when `APP_ENV` is `local` or `testing`; each becomes Super Admin only when the seeder just created the account). Seeders use `firstOrCreate` / `insertOrIgnore`, so they can be re-run. **Never `env()` in a seeder** (null once config is cached): add a `config/` key.

`DatabaseSeeder` also runs `BusinessRoleSeeder`: the job roles (only the missing ones) and the five depots with their profit centers. It also takes `view trips` / `view bills` off the *Trucker* role if someone added them.

`DatabaseSeeder` ends with `MasterlistSeeder`: when `truckrbill_masterlist.xlsx` and `DIR LIST v2.xlsx` are in `storage/app/private/masterlist/` (ignored by git; another folder: `SEED_MASTERLIST_FOLDER`, empty = off) it runs the import below. It then loads the salary matrix from `table eggs salary matrix.xlsx` in the same folder (`truckrbill:import-salary`, start date 1 January of that year). Without the files it warns and carries on. The master data only loads when there are no truckers and no stores, the salary matrix only when `salary_rates` is empty, so seeding again never overwrites a change made in the app.

**Starting data** comes from the spreadsheets: `php artisan truckrbill:import <folder> [--dry-run]` reads `truckrbill_masterlist.xlsx` and `DIR LIST v2.xlsx`. It matches by code / plate / name, so it can be run again. It imports no users or PINs.

**Salary matrix** of our own trucks: `php artisan truckrbill:import-salary <file.xlsx> [--from=Y-m-d] [--dry-run]` (`App\Support\SalaryMatrix`; first sheet, start date 1 January of this year by default). It makes the truck types (`ELF`, `FORWARD`, `10W`) and depots (`VALENZUELA`) it needs, updates a row with the same depot, type, destination and start date, and reports cells the file gives twice with different amounts (the first stands).

**Store sync** (after seeding): *Master Data → Stores → Sync* brings `stores` in line with the company customer list, view `customers_dbase` on the `items` connection (`ITEMS_DB_*`, read only, `App\Support\StoreSync`). Seed first: `MasterlistSeeder` only loads an empty table, and its rows hold areas the list mostly lacks (the sync refuses while there are no stores). Column mapping: [api.md](api.md). A customer number listed on several rows takes the row with the store's current name, else the most complete one. No migration: nothing new is stored.

**A server with no Super Admin** whose owner address already has an account: after checking that the account really is yours, promote it from the console: `php artisan tinker --execute="App\Models\User::where('email', 'you@your-company.com')->firstOrFail()->assignRole('Super Admin');"`.

Never run `migrate:fresh` against a database you want to keep, and never point `DB_DATABASE` at another system's database.

## When you change something

| You change... | Also update |
|---|---|
| Add a migration | this file (table/column), the model, factory, seeder if it needs starter data, `docs/changelog.md` |
| Add a status value | the migration comment, the badge helper in `Controller.php`, api.md |
| Add a permission with a data effect on existing databases | a data migration (or tell people to re-run `PermissionSeeder`), security.md |
