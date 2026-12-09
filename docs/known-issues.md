# Known issues, gaps & roadmap

Living list. Add a row when you find a problem you do not fix in the same change; delete the row (and log it in
[changelog.md](changelog.md)) when it is fixed. Security items (S numbers) live in [security.md](security.md).
Priority: **P0** fix before any real use · **P1** before go-live · **P2** next sprint · **P3** hygiene. Last review: 2026-12-09 (when the platform shell was cut out of the Cucina ordering system).

## Product / platform gaps

| ID | Pri | Gap | Evidence |
|---|---|---|---|
| P1 | **P1** | **The product's domain is undefined.** The shell has no domain pages, no dashboard widgets, no domain permissions and no seeded domain data. The *Customer* role (what a self-registered account gets) and its empty permission set are **placeholders**: rename `Role::CUSTOMER` / fill `Role::CUSTOMER_PERMISSIONS` when the product's end users are known (the name is looked up by `User::giveCustomerRole()` and `Role::NAME_LOCKED`). Until then a self-registered account signs in and sees an empty dashboard. The landing page, the built-in FAQ and the built-in legal texts are generic shell text. | `Role`, `welcome.blade.php`, `resources/support`, `resources/legal` |
| F27 | **P2** | **No erasure of a closed account.** Deleting an account (own or by staff) keeps the row and audit entries, and the email cannot be used again; the Profile page says so. Decide what must be kept and for how long, then build an anonymise step. A module that stores personal records (ID pictures, addresses) needs its own retention rule and prune command (like `audit:prune`) before go-live. | `User::deleteUser` |

## Functional gaps

