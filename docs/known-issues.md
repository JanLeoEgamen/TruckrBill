# Known issues, gaps & roadmap

Living list. Add a row when you find a problem you do not fix in the same change; delete the row (and log it in
[changelog.md](changelog.md)) when it is fixed. Security items (S numbers) live in [security.md](security.md).
Priority: **P0** fix before any real use · **P1** before go-live · **P2** next sprint · **P3** hygiene. Last review: 2026-12-11 (the trucking modules were added).

## Product / platform gaps

| ID | Pri | Gap | Evidence |
|---|---|---|---|
| P1 | **P2** | **The shell's end-user texts are still generic.** The *Customer* role (what a self-registered account gets) has no permissions; truckers are given the *Trucker* role by staff. Decide whether self-registration stays open. The landing page, the built-in FAQ and the built-in legal texts do not mention trucking, signatures or invoices yet. | `Role`, `welcome.blade.php`, `resources/support`, `resources/legal` |
| T1 | **P1** | **Business rules to confirm with the team** (the open questions of [plan.md](plan.md) §6): the BOS template's swapped VAT code columns, whether an on-screen signature is enough, how a second trip is priced. | `Bill::generate`, `BosExport` |
| T5 | **P1** | **Confirm with Finance:** is the check for the bill's total, or the total less withholding? The bill page and the dashboard's money figures show the total; no net amount is worked out (AppSheet did not either). | `Bill::amounts`, `Dashboard/Money` |
| T10 | **P1** | **Charges, to confirm with Finance:** the BOS lines for charges (one per charge, exempt codes, the bill's last profit center, a deduction in *Credit*) are our choice, not from the old template. Charges can also change on a bill already approved, invoiced, exported or paid: nobody is told or asked again, and the invoice or BOS entry is not corrected. | `BosExport::rows`, `BillController::addCharge` |
| T6 | **P2** | **Trucker tax data to fix** (as in the source spreadsheet): KVCT, MNTS and MPLS have no VAT code and no BOS code (the run skips them); LUCT and MTSM share BOS code `3008652`; every trucker has the corporate withholding code `WC160`, though sole proprietors normally take `WI160` (same 2%). | Master Data → Truckers |
| T2 | **P2** | **Not built yet:** a screen for second-trip uploads, a printable / PDF bill, reminder emails, reports, import of past trips and bills, page guides (`config/guides.php`) for the new pages. | [plan.md](plan.md) |
| T3 | **P2** | **A trucker is only emailed through a linked account** (Master Data → Truckers → Accounts) and only when email notifications are switched on. A company's contact email alone gets nothing. | `Notifier::work` |
| T4 | **P3** | Store data from the spreadsheets has broken characters in some addresses ("PARAÃ‘AQUE") and many rows without a customer number (skipped by the import: those stores cannot be used in an upload until added). | `ImportMasterData` |
| T7 | **P3** | **Truck types:** (a) a truck type corrected on a truck does not reach its open trips; reassign the trip to the same truck (the trucker confirms again). (b) The spreadsheet import matches types by name, so after a rename in the app a re-import adds the old name again and moves trucks back to it. |
| T8 | **P2** | **Phone photos can exceed PHP's upload limits.** The invoice takes up to 10 files of 8 MB each, but PHP's `upload_max_filesize` (2M on a default install) and `post_max_size` (8M) apply first, and a send over `post_max_size` gets a bare 413 page. Raise both on the server (and `client_max_body_size` on nginx), or shrink pictures in the browser before sending. | `bills/show`, php.ini |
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
| F20 | **P3** | **Branding covers the name and the logo only.** The email's *From* name is still `MAIL_FROM_NAME` / `APP_NAME` in `.env`. A logo is shown as uploaded, small, on light and on dark panels: a dark logo with no background can be hard to see on the dark ones, and it is cropped to a square with softly rounded corners (`object-cover`), so a wide wordmark loses its sides. Fix if it matters: a separate "dark" logo, a `MAIL_FROM_NAME` setting. | `Setting::brand`, `application-logo.blade.php` |
| F21 | **P3** | **Soft navigation is only partly covered by browser tests**: scroll restore and the full-load fallbacks are not. It is soft only for the sidebar and dashboard tiles: in-page links, form posts and the notification links still do a full load. | `resources/js/ui/soft-nav.js` |
| F17 | **P3** | The `notifications:prune`, `audit:prune` and `queue:prune-failed` jobs depend on the scheduler: locally `php artisan schedule:work`, on a server the one-line cron `* * * * * php artisan schedule:run`. Without it nothing breaks, the tables just grow. | `routes/console.php` |
| F13 | **P3** | If a module adds a live poll like the bell's (one cheap query per open page every ~1 s), ten open pages are ten queries a second. Fine for a small team; for hundreds of simultaneous users move to Laravel Reverb / SSE or cache the feed for 1–2 s on a Redis cache. | `ui/notifications.js` |
| F22 | **P3** | **The shell's tables load every row** (Users, Roles): fine for hundreds. A table that grows per row of trade must be paged by the server from the start (`ServerTable`, architecture.md). The Excel / PDF export is built in the browser from what the table holds. | `ServerTable` |
| F23 | **P3** | Mitigated: the signed-in user + roles are cached (`AuthCache`), so a warm request no longer pays the identification queries. What remains is a COLD request (after any write to those tables) and uncached page reads. With the database on another machine each is one round trip; only running the app next to its database removes it. | `php scripts/profile-endpoints.php --sql` |
| N6 | **P3** | **On a gradient colour theme the System Configuration tabs are drawn in a flat colour.** The gradient is painted only on a literal `.bg-accent` / `.bg-indigo-600` class (top of `app.css`), and those tabs use the `aria-selected:bg-accent` variant. Not seen in a browser and not changed. Fix: switch the literal class in `settings.js`, or add the variant's selector to the gradient rules. | `settings/index.blade.php`, `app.css` |
| N7 | **P3** | **The colour theme picker shows a dropdown under the swatches.** The `<select>` there is meant to be hidden (`sr-only`), but `autoEnhanceSelects` draws its own button for every `<select>`, so the choice appears twice. Fix: an opt-out in `ui/select-menu.js`, or hide the wrapper. | `settings/index.blade.php`, `ui/select-menu.js` |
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
| Q14 | **P3** | **The tests run on SQLite only** (PHPUnit and Playwright). The local MySQL database was migrated, seeded and imported on 2026-12-11 and the new list queries were run on it; the writing flows (upload, dispatch, billing) have not been run on MySQL. No Playwright spec covers the trucking pages yet. |

## Suggested order of work

1. **T1:** confirm the billing rules with the team, then try the app with real users.
2. **S3, S8** (security.md): accounts and production defaults before any real server.
3. **Q2, Q3, Q4**, then the P2 and P3 rows.
