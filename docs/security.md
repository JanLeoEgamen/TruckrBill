# Security

How access is controlled today, and what is known to be weak. Update this file whenever you touch auth, permissions,
uploads, validation, sessions, secrets or config. `scripts/harness.php` fails if a permission in `Role::PERMISSIONS`
is not listed below.

## Authentication

- Laravel Breeze (session guard `web`). Login, register, password reset, email verification, password confirmation.
- **Password policy:** one rule, `Password::defaults()` set in `AppServiceProvider::boot` — at least 8 characters with a letter, a number and a special character (Laravel's `symbols()`: punctuation, symbol or space). Register, reset password and change password all use it. The sign up page shows it live (`<x-password-input meter>`, `resources/js/ui/password-field.js`) — a guide only, the server decides. Deliberately **no** `uncompromised()` (it would send a hash prefix to an outside service on every sign up). Passwords created by an admin in Users are still only `min:8` (S13).
- **Google sign-in** (Laravel Socialite, `GoogleAuthController`, off until `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` are set; the secret lives in `.env` only). Accounts are matched on Google's stable `sub` (`users.google_id`), then on the **verified** email, which links an existing account on its first Google sign-in (acceptable because Google verified it; refused when `email_verified` is false). An email already linked to a different `google_id`, and soft deleted accounts, are refused. New Google accounts get the **Customer** role, like `/register` (`User::giveCustomerRole()`), and an **incomplete profile**: the `profile.complete` middleware (`EnsureProfileIsComplete`, on the whole `auth` group of `web.php`) holds them on `/complete-profile` until their names are saved (a new route in `web.php` must sit inside that group; AJAX gets 403). Registration, admin-created users, the seeder and the factory set `profile_completed_at` at once. They get a random unknown password (they can set one through "Forgot your password?"). The OAuth `state` is checked by Socialite (session based); both routes are `guest` + `throttle:20,1`. `GOOGLE_REDIRECT_URI` is the callback Google must have registered (see api.md).
- Sessions are stored in files (`SESSION_DRIVER=file`, lifetime 120 min). More than one app server needs a shared store: Redis, or `database`. Tabs of one browser share the session cookie, so logging out in one tab ends the session for all of them **on the server** at once; the other tabs' stale pages are sent to the login page by `resources/js/ui/session-guard.js` (see frontend.md), and any request they still make is refused (401 for AJAX, redirect to login otherwise).
- The opt-in `Server-Timing` header (`SERVER_TIMING=true`, default off) is sent only to people who can `view audit-logs` and carries nothing but PHP time, database time and a query count.
- **The signed-in user, their roles and permissions are served from the cache** (`AuthCache`, `AUTH_CACHE_TTL`, default 300 s). Any statement that writes `users`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions` or `role_has_permissions` (Eloquent, query builder, console, queue, seeder) invalidates every cached user at once (`TableCache::watch`), so a removed role / permission or a deleted account is felt on the NEXT request (`AuthCacheTest`). What it cannot see: a row edited by hand in the database, or another app server with its own file cache; there a change waits up to the TTL. Set `AUTH_CACHE_TTL=0` for several servers without a shared cache. The cached user includes its password hash and remember token in `storage/framework/cache`: keep that folder as private as `storage/framework/sessions`.
- **Behind a proxy / CDN / load balancer:** set `TRUSTED_PROXIES` (`*` or a comma list of IPs / CIDRs; `bootstrap/app.php`) so the client IP, host and https come from `X-Forwarded-*`. Unset by default on purpose: trusting everyone on a server that faces the internet directly lets any client forge its IP and dodge the login throttle. `*` is only acceptable when nothing but the proxy can reach the app.
- Passwords hashed with bcrypt (`BCRYPT_ROUNDS=12`).
- `User` does **not** implement `MustVerifyEmail`, so the `verified` middleware on `/dashboard` is currently a no-op.

## Authorisation (Spatie laravel-permission)

- Gate = `permission:<name>` middleware declared per controller (`HasMiddleware::middleware()`), **not** in routes.
  A new controller method must be added to that list or it is unprotected.
- `App\Models\Role::PERMISSIONS` is the single list of permissions. Add one there, then run
  `php artisan db:seed --class=PermissionSeeder` (idempotent; re-syncs *Super Admin*, and puts the *Customer* role back to `Role::CUSTOMER_PERMISSIONS`).
- **Accounts with no role get 403 on every permission-gated page.** Sign-ups get *Customer* automatically (`User::giveCustomerRole()`, which does nothing until the role exists, so seed before opening registration); an account created without a role (for example before the roles were seeded) stays at 403 until an admin gives it one on the Users page.
- `Role::SUPER_ADMIN` ("Super Admin") holds every permission. `Role::PROTECTED` roles cannot be edited/deleted from the UI. `Role::NAME_LOCKED` (*Customer*) can be edited but never renamed or deleted, because sign-ups look the role up by name. **"Customer" and its empty permission set are placeholders** until the product names its end users.
- Users cannot delete their own account via `/users/{id}`. On the Profile page (`DELETE /profile`, current password) closing the account is a **soft delete** that drops its roles, as the Users page does: the row (name, email, `google_id`) stays, and the email cannot register again. There is **no erasure** of personal data yet (known-issues). Refused for a Super Admin.
- Table-cell action buttons are rendered server-side only if the user holds the permission (UI hint only — the route middleware is the real gate).
- **Dashboard widgets** (`config/dashboard.php`: *Deliveries today* `view dashboard-today`, *Waiting for you* `view work-queue`, *Worth a look* `view dashboard-reminders`, *Delivery calendar* `view dashboard-calendar`) each have their own permission, and all but the work queue also `requires` a trips permission. `App\Support\Dashboard::widgetsFor()` is the gate that decides whether the data is even read: read a widget's data only through it. Without `view trips` a person only ever counts their own company's trips; *Worth a look* needs `view trips`, and each of its lines the permission to act on it.
- **Group overview pages** (`GET /overview/{group}`, `OverviewController`) have no permission of their own, like the dashboard: `App\Support\Navigation::group()` returns only the pages the person may open (the same permissions as the sidebar and each page's own controller), a group with none of them is a **404**, the stat cards and charts follow the same scope as the lists (`OverviewMetrics`: without `view trips` / `view bills` / `view incidents` only the account's own company is counted, and an account with no company counts nothing), and the cards are links, never a way in: opening one is still judged by that page. A new page is ONE entry in `Navigation::all()` with its permission, or the card and the menu link would show to everybody.

### Privilege rules (`App\Support\AccessGuard`)

**Nobody gives, changes or takes away more access than they have.** A Super Admin is exempt, except for their own roles. The permissions in `Role::CUSTOMER_PERMISSIONS` count as held by everyone, because anyone gets them by registering.

| Action | Rule | Refusal |
|---|---|---|
| Give a role (create / edit user) | You hold every permission in it. *Super Admin* only by a Super Admin, even if you hold every permission. | 422 on `roles` |
| Edit or delete a user (name, **email, password**, roles) | The account has no permission you lack, by role or directly. A Super Admin account: only a Super Admin edits it, nobody deletes it. | 403 (422 for deleting a Super Admin) |
| Your own account | Your roles never change, Super Admin included. Other details can. | 422 on `roles` |
| Create / edit a role | You hold every permission you put in it. | 422 on `permissions` |
| Edit or delete a role | You hold every permission it has **now** (so you cannot strip a stronger one). | 403 |
| The *Customer* role (`Role::NAME_LOCKED`) | Nobody renames or deletes it. Its permissions stay editable. | 422 |

- Through the app there is always a Super Admin left: only a Super Admin changes another one, nobody changes their own roles, and a Super Admin cannot be deleted. The console and the database are not bound by this.
- By design, someone with `edit users` can still change the password of any account with **equal or less** access.
- The hidden buttons, the role list in the user drawers and the disabled permission chips are hints; the checks above run on the server. A new way to write users, roles or their pivots must ask `AccessGuard` (`PrivilegeRulesTest`).

**Email invites** (`POST /users/invite`, `create users`) send a link that **grants a role**, so:

- The role is judged by `AccessGuard` when sending **and again when the link is used**: the sender must still exist, hold `create users` and cover the role.
- The access comes from the **token in the link**, never from the address. Registering the invited address without the link gives Customer only. With the link, only that address can register (read only in the form, checked on the server).
- 40 random characters; only its SHA-256 is stored (`invitations`). One use (deleted in the same transaction that creates the account), 7 days, and inviting the address again replaces it. The queued job is **encrypted**; the audit trail hides `invite_token` and stores no query string. With `MAIL_MAILER=log` the link is written to the log in plain text.
- A bad token never falls back to a plain sign-up. Google sign-up honours the invite: the token rides in the session (`google_invite`, set by `GET /auth/google?invite=`) and is checked again, with the sender's access (`Invitation::usable`), when Google sends the person back. It only works for the Google account of the **invited address** (any other address is refused and the invite stays unused), never falls back to Customer when the invite is dead, and is used up in the same transaction that creates the account. A dead invite gets no Google button.
- Whoever holds the link can register as that address: a forwarded or mistyped invite is a risk until it is **cancelled** (the pending list in the Invite modal).
- The pending list, resend and cancel (`/invitations`) need `create users`; everyone with it sees every pending address. Resend and cancel also need `AccessGuard` to cover the invite's role (403). Resending makes you the sender, so it is your access that is checked when the link is used.
- There is **no cap** on addresses per request (only 6 requests a minute): `create users` can send any amount of mail. The reply names addresses that already have an account; the Add User form reveals that anyway.

### Seeded accounts

- The master data spreadsheets that `db:seed` reads hold real company data: they live in `storage/app/private/masterlist/` (not served, ignored by git; `SEED_MASTERLIST_FOLDER` points elsewhere). Never commit them.
- The owner comes from `SEED_OWNER_EMAIL` / `SEED_OWNER_PASSWORD` (`config/seed.php`). No email = no owner; no password = a random one printed once. **No real address or password is in the code.** The seeder reads `config()`, not `env()`, so cached config cannot silently drop them (run `config:cache` again after changing `.env`).
- `test@example.com` / `password` (Super Admin) is created **only** when `APP_ENV` is `local` or `testing`. A server must run with `APP_ENV=production`.
- Super Admin is given only to an account `UserSeeder` has just created. An address that already has an account is left untouched: registration does not prove who owns an email. `PermissionSeeder` gives no account any role.

### Permission catalogue

| Area | Permissions |
|---|---|
| Roles | `view roles`, `create roles`, `edit roles`, `delete roles` |
| Users | `view users`, `create users` (also invites, the pending list, resend and cancel), `edit users`, `delete users` |
| System configuration | `view settings`, `edit settings` (branding, colour theme, billing days, notifications and their watchers, support page, legal pages, and the **Tax Codes** page: deliberately not the master data permissions, so whoever keeps the master lists cannot change a tax rate) |
| Audit trail | `view audit-logs` (the list, one entry and the CSV export; read only, there is no permission to change or delete an entry because no route does). Re-run `php artisan db:seed --class=PermissionSeeder` after pulling: Super Admin gets it, nobody else until a role is given it. |
| Quick links | `view quick-links` (the page search in the top bar and the phone drawer; it only draws links, each page still checks its own permission). |
| Master data | `view masterlists`, `edit masterlists` |
| Trips | `view trips` (**every** company), `upload trips`, `manage trips`, `dispatch trips`, `confirm trips` (the trucker side: **own company only**) |
| Bills | `view bills` (**every** company), `generate bills`, `adjust bills` (also adds and removes charges, **in any status**, paid bills included), `approve-first bills`, `approve-final bills`, `process bills`, `confirm bills` (the trucker side: **own company only**) |
| Crew pay | `view crew-pay` (every driver's and helper's pay on the Crew Pay page and its Excel file; seeded to *Logistics*, *Manager*, *Finance*). Setting a trip's driver and helpers needs `manage trips` or `dispatch trips`; typing the amounts needs `manage trips`. |
| Incidents | `view incidents` (**every** company; without it: own company only), `report incidents`, `resolve incidents` (resolve and reopen; give it together with `view incidents`, or the holder only reaches their own company's) |
| Dashboard | `view work-queue`, `view dashboard-today`, `view dashboard-reminders`, `view dashboard-calendar`, `view dashboard-money`, `view dashboard-pipeline`, `view dashboard-trend`, `view dashboard-delivery`, `view dashboard-truckers` (the last five cover **every** company: money, pipeline, trend and the trucker comparison also need `view bills`, delivery needs `view trips`; seeded to *Manager* and *Super Admin* only) |

`BusinessRoleSeeder` creates the job roles of `Role::BUSINESS_ROLES` (*Trucker*, *Logistics*, *Depot*, *Manager*, *Finance*) only when they do not exist, so changes made on the Roles page survive a re-run. The one exception: it removes `Role::NOT_FOR_TRUCKERS` (`view trips`, `view bills`, `view incidents`) from the *Trucker* role, and `RoleController` refuses to give them to it (422), because they show every company.

### Trucking records

- **A trucker sees only their company.** Without `view trips` / `view bills`, every list is filtered by `users.trucker_id` and another company's trip, bill, signature or invoice answers **404** (`Concerns\ScopesToTrucker`). An account with no company sees nothing.
- **Linking an account to a company** is what grants that access, so it needs `edit users`, `AccessGuard` must cover the account, and only an account with the *Trucker* role and no company can be linked.
- **A bill button is checked twice:** the route needs any bill-step permission, then the controller requires the one for this step in the bill's current status, and the change is made under a row lock that re-checks the status.
- **Files** (driver signature, sales invoice) are stored on the private `local` disk with generated names and served only through the trip / bill routes. A signature must be a real PNG (magic bytes, ≤ 300,000 characters); an invoice is 1 to 10 files (`Bill::INVOICE_FILES_MAX`), each `jpg,png,webp,pdf` ≤ 8 MB (PHP's own `upload_max_filesize` / `post_max_size` also apply).
- **Stop files** (delivery receipts, photos) follow the same rules: private disk, generated name, `jpg,png,webp,pdf` ≤ 8 MB, up to 10 per stop (`StopDocument::MAX`, counted under the trip's lock). Added and removed only on a *Confirmed*, *Dispatched* or *Closed* trip (`StopDocument::TRIP_STATUSES`); on any other the files can only be read. Served through the trip route and, for the bill's readers (`view bills` / `confirm bills`, no trip permission), through `/bills/{id}/documents/{document}`, limited to the trips on that bill. The trip route answers **404** for another company's trip or a stop that is not on that trip. A trucker can see them but not add or remove them; a deleted file is gone for good (the audit trail records that it happened).
- **Add trip by hand** (`POST /trips`): same permission (`upload trips`); depot and truck are validated as existing, non-deleted ids and the rest goes through `ScheduleImport::check` / `save`, so a hand-made trip gets every rule of an upload.
- **Editing the schedule preview** (`POST /schedule/rows`): same permission (`upload trips`). The preview is cached under the signed-in user's id, so another person's token is an expired one. Only the five `ScheduleImport::EDITABLE` columns are taken (everything else posted is dropped), each length-limited; the text is only ever printed escaped (`{{ }}`) and the check runs again, as it does when the trips are made, so an edit grants nothing a CSV could not.
- **Schedule drafts** (`POST /schedule/drafts`, `GET|DELETE /schedule/drafts/{id}`): same permission (`upload trips`). A draft is only ever read, updated or deleted with the signed-in user's id in the query (`ScheduleDraft`), so another person's id answers 404 and is never updated; a `draft` id in a form that is not the sender's own makes a new draft instead. Capped at 20 per person (each holds up to 2000 rows). The rows are re-checked on opening and again by Submit, so a draft grants nothing a fresh upload would not.
- **Schedule upload:** CSV only, ≤ 2 MB, ≤ 2000 rows; the preview is cached per user under a random token.
- **Incident charges** are bill charges (`adjust bills`). The incident page shows them only to `adjust bills`, `view bills` or `confirm bills` (a trucker reaches only their own company's reports), never to the depot. The report's GL account follows the same rule on the incident page, and only `adjust bills` can set it (the field is ignored from anyone else).
- **Incident reports** copy the trip's truck and company as they were, so a trip given to another company later does not show them the old report. Photos are on the private `local` disk under generated names, pictures only (`jpg,png,webp`, ≤ 8 MB, 5 at most; no SVG or PDF), served only through `/incidents/{id}/photos/{file}` after the company check. The trip is locked and the company re-checked while the report is written.
- **BOS export** writes cells as text or numbers, never formulas.
- **Store sync** needs `edit masterlists` and is throttled. It reads another system's database on the `items` connection, which every session opens `READ ONLY`; use a database user that can only read (`ITEMS_DB_*` in `.env`, never committed). A connection error goes to the log, not the screen (it holds the host and the SQL).
- **Import from Excel** (rates, salary matrix, truckers, internal truckers, trucks, drivers and crew) needs `edit masterlists` and is throttled. `.xlsx` only, ≤ 2 MB, ≤ 5,000 rows, read with data only (no formula is calculated, a cell starting with `=` is refused) and never stored. A downloaded file writes every text cell as text, so a value cannot run as a formula. A record import checks changed cells with the form's own rules, never deletes, never moves a company between *Truckers* and *Internal truckers*, and never writes users or roles. Every row is validated before anything is saved, in one transaction.

A module adds its permissions here as a new row (area → names) in the same change as `Role::PERMISSIONS`. A permission with no page or widget that uses it is a dead checkbox on the Roles page: add one only together with what it guards.

## Audit trail

`App\Http\Middleware\AuditTrail` sits in the `web` group, so **every route is covered, present and future**; sign in / out / failed sign in come from Laravel's auth events (`App\Listeners\AuditAuthEvents`), so Breeze, Google sign-in and any later way in are covered the same. Entries go to `audit_logs` (see [database.md](database.md)).

- **What is written** (one row each): every **change** (POST / PUT / PATCH / DELETE) of a signed-in person, whatever the result — success, a rule that said no (`failed`, with the app's message), a 403 / 401 (`denied`), a 5xx (`error`) — with who (copied: name, email), what (`users.destroy` → "Deleted a user"), which record (`users`, id, label copied *before* the request runs, so a deleted record is still named), **what changed** (`{field: [before, after]}` for the record the route names, read before and after), what was sent (the input), IP and browser. **Page views are off by default** (`AUDIT_LOG_VIEWS=true` logs every full page load, never table feeds or polls). **Sign in, sign out, failed sign in** (the address typed, never the password), **lockout**, **registration**, **password reset**. Taking the log out as CSV, and the prune command, are entries too.
- **A controller that refuses with a redirect must flash an error** (`withErrors(...)`): "redirected back with errors" is what the trail reads as `failed`; a bare redirect is logged as a success.
- **What is never written:** passwords, tokens, secrets (any input field whose name contains `password`, `token`, `secret`, `pin`, `card`, `cvv` is stored as `[hidden]`), the `users.password` / `remember_token` / `google_id` columns, uploads (only their file name), the query string (an OAuth `code=` or reset token can sit in it), guests' requests.
- **Append only:** the model has `record()` and `prune()` only; no route updates or deletes an entry (a test asserts 405). The only delete is `php artisan audit:prune` (scheduled daily, `AUDIT_RETENTION_DAYS`, default 365, `0` = keep for ever), and each run that deletes something writes a `system` entry.
- **It never gets in the way:** every write is inside `rescue()`: a failure is logged and the person's request goes on. `AUDIT_ENABLED=false` switches it off.
- **Personal data:** the log holds names, emails, IPs and what people typed. Treat it like the users table: only `view audit-logs` holders read it, set a retention you can justify, and exclude it from any public export. CSV cells starting with `= + - @` are prefixed with `'`.
- **Adding a route:** nothing to do, it is logged under its route name (or `METHOD path` when unnamed). To get a proper sentence add it to `config/audit.php` `actions` (read `config('audit.actions')[$name]`, never `config('audit.actions.' . $name)`: route names contain dots); to get the record's label and a before / after diff add its route prefix to `subjects` (`{id}` must be the route parameter).

## Input handling

- All writes validate with `$request->validate()` inside the controller; ids in paths are `whereNumber`.
- DB access uses the query builder with bindings (no string-concatenated SQL).
- Output: Blade escapes by default. Controller-built HTML (badges, row buttons) must wrap every dynamic value in `e()`.
- Errors: every HTTP error renders the themed `<x-error-page>` (`resources/views/errors/`). It prints fixed wording per status and, for a 403 only, the message an `abort(403, '…')` call chose (escaped; the framework's and Spatie's own wording is suppressed). Exception messages of a 500 (SQL, paths) are never printed; with `APP_DEBUG=false` (production) a stack trace never reaches the browser. Keep `APP_DEBUG=false` outside local development.
- Uploads: `image` + `mimes` allow-list, 2 MB cap, stored with a generated name (`store()`), never the client file name. The **app logo** (System Configuration, `edit settings`) additionally **refuses SVG and GIF** (`mimes:jpeg,png,jpg,webp`): an SVG opened on its own URL runs its scripts on this site's origin (stored XSS by anyone who can edit settings). The app name is plain text, escaped by Blade everywhere it is printed. The **colour theme** (`theme_accent`) is validated with `Rule::in` against the keys of `config/themes.php`, and the CSS printed in every `<head>` (`<style id="theme-vars">`, `{!! !!}`) is built **only** from the colours in that file turned into `r g b` numbers (`Theme::channels()` returns `0 0 0` for anything that is not `#rrggbb`), never from a request or stored value, so an admin cannot inject CSS or script through it.
- Support page: `GET /support` is **public by design** (visitors who cannot sign in need it; no `auth`, no permission, no form: it only shows contact details, so there is nothing to spam). What it shows is written by whoever holds `edit settings`: the help text goes through `App\Support\SafeMarkdown::render()` exactly like the legal pages (raw HTML escaped, unsafe links dropped), the email is validated (`email`, ≤ 120) and printed in `mailto:`, the phone is limited to digits, spaces and `+ ( ) - .` (≤ 40) and its `tel:` link is rebuilt from digits and `+` only, the hours (≤ 120) are printed escaped. Nothing about a visitor is stored. The built-in FAQ (`resources/support/default.md`) names the real pages and flows: **update it when a menu label or a flow it describes changes**.
- **Installable app** (`GET /manifest.webmanifest`, `GET /offline`, `public/sw.js`): the manifest and the offline page are **public by design** (a browser asks for them before anybody signs in) and hold only the app's name, colour and logo. **The service worker stores nothing of the app**: it handles only same-origin `GET`s, keeps only `/offline` and the hashed `/build/*` files, and sends every other request (pages, table feeds, files, polls) straight to the network, so no company's trips or bills are ever left on a device, and a phone shared between drivers shows the next person nothing of the last. **Keep it that way**: never add a page, a JSON reply or an upload to its caches (`PwaTest` pins the two `cache.put` / `cache.add` calls; `pwa.spec.js` lists what is stored). A change to `/offline` needs a new `VERSION` in `sw.js`, or devices keep the old copy. A service worker only runs on **https** (and `localhost`): the live site must be served over it. The uploaded logo reaches the manifest only through `Setting::brand()` (raster-only, see Uploads).
- Legal pages: `GET /privacy-policy` and `GET /terms-of-service` are **public by design** (the sign in / sign up pages link to them; no `auth`, no permission). Their text is written by whoever holds `edit settings`, so it is treated as untrusted markup: `App\Support\SafeMarkdown::render()` converts it with `Str::markdown(... 'html_input' => 'escape', 'allow_unsafe_links' => false)`, so raw HTML (`<script>`, `<img onerror>`) is printed as text and `javascript:` links are dropped, and the result is the only value the view prints unescaped. `{app_name}` is substituted AFTER the conversion and escaped. The contact email is validated and printed escaped in a `mailto:` link. The built-in texts (`resources/legal/*.md`) describe what the app collects: **re-read them whenever a feature starts collecting something new or a rule changes**, and have them checked by whoever is responsible for data protection; they are starting points, not legal advice.
- Notifications (`/notifications*`) have **no permission on purpose**, like the profile: every query is scoped by `user_id = auth id`, an id that is not yours answers 404, and *open* only follows a local path (a url not starting with a single `/` is ignored: no open redirect). The text is written by the app, always printed escaped. **Privacy:** a watcher (System Configuration → Notifications, behind `edit settings`) receives a copy of every event, so pick them like you would grant the permissions the events are about; a notification's link is only set when the watcher holds the permission for the page it opens. The poll is not throttled (a count and an indexed range read).
- **Email copy** (System Configuration → Notifications → *Send notifications by email*, behind `edit settings`, **off by default**): the same text goes to the account email of everyone who got the in-app notification, so the privacy note above reaches mailboxes the app does not control. The mail credentials stay in `.env` (`MAIL_*`), never in the settings table. The page warns when the mailer is `log` / `array` (emails are only recorded). Sent text is escaped by the markdown mail template; failures are logged with the user id, not the address.
- CSRF: Laravel `web` middleware on all routes; axios attaches the token.

## Known weaknesses (tracked in known-issues.md)

Priority: **P0** fix before any real use · **P1** before go-live · **P2** next sprint · **P3** hygiene. Fully fixed items are removed (see [changelog.md](changelog.md)). Functional gaps are in [known-issues.md](known-issues.md).

| ID | Pri | Issue | Where | Fix |
|---|---|---|---|---|
| S3 | **P0** | The seeded `test@example.com` / `password` Super Admin exists on any database seeded with `APP_ENV=local`. Delete it, or never seed a shared database in `local`. | `UserSeeder` | Run seeds with `APP_ENV=production` on any real server. |
| S8 | **P1** | Unsafe production defaults: `APP_DEBUG=true` in `.env.example`; `SESSION_SECURE_COOKIE` unset; `SESSION_ENCRYPT=false`. | `.env.example`, `config/session.php` | Production `.env`: `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`. |
| S12 | **P2** | The audit trail is append-only through the app but not tamper-proof against someone with database access. | `audit_logs` | Ship rows to an external log store if that matters. |
| S13 | **P2** | Inconsistent password policy: register, reset and change password use `Password::defaults()` (8+ with a letter, a number and a special character), admin-created accounts only `min:8`. | `UserController::rules` | Use `Password::defaults()` there too. |
| S14 | **P3** | `verified` middleware is a no-op (`User` lacks `MustVerifyEmail`). | `routes/web.php` `/dashboard` | Implement the interface or drop the middleware. |
| S15 | **P3** | No security headers / CSP; no `composer audit` / `npm audit` step. | `bootstrap/app.php` | Header middleware; audits in CI. |
| S16 | **P3** | Controller-built HTML relies on `e()` discipline; one `{!! $icon !!}` in `notification.blade.php` (static today, safe). | `Controller.php`, `notification.blade.php` | Keep the icon static. |
| S17 | **P3** | Uploads (the logo): allow-list and 2 MB cap are good, but no re-encoding or dimension limit. | `SettingController` | Optional re-encode, cap dimensions. |

## Secrets & config

- `.env` is git-ignored; `.env.example` is committed and must contain **no real secrets**.
- `APP_KEY` is generated per environment (`php artisan key:generate`).
- `APP_TIMEZONE` (default `Asia/Manila`) is the zone any time comparison uses.
- Third-party credentials (`GOOGLE_*`, `MAIL_*`) live in `.env` only, never in the database, the repo, a log or a test fixture.

## When you change something

| You change... | Also check |
|---|---|
| Add/rename a permission | `Role::PERMISSIONS`, `PermissionSeeder`, the catalogue above, `tests/TestCase.php` helpers, api.md |
| Add a controller action | its `middleware()` list, api.md, a 403 test with `userWith()` |
| Add an upload | validation rules, disk choice (public vs private), the Input handling list above |
| Add controller-built HTML | `e()` on every dynamic value |
| Add a way to write users or roles | ask `AccessGuard`; add a case to `PrivilegeRulesTest` |
