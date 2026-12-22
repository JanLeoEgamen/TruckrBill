# Testing

```
php artisan test                      # all (baseline 2026-12-22: 769 tests, FlexibleDateTest and MapsTest included)
php artisan test --filter=SettingTest # one class
php scripts/harness.php               # docs drift check + full suite
npm run test:browser                  # builds the assets, then the browser tests (not part of the harness)
```

- PHPUnit 11, SQLite in-memory (`phpunit.xml`), `RefreshDatabase` per class. `phpunit.xml` forces SQLite and ignores a cached config (`APP_CONFIG_CACHE` names a file that never exists), and `TestCase::createApplication()` stops the run if the database is anything but SQLite in memory: `RefreshDatabase` empties whatever it is pointed at.
- `phpunit.xml` raises `memory_limit` to 512M **for tests only** (the whole suite in one process passes PHP's default 128 MB as it grows).
- SQLite cannot show MySQL / MariaDB differences (strict grouping, self-rewriting timestamps, query plans) **or speed**: for new grouped SQL, compare results and time it on a **throwaway** MariaDB database. Never run `php artisan test` against one (`RefreshDatabase` wipes it).
- **Windows:** running `php artisan test` while the dev server is up can fail with "rename(...storage/framework/views/...tmp) Access is denied"; set `VIEW_COMPILED_PATH` to another folder for the test run.
- Test caches use the `array` store, so a test that writes `settings` / `user_notifications` with raw `DB::table()` can read a stale value: go through the model. The array cache hands back the same objects: do not mutate a returned row.
- Helpers in `tests/TestCase.php`:
  - `superAdmin()` — user with every permission (seeds `PermissionSeeder`).
  - `userWith('view users', ...)` — user with exactly those permissions; use it for **403** cases.
  - `User::factory()->profileIncomplete()` — a Google sign-up that has not finished its profile; the plain factory user is complete.
- `tests/Support/MakesTruckingData` — one depot, one trucker with a truck, two stores and their rates, and a `trip()` helper.
- Tests that need an app name set it through `config`, not `.env` (a developer's `.env` value must never leak into a test).
- Tests that build PhpSpreadsheet books (none yet) must free them (`gc_collect_cycles()` in `tearDown`).

## Browser tests (Playwright)

`npm run test:browser` (`playwright.config.js`, specs in `tests/Browser/`) drives an installed **Chrome** (`BROWSER_CHANNEL=msedge` for Edge; no browser is downloaded) for what only a browser can show. Run it after changing `soft-nav.js`, a page script or a modal.

- **Safety:** `support/serve.mjs` makes a `truckrbill-browser-run` folder in the system temp folder (or under `BROWSER_TEST_BASE`) that it empties at the start, with its own SQLite database, storage (cache, sessions, logs, uploads) and app key, and serves the app with Laravel's `server.php` router (`support/router.php`; `public/index.php` would return the JS files as HTML). **Every PHP entry point must get the app from `support/app.php`**, whose guard keeps the tests off any real database: never add a script that boots `bootstrap/app.php` itself. The storage folder must be its own, not only the database: the file cache is shared otherwise and `FileStore` ignores `CACHE_PREFIX`.
- Data: `support/setup.php` (`migrate:fresh --seed`; roles *User manager* and *Auditor*; users `customer@example.com` and `manager@example.com`; fixtures are roles, users and permissions only). `support/test.js` holds the login helpers.
- A new test should be seen to fail once (break the behaviour, run, restore).

| Spec | Covers |
|---|---|
| `soft-navigation.spec.js` | sidebar swaps without a reload across /users, /roles and /settings, Back / Forward; listeners of a left page are gone and one click sends one request |
| `scroll-lock.spec.js` | the page stays locked (`overflow-hidden` on the body) while a drawer or modal is still open: a modal closed over a drawer does not release it, the last one out does |
| `unsaved-changes.spec.js` | the "Discard changes?" prompt on drawers, modals, forms and Settings: closing, leaving by link and Back, saved changes are not asked again |
| `trip-store-search.spec.js` | Add trip: a Stores box opens a list on focus, narrows by name, arrows + Enter and a click pick, a store already chosen is not offered again, a typed code stays, Escape closes |
| `invite-users.spec.js` | the Invite modal: adding and removing rows, a role per person, sending, the pending list, Resend, Cancel invite, a refusal staying in the modal |
| `access-rules.spec.js` | the Roles and Users pages for a non Super Admin manager: locked permission chips with Select all / View only, the Customer name, hidden buttons, the offered roles |
| `action-stickers.spec.js` | the floating horn: rests faint, fully there when pointed at, fainter while the page scrolls or a field is in use, a quick drag lands where it was dropped (also after a click and on the next page) |
| `quick-links.spec.js` | the page search: typing a name and Enter opens the page; on a phone the top bar's icon opens it over the bar and Escape closes it; the list holds only the pages the person may open |
| `sidebar.spec.js` | the circle in the menu collapses and expands the sidebar; the choice stays after a soft visit and a reload; a page that is not in the menu keeps the button; the highlight slides to the next page and the temporary pill is removed |
| `pwa.spec.js` | the manifest is linked and every icon it names loads; the service worker takes control and, with the network off, shows the offline page, storing only `/offline` and `/build/*`; the *Install app* row of the account menu appears only after `beforeinstallprompt` and runs the prompt; the floating install banner of the landing page appears the same way, *Not now* keeps it away across a reload, and Install runs the prompt |
| `table-height.spec.js` | an empty table is five rows tall, whatever the page size |
| `card-view.spec.js` | the Table / Card tabs of a list: switching, the choice remembered per list, no tabs and always cards on a phone |
| `list-filters.spec.js` | the trips list searches while you type, keeps the cursor and adds no history; a status chip updates in place |
| `master-data-panel.spec.js` | the lists are links of the sidebar's Master Data group: opening one keeps the document (no reload), the menu highlights it |
| `rate-history.spec.js` | a rate's *History* drawer: the price in effect, the old and new price after an edit, Edit from a date, and a later date that adds no row and is deleted from History |
| `tax-codes.spec.js` | the Tax Codes page reached from the sidebar: the table fills and searches, add, edit, delete |
| `settings-save.spec.js` | System Configuration: saving a new app name reloads the page and the "saved" toast is shown after it, once |
| `bill-print-download.spec.js` | The Bills list's Print / download menu: hidden until the icon is pressed, each choice asks first, Cancel opens nothing, Yes opens the print tab or saves the PDF (`<a data-confirm>`, `ui/work.js`) |
| `bill-rfp.spec.js` | RFP numbers filled in sequence and pasted as a column, the search keeping them, the confirm dialog and the save, after a soft visit (`support/setup.php` makes the two bills) |
| `dispatch-jump.spec.js` | the floating *Go to Dispatch* bar of a confirmed trip: a compact pill on a wide screen (every floating bar is), scrolls to the Dispatch card, hides while it is on screen and comes back |
| `trips-bulk.spec.js` | Selection mode (a card press ticks, *Cancel* forgets), *Select all*, the dialog and the bulk confirm, after a soft visit, and *Select all* across pages (`support/setup.php` makes the trips) |
| `schedule-edit.spec.js` | Upload schedule: a bad row fixed in the table (soft visit), *Apply to ticked*, *Discard changes*, *Save as draft* refused while edits are unsaved, *Remove ticked* / *Undo* / save |
| `stops-bulk.spec.js` | Waiting stops: selection mode (a row press ticks, *Cancel* forgets, another depot cannot be mixed in), *Select all*, the dialog and the bulk assign, after soft visits |
| `driver-sign-in.spec.js` | the driver's two step sign in on a phone: names first (no keypad), a tap goes to the keypad (six dots, delete key), *Not you?* goes back, a wrong PIN goes by itself on the sixth number and returns to step 2 with the name, a generated PIN signs in (keypad and desktop keyboard) |
| `driver-pin.spec.js` | *Generate* in *Give a PIN*: 25 presses give 6 digits, never an easy PIN, and the saved PIN is accepted |
| `trip-tracking.spec.js` | a trip's tracking link: created on the trip page, copied, opened signed out on a phone width (no prices), turned off and then 404 |
| `toast-link.spec.js` | confirming a trip shows a toast with *View trips*, which goes there without a reload (`support/setup.php` makes the one trip) |
| `field-errors.spec.js` | a field that fails validation shakes and turns red: a refused sign in (cleared by typing), a required field, changing your own roles (only the role picker), a refused invite |
| `signature.spec.js` | the driver's signature on a confirmed trip: drawn in the full screen pad on a phone size, it lands in the card's box, survives turning the phone and reopening, Esc closes like *Done*, and clearing in full screen clears the card |

**Not covered:** scroll restore and the full-load fallbacks of soft navigation, phone width and dark mode, the colour themes in a browser, Google sign-in (mocked at the PHP level only).

## Coverage today

| Area | Tests |
|---|---|
| Maps: the settings (defaults, saving, https-only style, a whole centre pair, 403, a bad saved value never breaks a page), pins on stores and depots (range checks, `geo_source` follows what a person did), the map on the trip page (stores, depot, missing pins, maps off, own company only), the tracking link (stores only, never the depot, either switch, cancelled, names with quotes), the `data-zoom` trap, the map of the waiting stops (one pin per store with all its stop ids, only picked fields, it follows the list's filters, no pin / maps off / 403), the Map pin filter of the Stores and Depots lists (each choice, half a pin, an unknown choice ignored, the count line), and `truckrbill:geocode` (address then city, never a hand-placed pin, not asking twice, `--retry`, `--dry-run`, an outage). Browser: `maps.spec.js` (real MapLibre on a stubbed style: pins on the trip page and the public link, click to place a pin, the Maps tab saves, the Stores list's Map pin filter, the waiting stops map following the Select boxes) | `MapsTest`, `maps.spec.js` |
| Live position: the settings (off by default, off with maps off, a bad value reads as the default, saving, validation, 403), the driver's position post (own trip on the road only, off / signed out / wrong trip refused with `stop`, unreadable places, a point too soon ignored, no trail kept), the driver page (Start driving and I arrived only when on), I arrived (place, no place, first press stands, not the driver's, off), who sees the truck (staff, the company only by setting, another company never, closed trip = route only, the feed and its flash), arrivals on the trip page, the tracking link (off by default, rounded, no trail, no polling), and `positions:prune`. Browser: `live-position.spec.js` (switches on through the settings page, a faked phone location: Start driving, staff see the truck and the arrival, Stop; a blocked location is explained) | `LivePositionTest`, `live-position.spec.js` |
| Billing statement: print page, PDF and Excel with VAT, withholding, charges and total; 403 without a bill permission, 404 for another company | `BillingFlowTest` |
| Schedule to payment through every status, with the amounts (VAT, withholding), the BOS rows, request adjustment, disapprove, charges (totals, no tax, any status, below zero, the BOS line), the billing days (default, changed, older trips, the schedule's run day) and no-rate rules, step permissions, a trucker kept to their own company, RFP numbers typed in bulk | `BillingFlowTest` |
| Rate rules and effective dates, upload checks and repeated rows, a trip added by hand (priced, repeated codes, wrong store, same truck twice), schedule drafts (save with problems, open, update, submit uses it up, private to the owner, limit of 20), fixing the preview in place (a bad plate fixed then submitted, copies of one stop edited and removed together, an empty schedule / expired or foreign preview refused), the store search behind the Add trip boxes (every word, deleted stores left out, capped at 20, `%` is not a wildcard), decline / reassign, rate request, signature check, per-action 403s | `TripTest` |
| Stop files: add, open, remove, type / size / count limits, per-action 403s, another company and another trip, a billed trip (browser: `stop-documents.spec.js`, unsaved answers stay) | `StopDocumentTest` |
| Reporting an incident with photos, who is told, resolve / reopen, another company's 404, refused reports keep no file, per-action 403s, the permission migration; charges from a report (waiting, billed, carried to the next bill, who may add and see them); the report's GL account (kept, shown, preselected in *Add charge*, ignored without `adjust bills`; these tests set the contest window to 0 days, the window itself is in `IncidentApprovalTest`) | `IncidentTest` |
| Incident charges as proposals: no bill and not visible to the company until approved, the proposer cannot approve or decide a contest, approval opens the window (`apply_after`) and tells the company and the proposer, turned down charges never go on a bill, the window holds the run and `incidents:apply-charges`, a contest holds the charges and only one can be filed, accept drops them, deny puts them on a bill (existing or the next run), the right company only, per-action 403s, work queue and stickers, the permission migration, old charges count as approved | `IncidentApprovalTest` |
| Our own trucks: upload confirmed and priced from the salary matrix, helpers (no allowance or backload tick), the pay form and its permissions, the three *after close* settings (summary page, billed, only shown), the settings, the spreadsheet import, the separate *Internal truckers* list and its permissions | `InternalTruckingTest` |
| GL accounts: add, edit, delete, the charge dropdown, the copy kept on a charge, 403 without `edit masterlists` | `GlAccountTest` |
| The master data lists, server paging and search, CRUD, in-use refusal, linking trucker accounts, inviting by email from a company's Accounts page (suggested addresses, sign-up links the company), per-action 403s | `MasterlistTest` |
| **Platform smoke:** every page opens as a guest, a Super Admin and a Customer and answers what its gate says; every table feed answers; each staff page needs exactly its permission; the sidebar links only pages that exist | `PlatformSmokeTest` |
| Full `DatabaseSeeder` (the owner from config becomes Super Admin; a random password is shown once when none is set; no developer account outside local / testing; an existing or deleted account with the owner's email is never touched or promoted; `PermissionSeeder` re-run keeps accounts' roles) | `DatabaseSeederTest` |
| Rate history: the list holds one row per place at the price in effect (all rows and paged), deleting it brings back the one before; only real price changes, with who; every start date of the same place and no other; the import records who added and changed; `view masterlists` is enough, without it 403; in a browser `rate-history.spec.js` | `RateHistoryTest` |
| Store sync (add and update, a blank keeps the old value, preview, nothing removed, a repeated number, seed first, an unreadable or empty list, 403, place names with ñ price the same) | `StoreSyncTest` |
| Import from Excel: price lists (preview saves nothing, change against new start date, one bad row stores nothing, a wrong file) and record lists (own fleet company → crew → trucks, an empty cell keeps, bad rows, two of one name); every downloaded list goes back unchanged; 403s; in a browser `rate-import.spec.js` | `RateImportTest`, `SalaryRateImportTest`, `ListImportTest` |
| Tax codes: the loaded list, permissions per action, add / edit / delete / add again, a code in use, the trucker's dropdowns, rates and names copied onto bills and into BOS, a trucker with a missing code | `TaxCodeTest` |
| Truck types: the loaded list, add / delete / add again, a type in use, permissions, a trip keeping its type when the truck changes, reassigning, the audit trail naming the type | `TruckTypeTest` |
| Master data in `db:seed` (loaded from the spreadsheets; not loaded again over an edit; the seed runs without them; a truck type the list lacks is added once; the salary matrix, also into an already seeded database) | `MasterlistSeederTest` |
| The Trucker role (cannot be given `view trips` / `view bills`, by a rename either; the seeder removes them; an account with no company is told why its lists are empty) | `TruckerRoleTest` |
| The tracking link (permission, own company only, made once, turned off, ends 7 days after, the public page holds no price or note, decline reads *Scheduled*, kept out of the audit trail) | `TripTrackingTest` |
| Auth (Breeze): login, register, password reset / update / confirm, email verification | `Auth/*`, `ProfileTest` |
| Customer role on sign-up (form and Google; adds without replacing, idempotent, works before the roles are seeded); sign-up rate limit (5 a minute and 30 an hour per IP, invalid attempts count) | `Auth/RegistrationTest`, `Auth/GoogleAuthTest` |
| Google sign-in (off by default, button, redirect, create / link / returning user, refusals: unverified, deleted, other Google id, failed exchange; Google is mocked through Socialite's `Provider`) | `Auth/GoogleAuthTest` |
| Complete-profile gate (redirect from gated pages, 403 for AJAX, prefilled form, no overwrite, logout allowed, register / admin / migration set it) | `Auth/CompleteProfileTest` |
| Cross-tab logout (server side of `session-guard.js`: signed-in pages carry `meta[name=login-url]` and flagged logout forms, the stale tab's poll gets a 401 after logout; the JS itself is browser-only) | `Auth/CrossTabLogoutTest` |
| The password rule (register refuses no special character / no number / no letter / under 8; change password uses the same rule; only the sign up page draws the strength indicator); show / hide password button markup | `PasswordPolicyTest`, `PasswordToggleTest` |
| User names (first / last, required, full name in feeds and joins) | `UserNameTest` |
| Privilege rules: giving roles, stronger accounts and roles, your own roles, the locked Customer role, the buttons / pickers, and no secrets in the user edit JSON | `PrivilegeRulesTest` |
| Super Admin cannot be deleted (users page 422, profile self-delete refused, button hidden, model refuses) | `SuperAdminProtectionTest` |
| Roles permission picker (every permission sits in exactly one resource row; the Roles page draws one `permissions[]` checkbox per permission) | `RolePermissionPickerTest` |
| Email invites: sending (role judged by `AccessGuard`), one-time token, expiry, the register page, a bad token never falls back to Customer, Google sign-up with an invite (role, other address refused, dead or revoked invite), pending list, resend, cancel, throttle | `UserInvitationTest` |
| Deleting your own account (the warnings, roles dropped, Super Admin refused) | `AccountDeletionTest` |
| Notifications (`Notifier` events: a sign-up tells the watchers, a role change and a staff password reset tell the person; own-action exclusion; the bell feed, the page, mark read, open redirects only to local paths, pruning) | `NotificationTest` |
| Notification queue (ONE job on the `notifications` queue, nothing written by the request, queue name from config, 3 tries + backoff + the `failed()` log) | `NotificationQueueTest` |
| Email copy of notifications (off by default, on = person and watchers mailed in their own words with an absolute link, a mail failure never fails delivery) | `NotificationEmailTest` |
| System configuration (defaults, permissions, validation, three tabs, a missing field changes nothing, watchers, switches) | `SettingTest` |
| App name and logo (defaults, trimmed, escaped, empty / blank / 61-char refused, only `edit settings`, raster-only logo, old file deleted after the new one is saved) | `BrandingTest` |
| Group overview pages (a card per page the person may open, 404 for a group with nothing for them or an unknown one, the group title is the current page, the stat cards and charts: counts, a trucker's own company only, empty charts left out, one query per table) | `OverviewTest`, browser: `group-overview.spec.js` |
| Installable app (the manifest follows the app name, theme colour and logo, a square 192 px+ logo is the icon and a small one is not, the icons exist, the offline page is public and script-free, every `<head>` links the manifest, the account menu has the install row, `sw.js` stores only the offline page and the build files) | `PwaTest`, browser: `pwa.spec.js` |
| Colour theme (every theme complete and 4.5:1 for button text light and dark, gradient themes, hero shade, saved theme printed in every `<head>`, an unknown value reads as the default) and the theme shell (switch, before-paint script, account menu) | `ThemeTest`, `ThemeShellTest` |
| Legal pages and Support page (public, built-in text, saved Markdown rendered with raw HTML escaped and unsafe links dropped, contact block only when set, `tel:` digits only, "Last updated" moves only on a real edit) | `LegalPagesTest`, `SupportPageTest` |
| Landing page and its links; error pages (each listed status shows its own title and the theme, 418 / 507 fall back, no stack trace) | `WelcomeTest`, `ErrorPagesTest` |
| Audit trail: a change is logged with who / record / before-after, passwords and tokens never stored, deleted records keep their label, denied / failed outcomes, sign in / out / failed sign in, guests and polls not logged, append only (405), prune, never gets in the way | `AuditTrailTest` |
| Audit trail paging (25 a page, the 10 / 25 / 50 / 100 choice, bad `per_page` refused, links keep the filters) | `AuditLogPagingTest` |
| Signed-in user cache; table cache (a second read costs no query, every kind of write is seen by the next read) | `AuthCacheTest`, `TableCacheTest` |
| My Drivers: only the own company listed, edited and removed (the PIN panel and its Show PIN / Generate all PINs are in `DriverPassTest`); company and code never taken from the request; a truck's usual driver kept; no company = nothing; menu link; the data migration. In the browser (`my-drivers.spec.js`): add, edit and remove on a phone | `MyDriverTest` |
| The driver pass: the company link made, replaced and turned off; every trucker action 403 without the permission or a company, 404 for another company's driver; a PIN stored hashed, never flashed back, weak and badly shaped ones refused, none for a helper; the link page lists only drivers with a PIN, by short name (a code when two are alike), 404 for an unknown, old or deleted-company link; sign in with a wrong PIN, a stranger and an unknown name answering the same; five wrong PINs lock one driver only (the right PIN refused, time and *Unlock* free it), a right PIN resets the count, the per-phone limit; a phone signed out by a new PIN, *Turn off*, *Sign everyone out* (another company untouched), a removed driver or helper, a deleted company, 30 days and a bad cookie, but not by turning the link off; a driver sees only their own trips (not pending, declined, other drivers', old ones; cancelled marked), never a rate, pay, helper or note, a store map link, `no-store`, a fixed number of queries; the audit trail has the trucker's actions and no PIN or link. In the browser: `driver-sign-in.spec.js` (a trucker adds a driver, makes the link and a generated PIN; on a phone the driver sees step 1 with no PIN box, taps the name, step 2 focuses the PIN, *Not you?* goes back, a wrong PIN comes back on step 2 with the name, the right one signs in) and `driver-pin.spec.js` (25 presses of *Generate* are all 4 digits, none easy, not all alike, and the server saves it) | `DriverPassTest` |
| `ServerTable` (search words, wildcards escaped, `length` capped) | `ServerTableTest` |
| Query budget (`Setting` read once and never stale; the bell poll runs no notification query while nothing changed) | `QueryBudgetTest` |
| `perf:check`; Server-Timing diagnostics; trusted proxies | `PerfCheckTest`, `ServerTimingTest`, `TrustedProxiesTest` |
| No migration may add a timestamp column the server could rewrite on update (SQLite cannot show the bug itself) | `TimestampColumnTest` |
| Markup contracts: soft navigation (`#page-root`, `data-soft-nav`, `asset-hash` meta, `<x-page-module>`, every `pages/*.js` ends in `export default`), table toolbar, table export menu, export confirmation, image viewer, page guides, page search | `SoftNavigationTest`, `TableToolbarTest`, `TableExportTest`, `ExportConfirmationTest`, `ImageViewerTest`, `ModuleGuideTest`, `QuickLinksTest` |
| Users and Roles CRUD (validation, soft delete, per-action 403s) | covered by `PlatformSmokeTest` (gates) and `PrivilegeRulesTest` (rules); **no dedicated CRUD test yet** (known-issues Q1) |
| Dashboard cards (each needs its permission and a trips permission, a trucker counts only their own, the calendar month, the data migrations; the money totals, the bill pipeline's order and waiting days, the 8 week trend, the served share and the per-company comparison) and the trip list filters (including that a trucker cannot filter to another company) | `DashboardTest`, `WorkFilterTest` |
| Floating action stickers (`view work-queue` for the feed and the corner, guest 401, approvals first with the total, a trucker only sees their own company, the flash survives the poll) | `ActionStickerTest` |

## Rules for new work

1. Every new endpoint gets: happy path, validation failure, 404, and a **403** test (`userWith()` without the permission).
2. Business rules get a test each (protected role, locked name, delete-while-in-use refused).
3. Money and stock assertions (when a module has them) check DB state, not just the HTTP status.
4. Use `Storage::fake('public')` for uploads.
5. Do not run `pint` repo-wide (see architecture.md, convention 9). `.phpunit.result.cache` is local noise.
6. `tests/TestCase.php` seeds `count(Role::PERMISSIONS)` permissions (40 today).
7. A new browser spec reuses `support/test.js` and the `support/setup.php` fixtures; it must never boot the app itself.