| ID | Pri | Gap | Evidence |
|---|---|---|---|
| A1 | **P2** | **The audit trail is append-only by code, not by the database.** Anyone with database access (or a future bug) can still `UPDATE` / `DELETE` `audit_logs`; there is no hash chain, so tampering would not be detected. For real tamper evidence: a DB user for the app without `UPDATE` / `DELETE` on the table (prune then runs as a separate privileged job) and a per-row hash of the previous row. | `audit_logs`, `AuditLog` |
| A2 | **P3** | **Audit trail gaps.** (1) A *create* has no record id / diff (the id is not known before the request; the input says what was made). (2) Only routes whose prefix is in `config/audit.php` `subjects` get a record label and diff; role permissions live in a pivot table and show up only as input. (3) Rows are written synchronously in `terminate()`: fine for one insert, but with `AUDIT_LOG_VIEWS` on a very busy site move it to a queue. (4) No "history" panel on a record's own page (`AuditLog::forSubject()` exists for it). | `Audit`, `config/audit.php` |
| F15 | **P3** | **Notification text is stored in the language of the moment it was written** (the app is English only today). Store a `type` + parameters instead of text if the app ever gets a second language. | `Notifier`, `UserNotification` |
| F16 | **P3** | There is no per-user choice of which events to receive (today a watcher gets all of them), and the event list is three events long. | `Notifier` |
| F18 | **P2** | **Notifications depend on a queue worker.** Without a process running `queue:work --queue=notifications,default` nobody is notified (the change itself is unaffected; the jobs wait in `jobs`). It is not supervised or monitored yet (no Supervisor / systemd unit, no alert on queue depth or `failed_jobs`; see Q4). The bell polls every ~1 s per open tab; for more than a few dozen simultaneous users raise the poll interval or revisit (F13). | `config/notifications.php`, `Notifier`, `composer dev` |
| F25 | **P3** | **Notification emails are best effort.** The email job is not retried (a retry would mail everyone twice), so a mail server that is down at that moment loses those emails (logged as `Notification email could not be sent`); the bell is unaffected. One global switch: no per-user opt-out and no per-event choice. | `SendNotificationEmails` |
| F20 | **P3** | **Branding covers the name and the logo only.** The browser-tab icon is still `public/favicon.ico`, and the email's *From* name is still `MAIL_FROM_NAME` / `APP_NAME` in `.env`. A logo is shown as uploaded, small, on light and on dark panels: a dark logo with no background can be hard to see on the dark ones, and it is cropped to a square with softly rounded corners (`object-cover`), so a wide wordmark loses its sides. Fix if it matters: a favicon upload, a separate "dark" logo, a `MAIL_FROM_NAME` setting. | `Setting::brand`, `application-logo.blade.php` |
| F21 | **P3** | **Soft navigation is only partly covered by browser tests**: scroll restore and the full-load fallbacks are not. It is soft only for the sidebar and dashboard tiles: in-page links, form posts and the notification links still do a full load. | `resources/js/ui/soft-nav.js` |
| F17 | **P3** | The `notifications:prune`, `audit:prune` and `queue:prune-failed` jobs depend on the scheduler: locally `php artisan schedule:work`, on a server the one-line cron `* * * * * php artisan schedule:run`. Without it nothing breaks, the tables just grow. | `routes/console.php` |
| F13 | **P3** | If a module adds a live poll like the bell's (one cheap query per open page every ~1 s), ten open pages are ten queries a second. Fine for a small team; for hundreds of simultaneous users move to Laravel Reverb / SSE or cache the feed for 1–2 s on a Redis cache. | `ui/notifications.js` |
| F22 | **P3** | **The shell's tables load every row** (Users, Roles): fine for hundreds. A table that grows per row of trade must be paged by the server from the start (`ServerTable`, architecture.md). The Excel / PDF export is built in the browser from what the table holds. | `ServerTable` |
| F23 | **P3** | Mitigated: the signed-in user + roles are cached (`AuthCache`), so a warm request no longer pays the identification queries. What remains is a COLD request (after any write to those tables) and uncached page reads. With the database on another machine each is one round trip; only running the app next to its database removes it. | `php scripts/profile-endpoints.php --sql` |
| N6 | **P3** | **On a gradient colour theme the System Configuration tabs are drawn in a flat colour.** The gradient is painted only on a literal `.bg-accent` / `.bg-indigo-600` class (top of `app.css`), and those tabs use the `aria-selected:bg-accent` variant. Not seen in a browser and not changed. Fix: switch the literal class in `settings.js`, or add the variant's selector to the gradient rules. | `settings/index.blade.php`, `app.css` |
| U1 | **P3** | **After a confirmation closes over an open modal, the page behind can scroll again** (each `<x-ui.modal>` removes the body's `overflow-hidden` on closing, without looking for another open one): seen only after cancelling or a refused save. | `components/ui/modal.blade.php` |
| F26 | **P3** | The `verified` middleware on `/dashboard` is a no-op (`User` is not `MustVerifyEmail`), so an email is never proven by registration. Nothing may therefore trust an email address for access (the shell never promotes an account by its email). | `routes/web.php` |

## Quality / process gaps

| ID | Pri | Gap |
|---|---|---|
| Q1 | **P2** | No dedicated CRUD tests for Users and Roles (validation, soft delete, per-action 403s): `PlatformSmokeTest` covers the gates and `PrivilegeRulesTest` the privilege rules, `access-rules.spec.js` the pages for a limited manager. |
| Q2 | **P1** | The Stop hook that enforces doc sync is not installed (`.claude/settings.json` does not exist; snippet in `docs/harness.md`). |
| Q3 | **P2** | No CI pipeline (tests, `npm run build`, `npm run test:browser`, `composer audit`, `npm audit`). The browser tests only run when someone runs them. |
| Q4 | **P2** | No backup/restore, deployment or production runbook. |
| Q6 | **P3** | No code-style config; Pint disagrees with the house style, so formatting is manual. |
| Q9 | **P2** | Google Chat DMs are **unverified against a real Workspace**: the code follows Google's Chat API docs (service account, `chat.bot`, `spaces.findDirectMessage` with `users/{google_id}`) and is tested with Google faked. If `findDirectMessage` does not accept the Google sign-in `sub` as the user id, nobody is messaged (a warning is logged). It also reaches only people who signed in with Google AND added the Chat app. |
| Q11 | **P3** | The **colour theme** (System Configuration → Branding) is covered by feature tests but **never clicked through in a real browser**: nobody has looked at each theme in light and dark on the tables, drawers and sign in pages, nor pressed Save once to see the page reload. Known leftovers on purpose: the warm gray page / card / text scale and the status dots never change. Look for any hard-coded `bg-gray-900 … dark:bg-mist` pair that was missed (grep) and swap it for `bg-accent text-accent-on`. |
| Q14 | **P3** | **Everything in the shell was verified on SQLite only** (PHPUnit) plus the Playwright suite on SQLite. A MySQL / MariaDB database (`trucker_bill` in the first developer's `.env`) has not been migrated or seeded by the cleanup; run `migrate --seed` once and click through the pages before relying on it. |

## Suggested order of work

1. **P1:** define the product's domain, then name the end-user role and its permissions.
2. **S3, S8** (security.md): accounts and production defaults before any real server.
3. **Q2, Q3, Q4**, then the P2 and P3 rows.
