# HTTP / AJAX API

> There is **no public REST/JSON API** (no `routes/api.php`, no tokens). Every endpoint is a session-authenticated
> web route. Pages are Blade views; the "API" is the set of AJAX calls those pages make (table feeds, drawer
> loads, form submits). Source of truth: `routes/web.php`, `routes/auth.php`, run `php artisan route:list`.
>
> `scripts/harness.php` fails if a route is missing from this file. Each route must appear as `` `METHOD /uri` ``.

## Conventions

| Topic | Rule |
|---|---|
| Auth | Session cookie (`web` guard). Every route is under `auth` + `profile.complete` unless marked *guest* / *public*. |
| CSRF | Required on every non-GET. `axios` (resources/js/bootstrap.js) sends `X-XSRF-TOKEN` automatically. |
| Authorisation | `permission:<name>` middleware declared in each controller's `middleware()` (Spatie). Missing permission → **403**. See [security.md](security.md). |
| Page vs feed | `GET /<resource>` returns the Blade page; the same URL with an AJAX request (`X-Requested-With`) returns the table feed (`skipPaging`, client-side paging) or, for the audit trail, the list HTML. |
| Success | `200 {"status":"success","message":"..."}` (`Controller::successResponse`). |
| Failure | `{"status":"failed","message":"..."}` with `404` (not found), `422` (business rule), `403` (not allowed) (`Controller::errorResponse`). |
| Validation | Laravel default `422 {"message":"...","errors":{"field":["..."]}}`. |
| IDs | Path `{id}` is numeric-only (`whereNumber`). |
| Deletes | Soft deletes (`deleted_at`) for users; roles are hard deleted when unused. |
| Uploads | `multipart/form-data`; images `jpeg,png,jpg,webp`, max **2 MB**. |
| Incomplete profile | A signed-in Google sign-up that has not finished `/complete-profile` gets a redirect there (JSON `403 Complete your profile first.` for AJAX) on every `auth` route except logout. |

A module added later documents its endpoints in its own section below, in the same table format.

## System configuration — permission `view settings` / `edit settings`

| Endpoint | Permission | Notes |
|---|---|---|
| `` `GET /settings` `` | `view settings` | Page (five tabs in one form; *Maps* posts `maps_enabled` / `maps_public_tracking` (`0` / `1`), `maps_style`, the pair `maps_center_lat` / `maps_center_lng`, and the live position options `maps_live`, `maps_live_public`, `maps_arrived` / `maps_started` (`0` / `1`), `maps_live_interval` (30 to 300 seconds), `maps_live_audience` (`staff` / `company`) and `maps_live_keep_days` (0 to 90) (see PUT); *Billing* posts `bill_run_day`, `bill_from_day`, `bill_to_day` (1 = Monday … 7 = Sunday), `bill_include_older` (`0` / `1`), `company_mode` (`switch` / `combined`, see security.md), `incident_contest_days`, `trip_archive_days` (0 to 3650; 0 = people archive trips by hand only) (0 to 30: how long the company can contest approved incident charges), and for our own trucks `internal_after_close` (`summary` / `bill` / `show`), the pay period of the summary `internal_pay_period` (`weekly` / `biweekly` / `monthly`) with `internal_pay_weekday` (1 to 7), `internal_pay_anchor` (`Y-m-d`) and `internal_pay_month_day` (1 to 28); tax rates are on the [Tax codes](#tax-codes--view-settings-page-and-feed-edit-settings-the-rest) page). Read only (no Save button) without `edit settings`. |
| `` `PUT /settings` `` | `edit settings` | **Multipart** (the form carries a file). Every key is optional and a caller that leaves one out changes nothing; a refused save stores nothing (the whole save is validated first). `app_name` (string, trimmed, 1–60), `app_logo` (file: **JPG / PNG / WebP only, ≤ 2 MB**, so SVG and GIF are 422; stored on the `public` disk under `branding/` with a generated name; the old file is deleted only after the new one is saved), `remove_app_logo` (`1`: back to the built-in mark; ignored when a new file is sent), `maps_enabled`, `maps_public_tracking` (`0` / `1`: maps anywhere / a map on the tracking link), `maps_style` (a MapLibre style address, **https only**, ≤ 300 characters; empty = the built-in OpenFreeMap style), `maps_routing` (`0` / `1`: draw the planned route along the roads) and `maps_router` (an OSRM style route address, **https only**, ≤ 300 characters; empty = `config('maps.router')`), `maps_center_lat` + `maps_center_lng` (where an empty map looks first; **both or neither**, -90 to 90 and -180 to 180; unlike the other keys these two are always validated, so a lone one is 422), `theme_accent` (a key of `config/themes.php`; anything else is 422), `notification_watchers[]` (ids of existing, non-deleted users who get a copy of notifications; the form always sends an empty entry so un-picking everybody saves "nobody"), `email_notifications` (`0` / `1`), `support_content` (Markdown, ≤ 15,000), `support_email` (≤ 120), `support_phone` (≤ 40, digits, spaces and `+ ( ) - .`), `support_hours` (≤ 120), `privacy_policy_content` / `terms_of_service_content` (Markdown, ≤ 15,000; empty or exactly the built-in text is stored as empty = follow the built-in file) and `privacy_policy_contact_email` / `terms_of_service_contact_email` (≤ 120). A value that did not change is not rewritten, so a page's "Last updated" only moves with a real edit. |

## Notifications — no permission (every query is scoped to the signed-in user)

A person's own in-app notifications; see [architecture.md](architecture.md) for who is told what. There is deliberately no permission: like the profile, a user can only ever read and change their own rows, and a notification they cannot act on simply has no link. Guests are redirected to login (401 for JSON).

| Endpoint | Permission | Notes |
|---|---|---|
| `` `GET /notifications` `` | — (own) | Page: the user's notifications, newest first, 20 a page (numbered pagination, `?page=N`; a page past the end redirects to the last), unread ones highlighted, *Mark all as read*. `?show=unread` lists only the unread. |
| `` `GET /notifications/feed` `` | — (own) | What the bell polls (about every second, only while the tab is visible; `Cache-Control: no-store`). Without `after`: `{"status":"success","unread":N,"latest_id":N,"items":[]}`. With `?after=ID`: also `items`, what arrived after ID, oldest first, at most 10: `{id, type, title, body, open_url}`. With `?recent=1` (the bell's panel was opened): also `recent`, the person's latest 6, newest first: `{id, title, body, open_url, unread, time}`. |
| `` `GET /action-stickers` `` | `view work-queue` | What the floating stickers draw (`Cache-Control: no-store`; keeps the flash message like the bell's feed). The signed-in person's own work queue, the same lines and counts as the dashboard card *Waiting for you*, approvals first: `{"status":"success","total":N,"stickers":[{key, icon, title, group, count, urgent, url}]}`. `icon` is a name ui/action-stickers.js draws as a line icon (never an emoji); `key` is `<Group>.<status>` (`Bills.for_manager`), `url` the list filtered to that status. A trucker account only counts its own company. |
| `` `GET /notifications/{id}/open` `` | — (own) | Marks the notification read (only the first time) and **redirects** to its `url`; a notification without a link, or whose url is not a local path (anything not starting with a single `/`), goes back to the list. **404** for an id that is not the caller's. |
| `` `POST /notifications/read-all` `` | — (own) | Marks all of the caller's unread notifications read with one UPDATE. Redirects to the list; `{status,message}` for an AJAX request. |

## Roles

| Endpoint | Permission | Notes |
|---|---|---|
| `` `GET /roles` `` | `view roles` | Page / table feed. |
| `` `POST /roles` `` | `create roles` | `name` (unique), `permissions[]` (ids that exist). **422** on `permissions` for one you do not hold yourself (security.md, *Privilege rules*). |
| `` `GET /roles/{id}/edit` `` | `edit roles` | JSON incl. assigned permissions, `is_protected` and `name_locked` (the name is read only). |
| `` `PUT /roles/{id}` `` | `edit roles` | **422** for protected roles (`Role::PROTECTED` = *Super Admin*), for renaming a name-locked role (`Customer`), and for a permission you do not hold (`permissions`). **403** when the role now holds one you do not. |
| `` `DELETE /roles/{id}` `` | `delete roles` | **422** if protected, name-locked, or still assigned to users. **403** when it holds a permission you do not. |

## Users

| Endpoint | Permission | Notes |
|---|---|---|
| `` `GET /users` `` | `view users` | Page / table feed (with role chips). |
| `` `POST /users` `` | `create users` | `first_name`, `last_name`, `email` (unique, deleted accounts included), `password` (≥8, `confirmed`), `roles[]` (≥1). **422** on `roles` for a role with access you do not have (*Super Admin*: only a Super Admin). The account is created with a complete profile. |
| `` `POST /users/invite` `` | `create users` | JSON `invites: [{email, role_id}]`, one row per person, no limit (sent as JSON so PHP's `max_input_vars` cannot cut a long list). Emails are lowercased; the same address twice is refused. `role_id` is **required** per row: a role whose access you have yourself. Stores one invitation per address (replacing an earlier one) and queues the emails in batches of 20, each with a one-time link `/register?invite=<token>` valid 7 days. Creates no account. Addresses that already have an account (deleted ones too) are skipped, up to 5 named in `message`; **422** when none is left, on a bad / missing list, or on `invites.N.email` / `invites.N.role_id`. Throttled 6/min. |
| `` `GET /invitations` `` | `create users` | `{invitations: [{email, details, resend_url, cancel_url}]}`: unused invites, expired ones too (kept 30 days), latest expiry first; an address that has an account meanwhile is left out. `details` = role, who invited, expiry. Both URLs are null for a role with access you do not have. |
| `` `POST /invitations/{id}/resend` `` | `create users` | New token (the old link stops working), 7 more days, emailed again; you become the sender. **404** when no longer pending, **403** for a role with access you do not have. Throttled 20/min (own counter). |
| `` `DELETE /invitations/{id}` `` | `create users` | Cancels the invite: its link stops working. Same 404 / 403. |
| `` `GET /users/{id}/edit` `` | `edit users` | JSON of one user (`first_name`, `last_name`, `name` = full name, `email`) + role ids. Only these columns: never the password hash, `remember_token` or `google_id`. |
| `` `PUT /users/{id}` `` | `edit users` | Password optional on update. **403** when the account has access you do not. **422** on `roles` for changing your own, or giving a role with access you do not have. Notifies the person when their roles changed (`role_changed`) or staff set a new password (`password_reset_by_staff`). |
| `` `DELETE /users/{id}` `` | `delete users` | Soft delete (drops the account's roles); **422** when deleting your own account or any Super Admin account; **403** when the account has access you do not. |

## Audit trail — permission `view audit-logs` (read only)

No route creates, edits or deletes an entry (`POST` / `PUT` / `DELETE` on these paths answer 405). Filters, shared by the page and the export, are validated (a bad one is a 422 / redirect with the error): `q` (≤100; matches description, record, person, email, action, message, IP), `event` (`auth` / `action` / `view` / `system`), `outcome` (`success` / `failed` / `denied` / `error`), `user` (id), `from`, `to` (`Y-m-d`).

| Endpoint | Permission | Notes |
|---|---|---|
| `` `GET /audit-logs` `` | `view audit-logs` | Page: newest first, a page at a time with a numbered pager and a "Showing x–y of z" line. Query: the filters above, plus `page` and **`per_page`** (one of **10 / 25 / 50 / 100**, default 25; anything else is a 422 / session error). A page past the end redirects to the last page. **With `X-Requested-With: XMLHttpRequest`** (what `pages/audit-logs.js` sends) the answer is only the list and pager HTML (`audit-logs/results.blade.php`, plus `data-export-url`); both answers carry `Vary: X-Requested-With`. |
| `` `GET /audit-logs/export` `` | `view audit-logs` | CSV of the filtered list, newest first, **at most 10 000 rows** (`text/csv`, `audit-log-YYYYMMDD-HHMMSS.csv`); cells starting with `= + - @` get a leading `'`. The export is itself logged (`audit-logs.export`). |
| `` `GET /audit-logs/{id}` `` | `view audit-logs` | One entry: who, when, result, the app's message, the record, what changed (before / after) and what was sent. **404** for an unknown id. |

## Trucking: forms, not AJAX

Trips and bills are ordinary pages and form posts: a success redirects back with a flash message, a refused business rule redirects back with an error (so the audit trail reads it as `failed`). A user without `view trips` / `view bills` sees **their own trucking company only** (`users.trucker_id`); another company's record answers **404**.

## Schedule upload — permission `upload trips`

| Endpoint | Notes |
|---|---|
| `` `GET /schedule` `` | Upload page. `?preview=<token>` shows the checked rows of an uploaded file. Without a preview it also lists the person's saved drafts; `&draft=<id>` (own drafts only) makes Submit use the draft up. |
| `` `GET /schedule/template` `` | CSV template download. |
| `` `POST /schedule/preview` `` | `file` (CSV, ≤ 2 MB, ≤ 2000 rows; needs `delivery_date`, `depot`, `plate_number`, `store_code`). Saves nothing: the rows are cached one hour per user. Repeated rows of one store are combined. |
| `` `POST /schedule/rows` `` | **Edit the preview in place.** `token`, optional `draft` (kept in the redirect), `rows` = `{line: {delivery_date, depot, plate_number, trip_number, store_code}}` for the changed rows only (other columns are ignored; each ≤ 100 characters, group ≤ 20), `remove` = list of lines. Rewrites the cached rows (a stop listed on several rows is ONE stop: an edit or a removal reaches its copies), checks again and redirects to `/schedule?preview=<token>` with a success message (`2 rows updated. 1 row still needs fixing.`). Refuses (error on `file`) a preview that expired or is another person's, and an edit that would leave no rows. Saves no trip. |
| `` `POST /schedule` `` | `token`. Re-checks, then saves every trip, or nothing when any row has a problem. Tells each outside trucker; a trip on an *Internal* trucker's truck is saved as *Confirmed* and priced from the salary matrix. |
| `` `POST /schedule/drafts` `` | `token` (a preview), optional `draft` (id of the draft it was opened from). **Save as draft**: keeps the rows as read (problem rows too; the check runs again on opening) under the file name. Updates the draft when `draft` is the sender's own, else adds one; at most 20 per person (422 `file` beyond that). Nothing is made. `upload trips`. |
| `` `GET /schedule/drafts/{id}` `` | Opens a draft: a new preview token, redirect to `/schedule?preview=<token>&draft=<id>`. 404 unless it is the signed-in person's own. |
| `` `DELETE /schedule/drafts/{id}` `` | Deletes a draft. 404 unless it is the person's own. |
| `` `GET /trips/new/stores` `` | JSON, `upload trips`. `q` (optional, words): up to 20 stores by name whose code, name, city or province contain every word, as `[{code, name, city, province}]`; no `q` gives the first stores. The Stores boxes of Add trip call it while typed in (200 ms after the last key); the stores table is thousands of rows, so it is never sent whole. Does not eat the flash message (`reflash`). `codes` (comma separated, at most 100, instead of `q`): the same fields for exactly those codes that exist, which is how the Stores boxes show the name under a pasted, restored or hand typed code. |
| `` `GET /trips/new` `` | **Add trip** form: delivery date, depot, truck, store codes (one box per code; sent as one hidden `store_codes`), and optional call time, group number, boxes, pieces, helper. |
| `` `POST /trips` `` | `delivery_date` (Y-m-d), `depot_id`, `truck_id`, `store_codes` (one per line or comma separated, ≤ 100, repeats combined), optional `call_time`, `trip_number`, `total_boxes`, `total_pcs`, `helper`. Builds the rows of a one-truck schedule and runs them through the same `ScheduleImport` checks and pricing as the CSV (unknown store: error on `store_codes`; the truck already has a trip that day: error on `truck_id`, an empty trip number is the next free one (2nd, 3rd trip of that truck that day), the same trip number is refused, and the very same stores of the same truck, depot and day are refused as a copy (`store_codes`)). Saves at once, tells the outside trucker, redirects to the new trip. |

## Trips

| Endpoint | Permission | Notes |
|---|---|---|
| `` `GET /trips` `` | `view trips` or `confirm trips` | Cards. Filters, all optional, junk is ignored: `status`, `search` (plate or trucker), `from` / `to` (delivery dates; **a visit with no query string at all opens on this week, Monday to Sunday**, so the page's pills read *From* / *Until*; any link that carries a filter, such as the work queue's `status=pending`, keeps every date, and the page's own links always send `from=&to=` empty for "all dates"), `depot` (id), `trucker` (id, staff only), `archived=1` (only the archived trips, any status; without it archived trips are left out of the list and of the status counts, and the page also gets the number for the *Archived* chip), `rate=none` (trips without a rate) or `rate=asked` (trips with a trucker's rate request nobody has answered: not declined or cancelled, not on a bill, or on one that is *Waiting for trucker* / *Returned*; `Trip::whereRateAsked`); both ignored without `view rates`. Without `view rates` (the depot) the cards carry no rate, basis or rate filter. |
| `` `GET /trips/{id}` `` | `view trips` or `confirm trips` | One trip: stops, progress, the actions this person has, and a **Map** card (the depot and the stores that have a pin, `MapPins::forTrip`; left out when maps are switched off or the trip is cancelled). |
| `` `GET /trips/{id}/signature` `` | `view trips` or `confirm trips` | The driver's signature (PNG, private disk). |
| `` `POST /trips/{id}/confirm` `` | `confirm trips` | Only from *Pending* (becomes *Confirmed*). Any other trip is refused, a trip dispatched without the trucker's answer (tagged *Not confirmed by trucker*) included: the truck is out, so there is nothing left to confirm (decided 2026-12-22). **A trip with no stops is refused too** (`trip` error "This trip has no stores yet, so it cannot be confirmed."), checked under the row lock; `confirm-many` leaves such trips out (they count as "moved on"). |
| `` `POST /trips/confirm` `` | `confirm trips` | `trips[]` (ids, at most 500). Confirms those still *Pending* in one update; the others, and another company's, are left as they are (the message counts them). None confirmed = an error. |
| `` `POST /trips/{id}/decline` `` | `confirm trips` | `reason`. From *Pending*. Clears a rate request note. Also logged in `trip_declines`, which a later reassign leaves alone. |
| `` `POST /trips/{id}/ask-rate` `` | `confirm trips` | `requested_rate` (₱1 to 1,000,000, `Trip::MAX_RATE`, 2 decimals), `reason`. A **note**: the trip keeps its status and rate and goes on (the trucker can still confirm or decline). From *Pending*, *Confirmed*, *Dispatched* or *Closed*, never a trip on a bill or on our own trucks; sending it again replaces the note. Tells whoever holds `adjust bills` and `view rates`. |
| `` `POST /trips/{id}/rate` `` | `manage trips` **and** `view rates` | `rate` (₱1 to 1,000,000, `Trip::MAX_RATE`, 2 decimals). Refused once the trip is on a bill, and on our own trucks (use `pay`). |
| `` `POST /trips/{id}/driver` `` | `confirm trips` or `manage trips` (a trucker only on its own company's trips) | `driver_id` (nullable: empty = no driver named; must be a *Driver* of the trip's company, not a helper). Only while *Pending*, *Confirmed* or *Dispatched*, and not on our own trucks (they use `/pay`). Changes that trip only: the truck's usual driver is untouched. |
| `` `POST /trips/{id}/reassign` `` | `manage trips` | `truck_id`. Back to *Pending*, repriced. To an *Internal* truck: *Confirmed*, priced from the salary matrix. |
| `` `POST /trips/{id}/cancel` `` | `manage trips` | `reason`, `stores?` (`cancelled` default, or `waiting`; else 422). The stops always stay on the cancelled trip as a record. With `waiting` each one is also copied to the waiting stops (no trip, same store, depot, date and remarks) and the toast links to *View waiting stops*. |
| `` `GET /trips/{id}/stops/find` `` | `manage trips` or `dispatch trips` | JSON. The suggestions of the *Add stop* box: the same search as `GET /trips/new/stores` (`?q=` words matched on code, name, city, province, 20 at most; `?codes=` exact lookup), for the depot too, who cannot upload trips. The trip is checked like any trip page (404 outside a trucker's company). |
| `` `POST /trips/{id}/stops` `` | `manage trips` or `dispatch trips` | `store_code`. Only *Pending* / *Confirmed*. |
| `` `DELETE /trips/{id}/stops/{stop}` `` | `manage trips` or `dispatch trips` | `how?` (`waiting` default: the stop goes to the waiting list; `removed`: it leaves the trip and is kept under *Sent away*, a soft delete; else 422), `note?` (max 500, kept with `removed`). |
| `` `GET /trips/{id}/stops/{stop}/documents` `` | `view trips` or `confirm trips` | The stop's file list as HTML (the trip page redraws it with this). |
| `` `POST /trips/{id}/stops/{stop}/documents` `` | `manage trips` or `dispatch trips` | AJAX: `document` (one file: jpg, png, webp, pdf, ≤ 8 MB) and `file_type_id?`. Only on a *Confirmed*, *Dispatched* or *Closed* trip. **A store whose sale type has file types** ([Stop files](#stop-files--view-settings-page-edit-settings-the-rest)) counts a file sent with a `file_type_id` of its sale type towards that type, up to its number (else **422** *Delivery receipt takes up to 2 files. Remove one first.*; a type of another sale type is *That kind of file is not asked for on this store.*); a file sent **without** one is a file of no kind (a Cancelled store's proof): up to 10, and it never counts as one of the named files. A store with no kinds set ignores `file_type_id`. `{status,message}`. |
| `` `GET /trips/{id}/stops/{stop}/documents/{document}` `` | `view trips` or `confirm trips` | The file (private disk, shown inline); with `?download=1` it is sent as an attachment (the *Download* button of the *Files and note* window). |
| `` `DELETE /trips/{id}/stops/{stop}/documents/{document}` `` | `manage trips` or `dispatch trips` | AJAX. Only on a *Confirmed*, *Dispatched* or *Closed* trip. Once the trip is billed only `manage trips` (else **422**). |
| `` `GET /trips/unassigned` `` | `manage trips` | Stops waiting for a truck. Optional `depot` (id), `search` (store name or code), `kind` (`backload` = came back from a closed trip, `unassigned` = the rest; anything else = both), `view=sent` (the stops *sent away* instead of the waiting ones, newest first, each with where it went, who, when and the note). The page lists only stops with no trip AND no `disposition`. No map (removed 2026-12-22). |
| `` `POST /stops/{id}/assign` `` | `manage trips` | `trip_id` (same depot). |
| `` `POST /stops/dispose` `` | `manage trips` | `stops[]` (ids, at most 300), `how` (`transpotify` = another logistics app takes it, `returned` = back to the farm), `depot_id` (required for `returned`, an existing depot; ignored for `transpotify`), `note` (optional, 500). Marks the stops still waiting (no trip, not already sent away) as sent: they leave the waiting list and stay on record with who and when. Others are left alone and counted; none taken is an error. Nothing is sent to Transpotify. |
| `` `POST /stops/undispose` `` | `manage trips` | `stops[]`. Puts sent-away stops back in the waiting list and clears where they went. |
| `` `POST /stops/assign` `` | `manage trips` | `trip_id`, `stops[]` (ids, at most 300). Puts those still waiting, of the trip's depot, on a *Pending* / *Confirmed* trip and reprices it once; the others are left as they are (the message counts them). None moved is an error. |
| `` `POST /trips/{id}/dispatch` `` | `dispatch trips` | `signature` (PNG data URL, checked by its bytes). From *Confirmed*, or from *Pending* when `without_confirmation` is also sent (the depot's tick box): the trip is then tagged `dispatched_unconfirmed` and the company is told (`trip_dispatched_unconfirmed`). Without the tick a *Pending* trip is refused (422-style `trip` error, nothing saved). |
| `` `POST /trips/{id}/results` `` | `dispatch trips` | `results[stopId]` = `served` / `backload` / `cancelled` (`Trip::RESULTS`; anything else is a 422), `remarks[stopId]`. May cover only some stops. **Closes the trip itself when, after saving, every stop has a result and `closeBlocker()` finds nothing in the way** (the same checks as `/close`: driver started, every Cancelled stop noted, every Served stop with its file): flash `success` "Every store is answered, so the trip is closed.", `celebrate` = `trip-closed` and the backload toast link, exactly as `/close`. When all are answered but something is missing, the answers are kept, the trip stays *Dispatched* and `success` reads "Delivery results saved. The trip is not closed yet. <what is missing>" (never an error). Fewer answers than stops: only saved. `pages/trip.js` posts this form when the last radio is answered, after the same "Close this trip?" question as the Close trip button (none when the button is off). |
| `` `POST /trips/{id}/close` `` | `dispatch trips` | **Refused until the driver has pressed *Start trip*** (`Trip::awaitsStart`: the trip has a driver, `started_at` is empty and the *Start trip button* setting is on; with no driver or the button off the rule is off), before anything is saved. Optional `results` / `remarks` as above, saved first; then every stop needs a result (the checks live in `TripController::closeBlocker()`, shared with `/results`), and **every Served stop needs at least one file** (`StopDocument::servedWithout`; a backload or a cancelled store needs none), **and every Cancelled stop needs a note** (`remarks`; "Write a note for every Cancelled store first. Missing: …"), else `trip` error "Upload a file for every Served store first. Missing: …" and nothing is kept. A backload becomes a new waiting stop; **a cancelled stop stays on the trip as a record, goes nowhere else, and is left out of the trip's rate** (`Trip::dropCancelledFromRate`: the highest stored rate of the stops that were not cancelled, none left = no rate; our own trucks are priced again from the salary matrix, which skips it; a rate a person set stays). On our own truck the *after close* setting is copied onto the trip (`pay_mode`). |
| `` `POST /trips/{id}/pay` `` | `manage trips` or `dispatch trips` | Our own trucks only, not once billed or cancelled: `driver_id` (a driver of that trucker), `helper`, and with `manage trips` `driver_pay` + `crew_pay` (ignored otherwise). |
| `` `POST /trips/{id}/share` `` | `share trips` | Makes the trip's tracking link; a second call keeps it. Refused on a *Cancelled* trip and once the link would already have ended. A trucker account: own company only. |
| `` `DELETE /trips/{id}/share` `` | `share trips` | Turns the link off. A new one gets a new address. |
| `` `POST /trips/{id}/archive` `` | `archive trips` | Hides a trip, **in any status**, from the Trips list: sets `archived_at` / `archived_by` (a flag, the status does not change). Refused (422 `trip`) only when it is already archived (re-checked under the row lock). The daily run is the stricter rule (`Trip::archivable`: finished trips only). A trucker account: own company only (404 for another's), and it does not hold the permission. |
| `` `POST /trips/{id}/unarchive` `` | `archive trips` | Brings an archived trip back (`archived_at` empty, `unarchived_at` set, so the daily run leaves it alone). |
| `` `GET /track/{token}` `` | **public** | The trip followed by its link (40 characters), `throttle:60,1`. Status (*Scheduled* / *Confirmed* / *On the road* / *Completed* / *Cancelled*), plate, truck type, depot, date, call time, departure and completion time, each store with city, province and *Waiting* / *Delivered* / *Not delivered* (no store once cancelled). Also, when *Show maps* and *Map on the tracking link* are both on and the trip is not cancelled, the **store pins** as JSON in `data-pins` (stop number, store name, latitude, longitude, result, whether the pin is only approximate): **never the depot**. With *Show it on the tracking link* on as well, `truck` holds the last place **rounded to about 100 m** and when, only while the trip is *Dispatched* and **never a trail** (the page refreshes itself every minute; there is no polling endpoint). **404** for an unknown or turned off link, and 7 days after the trip is completed or cancelled. |

## Maps — no routes of their own

Maps add no endpoint: the data travels on the pages above.

- **Settings** (`PUT /settings`, `edit settings`): `maps_enabled`, `maps_public_tracking`, `maps_style`, `maps_routing`, `maps_router`, `maps_center_lat`, `maps_center_lng` (see System configuration). Read through `Setting::maps()`, which falls back to `config/maps.php` for an empty or invalid value.
- **Live position** (`Setting::live()`; every part is off until an admin turns it on, and all of it is off while *Show maps* is off): the driver's phone posts to `POST /driver/trips/{id}/position` and `POST /driver/stops/{id}/arrived` (driver pass table above); staff read `GET /trips/{id}/position`. The trip page also carries the same truck and trail in `data-pins` (`truck`, `trail`).
- `GET /trips/{id}/position` (`view trips` or `confirm trips`, same scope as the trip: a trucker gets 404 for another company's trip): JSON `{status, onRoad, truck: {lat, lng, at (ISO 8601)} | null, trail: [[lng, lat], ...]}` (the latest 300 points, oldest first), `Cache-Control: no-store, private`. **404** unless *Show maps* and *Record truck position* are on and the viewer may watch (staff, i.e. anyone with `view trips`; a trucker account only when *Who sees the truck* is *Staff and the trucker's own company*). The trip page's map polls it every interval while the tab is visible and the trip is on the road; it calls `reflash()` so the poll cannot eat a flash message.
- Console: `php artisan trips:archive [--days=N]` archives the finished trips (`Trip::archivable`) delivered more than N days ago (default: *Archive finished trips after* (days) in System Configuration, Billing tab; 0 = off, and the command says so), skipping a trip a person brought back; scheduled daily at 03:40.
- Console: `php artisan positions:prune [--days=N]` deletes points older than the days kept (default: the setting; at least 1), scheduled daily at 03:30, and runs while live position is off too.
- **Pins** (`PUT /stores/{id}`, `PUT /depots/{id}`, `edit masterlists`): `latitude`, `longitude`; the add and edit forms draw a map to drop the pin on when maps are on (`masterlists/partials/pin-picker`).
- **Trip page and tracking link:** the pins are one JSON in a `data-pins` attribute of `<x-trip-map>`: `{stops: [{n, name, lat, lng, result, rough}], depot: {name, lat, lng}|null, missing: N}`. The depot is only in the signed-in trip page.
- **Command** `php artisan truckrbill:geocode [--limit=N] [--retry] [--dry-run]`: asks Nominatim (about one request a second) for the stores with no pin, address first, then the city; see [architecture.md](architecture.md).

## Approval matrix — permission `manage approvals`

Who gives each approval (security.md, *Approval matrix*). Ordinary page and form posts (a success redirects back with a flash message, a refusal redirects back with an error). Levels: `bill_first`, `bill_final`, `bill_check`, `incident_approve`, `incident_validate`, `incident_charge`, `adjustment_first`, `adjustment_final` (`App\Support\Approvals::LEVELS`).

| Endpoint | Notes |
|---|---|
| `` `GET /approvals` `` | One card per level with a checkbox per **eligible** staff account (one that holds the level's `... approvals` permission and the view permission of its flow; a trucker company account and a deleted one never), the people now on it ticked. A person picked who lost the permission is named in an amber line and dropped when the card is saved. A level the viewer does not give themselves is shown read only. |
| `` `PUT /approvals/{level}` `` | `users[]` (ids): the WHOLE list of that level (people not listed are taken off). **404** for an unknown `level`; **403** unless the person holds that level themselves (a Super Admin holds every level), so nobody hands out an approval they cannot give. Ids that are not eligible are ignored. Takes effect at once, also for bills and reports already waiting. |

## Announcements — permission `send announcements`

Ordinary page and form posts (a success redirects back with a flash message, a refusal redirects back with an error).

| Endpoint | Notes |
|---|---|
| `` `GET /announcements` `` | The form and the history (10 a page, newest first). |
| `` `POST /announcements` `` | `title` (≤ 160), `message` (≤ 500), `audience` (`all` / `roles`), `roles[]` (required for `roles`), `send_at?` (`Y-m-d\TH:i`, in the future). Queued (`DeliverNotification`, kind `announcement`, delayed to `send_at`); reaches the bell of each person and their email when email notifications are on. Never the sender, never a deleted account. |
| `` `DELETE /announcements/{id}` `` | Cancels one that was not sent yet (soft delete); a sent one answers with an error on `announcement`. |

## Crew pay — permission `view crew-pay`

| Endpoint | Notes |
|---|---|
| `` `GET /crew-pay` `` | Pay per driver and helper of the closed internal trips marked for the pay summary. `from` / `to` (delivery dates) and `period` (`weekly` / `biweekly` / `monthly`, else the setting); without `from` the last pay period that is over, without `to` the end of the period that holds `from`. |
| `` `GET /crew-pay/download` `` | The same days as an Excel file. |

## My Drivers — permission `manage drivers`, the account's own company only

| Endpoint | Notes |
|---|---|
| `` `GET /my-drivers` `` | The drivers and helpers of `users.trucker_id`, with the plates each usually drives. An account with no company gets the page with an explanation and nothing else. |
| `` `POST /my-drivers` `` | `name` (required), `role` (`Driver` / `Crew`), `mobile`, `email`. The company is the account's and the code is made by the app (`<company code>-D001`); either one in the request is ignored. 403 for an account with no company. |
| `` `PUT /my-drivers/{id}` `` | The same fields. 404 for another company's driver. |
| `` `DELETE /my-drivers/{id}` `` | Soft delete. Refused (redirect with an error) while the driver is a truck's usual driver. 404 for another company's driver. |
| `` `POST /my-drivers/link` `` | Makes the company's **driver login link** (a 40 character token in `driver_links`), or replaces it: the old address stops working at once, phones already signed in stay signed in. 403 for an account with no company. |
| `` `DELETE /my-drivers/link` `` | Turns the link off (nobody new can sign in; signed-in phones stay). |
| `` `POST /my-drivers/sign-out` `` | Signs every driver of the company out on every phone (`driver_pins.session_version` + 1). Their PINs keep working. |
| `` `PUT /my-drivers/{id}/pin` `` | `pin`: exactly 6 digits (`DriverPass::PIN_LENGTH`), not an easy one (`000000`, `123456`, `654321`, `123123`, `121212`: `DriverPass::weak`). Gives the driver a sign in, or changes it (which signs every phone of that driver out) and clears a lock. Stored hashed (sign in) and encrypted (so *Show PIN* can read it), never flashed back. Refused for a helper (role *Crew*). 404 for another company's driver. |
| `` `POST /my-drivers/{id}/pin/reveal` `` | The saved PIN of one driver, for the *Show PIN* button: `{status: "success", pin}` with `Cache-Control: no-store`. 404 `{status: "failed", message}` when there is no saved copy (a PIN given before the copy existed, access off, a helper) or the driver is another company's. |
| `` `POST /my-drivers/pins/generate` `` | A random PIN (6 digits, never an easy one) for every *Driver* of the company that has no sign in; drivers that already have one keep it and stay signed in. Redirect with a success count, or an error when nobody needs one. |
| `` `DELETE /my-drivers/{id}/pin` `` | Turns that driver's sign in off and signs their phones out. |
| `` `POST /my-drivers/{id}/unlock` `` | Lets a locked driver try again (after five wrong PINs). |

## Driver pass — **public** (no account: the company's link plus the driver's PIN)

A driver is not a user. The company's page lists the drivers who have a PIN, the driver taps their name and types the PIN, and the phone keeps an encrypted cookie (`truckrbill_driver`, 30 days). Every reply is `Cache-Control: no-store, private`, `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: no-referrer`. Nothing here is audited (there is no user); *My Drivers* shows the last sign in and a lock.

| Endpoint | Notes |
|---|---|
| `` `GET /driver-login/{token}` `` | The company's page (`throttle:60,1`): its name and the drivers that have a PIN, as a short name ("Juan C."; the driver's code is added when two are the same). **404** for an unknown or turned off link and for a deleted company. A phone already signed in for this company is sent to `/driver`. |
| `` `POST /driver-login/{token}` `` | `driver` (id) and `pin` (exactly 6 digits), `throttle:20,5` per phone. A name that is not on the list (another company, a helper, a deleted or switched off driver) answers like a wrong PIN. Five wrong PINs in a row lock that driver for 15 minutes (the right PIN is refused too; the trucker can unlock). Success sets the cookie and redirects to `/driver`; a refusal redirects back with a flashed error and the name, never the PIN. |
| `` `GET /driver` `` | The signed-in driver's own trips: confirmed ones from today on (cancelled ones too, marked), any that are out, and completed ones of the last 14 days (at most 60), each with plate, truck type, depot, call time and its stores in order (name, address, city, province, *Delivered* / *Not delivered*, an "Open in Maps" link). Never a rate, pay, helper, signature, file or note. **401** with a short explanation when the phone is not signed in. The phone's cookie is checked in one query: the PIN must still be on with the same version, the driver must still be a *Driver* of a company that is not deleted, and it must be under 30 days old. |
| `` `POST /driver/sign-out` `` | Forgets the phone's cookie and goes back to the company's page. |
| `` `POST /driver/trips/{id}/position` `` | the driver's cookie (public) | JSON `latitude`, `longitude`, optional `accuracy` (metres); `throttle:60,1`. The phone's page sends it about once per interval after *Start driving*. Saves a point of the driver's **own** trip while it is *Dispatched* (a point sooner than half the interval after the last one is ignored: `saved:false`); with *Keep the trail* at 0 days the older points of the trip go. Answers `{status, message, saved, every}`; a refusal carries `stop:true` (**401** not signed in, **403** live position or maps off, **409** not the driver's trip or not on the road) so the phone ends its watch, and a position that cannot be read is **422** with `stop:false`. |
| `` `POST /driver/trips/{id}/started` `` | the driver's cookie (public) | *Start trip*. A plain form post (`latitude` / `longitude` optional, filled in by the page's script): keeps `started_at` and the place on the driver's own trip that is *Dispatched* and not started yet; the first press stands; a bad place is dropped and the time kept. Redirects to `/driver`; with `maps.started` off it only flashes a notice. Throttled `30,1,driver-live`. |
| `` `POST /driver/stops/{id}/arrived` `` | the driver's cookie (public) | *I arrived*. A plain form post (`latitude` / `longitude` optional, filled in by the page's script): marks a stop of the driver's own trip on the road that has no result and no arrival yet; the first press stands; a place that makes no sense is dropped and the time kept. Redirects to `driver.trips` by name (flash `driver_notice` when the button is off). `throttle:30,1`. Needs *Show maps* and *I arrived button*. |

## Billing adjustments — permissions `view adjustments`, `request adjustments`, and the matrix levels `adjustment_first` / `adjustment_final`

A trucker asks for a positive or negative amount to be carried onto its **next** bill because of an earlier bill or trip. **The flow** (`billing_adjustments.status`): the trucker files it (*For Approver 01*, `for_first`), Approver 01 sends it on (*For Approver 02*, `for_final`) or turns it down, Approver 02 sets the **final** amount and approves it (*Approved*) or turns it down (*Turned down*). An approved request becomes ONE bill charge with no bill yet (`bill_charges.adjustment_id`), and the weekly run (`Bill::generate`) puts it on a bill of that trucker, once. **Approver 01 and 02 are people of the [approval matrix](#approval-matrix--permission-manage-approvals)** (Gate abilities `approve-first adjustments`, `approve-final adjustments`, checked with `can:` / `any-ability:`; a Super Admin always passes). Without `view adjustments` or an approval an account only reaches its own company's requests; another company's is a **404**. "Any adjustment ability" = `view adjustments`, `request adjustments`, `approve-first adjustments` or `approve-final adjustments`. Ordinary page and form posts (a success redirects with a flash message, a refusal redirects back with an error in `adjustment`).

| Endpoint | Permission | Notes |
|---|---|---|
| `` `GET /adjustments` `` | any adjustment ability | Cards, newest first, 20 a page. Filters, all optional: `status` (`for_first` / `for_final` / `approved` / `rejected`), `type` (`positive` / `negative`), `search` (bill number or trucker), `trucker` (id, staff only). Someone who views, or gives either approval, sees every company; a trucker account only its own. |
| `` `GET /adjustments/create` `` | `request adjustments` | The form. `?bill={id}` picks the bill (the bill page links here). **403** for an account with no company (a Super Admin has the permission and none). |
| `` `POST /adjustments` `` | `request adjustments` | `bill_id` (one of the company's bills that is not *Archived*), optional `trip_id` (a trip **on that bill**), `type` (`positive` adds to the next bill, `negative` takes off it), `amount` (above zero, 2 decimals, ≤ 99,999,999; no sign: the type is the sign), `explanation` (≤ 2000). Saved *For Approver 01*; 422 `adjustment` for another company's or a disapproved bill, or a trip that is not on the bill. Tells the `approve-first adjustments` people (`adjustment_requested`), nobody else. Redirects to the request. |
| `` `GET /adjustments/{id}` `` | any adjustment ability | The request, the two approvals (who said what and when), the final amount, and for an approved one where it went (*Waiting for the next billing run* or the bill it is on). |
| `` `POST /adjustments/{id}/first` `` | `approve-first adjustments` | `decision` (`approve` = send it to Approver 02 / `reject`), `note` (≤ 1000, **required** to reject). Only on a *For Approver 01* request (422 `adjustment` once it moved on). Approve tells the `approve-final adjustments` people (`adjustment_to_final`); reject tells the company why (`adjustment_decided`) and ends it. |
| `` `POST /adjustments/{id}/final` `` | `approve-final adjustments` | `decision` (`approve` / `reject`), `amount` (**the final amount**, required to approve: above zero, 2 decimals; it need not be the requested one, and it is the only one applied), `note` (≤ 1000, required to reject). Only on a *For Approver 02* request, so never before Approver 01. Approving makes the waiting bill charge (signed by the type, booked to the **GL account of System Configuration → Billing → Billing adjustments**; 422 `adjustment` while none is set, rejecting still works). Tells the company the final amount, and the amount it asked for when it differs (`adjustment_decided`), and sets the `celebrate` key `adjustment-approved`. Final: a second answer is refused. |

**Elsewhere:** `GET /bills/{id}` shows a *Request an adjustment* button to a company account, a card listing the requests about the bill, and the approved amount as a charge (*Billing adjustment #n*, with a link). **`DELETE /bills/{id}/charges/{charge}` refuses a charge that came from an adjustment** (422 `bill`): taking it off would lose what Approver 02 decided. A disapproved bill hands its adjustment charge to the trucker's next bill (`Bill::carryAdjustmentCharges`).

## Incidents

**Approve, validate and charge need two keys: the permission `incident-approve approvals` / `incident-validate approvals` / `incident-charge approvals` AND a place in the [approval matrix](#approval-matrix--permission-manage-approvals)** (a Super Admin always passes). The names in the Permission column below (`approve incidents`, `validate incidents`, `charge incidents`) are the Gate abilities that answer both keys, checked with `can:` (or `any-ability:`); a missing one is a **403** as before.

Problems on a trip. Without `view incidents` an account only reaches its own company's; another company's is a **404**. "Any incident permission" = `view incidents`, `report incidents`, `approve incidents`, `contest incidents`, `validate incidents`, `resolve incidents` or `charge incidents`. **The flow** (`incidents.status`): the depot files a report (*Pending*, *Awaiting approval*), a depot head approves it (*Open*) or turns it down (*Turned down*), the company is told and may contest it once, **Logistics validates it** (`validated_at`: it stands, a contest is denied) or **withdraws it** (*Withdrawn*, a contest is accepted), and then **a manager adds the bill charges** (`charged_at`; there is no way to wave a validated report off: it stays on the manager's list until a charge is entered). A pending or turned down report is a **404** for a company account (list, page, photos, trip page). A trucker account cannot file one (see [architecture.md](architecture.md)).

| Endpoint | Permission | Notes |
|---|---|---|
| `GET /incidents` | any incident permission | Cards, newest first, 20 a page. Filters, all optional: `status` (`pending` / `open` / `resolved` / `rejected` / `withdrawn`, or `to_validate` = approved, not validated, and the company's time is over or it contested, `to_charge` = validated and not yet charged, `contestable` = approved and the company can still contest; the work queue links to these), `type`, `search` (plate or trucker), `from` / `to` (day it happened), `trucker` (id, staff only). A company account never gets a pending or turned down report. |
| `GET /incidents/{id}` | any incident permission | One incident. |
| `GET /incidents/{id}/photos/{file}` | any incident permission | A photo (private disk); `file` counts from 0. |
| `POST /trips/{id}/incidents` | `report incidents` | `type` (`accident`, `breakdown`, `delay`, `damaged`, `missing`, `other`), `happened_at` (not in the future), `description` (≤ 2000), optional `store_id` (a store on the trip), `location` (≤ 200), `photos[]` (≤ 5, `jpg,png,webp`, ≤ 8 MB each). Only a *Dispatched* or *Closed* trip (decided 2026-12-23: from dispatch onwards). The report is filed *Pending*: only the `approve incidents` holders (the depot head) are told (`incident_filed`). Given to the Depot and Depot Head, not to Logistics, Manager or the Trucker. |
| `POST /incidents/{id}/approve` | `approve incidents` | Approves a *Pending* report (422 `incident` if it is already decided or the approver filed it). Sets *Open*, `approved_by` / `approved_at` and `contest_until` = now + *Time to contest* (System Configuration, Billing; 0 = none). Tells the company (with the date it can contest until, `incident_reported`), the `validate incidents` holders (`incident_approved`) and who filed it (`incident_decided`). |
| `POST /incidents/{id}/reject` | `approve incidents` | `reason` (≤ 500). Same refusals. The report becomes *Turned down*; the company is never told, who filed it is. |
| `POST /incidents/{id}/files` | `validate incidents` | `files[]` (1 to 10, `jpg,png,webp,pdf`, ≤ 8 MB each): Logistics attaches photos or PDFs to an **approved** report (not pending, turned down or withdrawn; 422 `incident` otherwise, or past 10 files in all, and a refusal keeps no file on disk). Stored as `incidents.files` (`{path, name}`). |
| `GET /incidents/{id}/files/{file}` | any incident permission | An attached file (private disk), company check as for photos; `file` counts from 0. |
| `POST /incidents/{id}/validate` | `validate incidents` | `decision` (`validate` = the report stands, a contest is *denied*, `contest_until` ends / `withdraw` = the report is *Withdrawn*, a contest is *accepted*, its waiting charges are deleted), `note` (≤ 1000, required to withdraw), optional `files[]` (≤ 10, `jpg,png,webp,pdf`, ≤ 8 MB each; attached with the decision, a refused decision keeps no file). Only on an approved report, and only once the company's time to contest is over or a contest is open (422 `incident` otherwise); refused if the validator filed the report; final. Tells the company and who filed it (`incident_validated`), and on *validate* the `charge incidents` holders (`incident_to_charge`). |
| `POST /incidents/{id}/resolve` | `resolve incidents` | `resolution` (≤ 1000). From *Open* (never from *Pending*). |
| `POST /incidents/{id}/reopen` | `resolve incidents` | From *Resolved*; clears the resolution. |
| `` `GET /incidents/{id}/contest/photos/{file}` `` | any incident permission | A photo of the contest (private disk), company check as above; `file` counts from 0. |
| `` `POST /incidents/{id}/charges` `` | `charge incidents` | `kind`, `amount`, `remarks?` (no account to pick: the charge is named after, and booked to, the **GL account of System Configuration → Billing → Incident reports**, 422 `incident` while none is set). Only on a **validated** report (else 422 `incident`). The run or `Bill::applyIncidentCharges` puts it on the bill (at once when the trip is on a bill already). Refused if the trip was cancelled or is another company's now. Marks the report charged (`charged_at`); removing its last charge makes it the manager's again. |
| `` `DELETE /incidents/{id}/charges/{charge}` `` | `charge incidents` | Withdraws a charge; also takes it off its bill. |
| `` `POST /incidents/{id}/contest` `` | `contest incidents` | The account's own company only (others 404, staff 403). `reason` (≤ 1000), `photos[]` (≤ 5, `jpg,png,webp`, ≤ 8 MB). Once per incident (a unique key), and only on an approved, not yet validated report while `contest_until` has not passed. While it is open (and until Logistics validates) no bill takes the report's charges. Tells the `validate incidents` holders (`incident_contested`). |


## Bills

Each button of a bill is `POST /bills/{id}/<step>`. The permission depends on the step **and the bill's status** (`App\Support\BillFlow`); a step that does not fit the status redirects back with an error.

| Endpoint | Permission | Notes |
|---|---|---|
| `` `GET /bills` `` | `view bills` or `confirm bills` | List with a count per status. Optional `status`, `search`, `trucker` (id, staff only), `since` / `until` (dates of the billed trips). |
| `` `GET /bills/{id}` `` | `view bills` or `confirm bills`, or a staff bill permission | Trips, amounts, history, the buttons this person has. |
| `` `GET /bills/{id}/print` `` | same as the bill | The billing statement as a page that opens the print window: trips, then VATable / VAT-exempt amount, VAT, charges, withholding, total and adjustment, with the bill's own tax codes and rates. Under them *Confirmed by* (the trucker), *Checked by* (1st approval) and *Approved by* (2nd approval): name and time from the bill's history, empty until pressed and again after a return or resubmit. |
| `` `GET /bills/{id}/pdf` `` | same as the bill | The same statement as an A4 PDF download (`Billing_<number>.pdf`). |
| `` `GET /bills/{id}/excel` `` | same as the bill | The same statement as an Excel download (`Billing_<number>.xlsx`), amounts as numbers. |
| `` `GET /bills/{id}/invoice-file/{file?}` `` | same as the bill | One file of the uploaded sales invoice (private disk): `file` is its position, 0 when left out. |
| `` `GET /bills/{id}/documents/{document}` `` | `view bills` or `confirm bills` | A store's file of a trip on this bill (inline). **404** for another company's bill or a file of a trip not on it. No trip permission needed. |
| `` `GET /bills/{id}/documents/{document}` `` | same as the bill | One file a store gave on a trip of this bill (private disk, shown inline). |
| `` `POST /bills/generate` `` | `generate bills` | `from` (optional date, empty = however old) and `to` (date, not in the future): bill the closed, unbilled trips delivered between them. The page prefills the days set in System Configuration; with older trips switched off it also asks for `from` and warns about closed trips older than that. |
| `` `GET /bills/bos-export` `` | `process bills` | Excel file for BOS of the bills in *For process*. |
| `` `GET /bills/rfp` `` | `process bills` | One box per bill without an RFP number (*For process*, *For release*, *For closing*, *Closed*), by bill number as in the BOS file, at most 200. |
| `` `POST /bills/rfp` `` | `process bills` | `rfp[<bill id>]` (≤ 60 characters, at most 200); empty ones are skipped, a number already there is not replaced. A *For process* bill moves to *For release*; one notification covers all of them. |
| `` `POST /bills/{id}/confirm` `` | `confirm bills` | Waiting for trucker → For 1st approval. |
| `` `POST /bills/{id}/approve` `` | `approve-first bills` (matrix level *1st approval of a bill*) | → For 2nd approval. Refused (422 `bill`) to whoever changed the bill: a rate, trips taken off, the adjustment, or a resubmission in its history (`Approvals::blockedOnBill`). |
| `` `POST /bills/{id}/final-approve` `` | `approve-final bills` (matrix level *2nd approval of a bill*) | → For check. Same refusal as above. |
| `` `POST /bills/{id}/check` `` | `check bills` (matrix level *Check of a bill*) | → Awaiting SI. Same refusal as above. |
| `` `POST /bills/{id}/invoice` `` | `confirm bills` | `si_number`, `invoice[]` (1 to 10 files, each jpg / png / webp / pdf ≤ 8 MB) → For process. |
| `` `POST /bills/{id}/process` `` | `process bills` | `rfp_number` (required, ≤ 60) → For release. |
| `` `POST /bills/{id}/release` `` | `process bills` | → For closing. |
| `` `POST /bills/{id}/receive` `` | `confirm bills` | → Closed. |
| `` `POST /bills/{id}/request-adjustment` `` | `confirm bills` | `reason`. Only while *Waiting for trucker* → Returned. |
| `` `POST /bills/{id}/disapprove` `` | the ability of the bill's stage (`approve-first bills`, `approve-final bills`, `check bills`) or `adjust bills` on a *Returned* bill | `reason` → Archived; its trips are released. At an approval stage it is refused to whoever changed the bill, like an approval. |
| `` `POST /bills/{id}/resubmit` `` | `adjust bills` | `reason`. Returned → Waiting for trucker. |
| `` `POST /bills/{id}/return-invoice` `` | `process bills` | `reason`. For process → Awaiting SI. |
| `` `POST /bills/{id}/not-received` `` | `confirm bills` | `reason`. For closing → For release. |
| `` `POST /bills/{id}/trips/{trip}/rate` `` | `adjust bills` | `rate` (₱1 to 1,000,000, `Trip::MAX_RATE`, 2 decimals). Only a *Returned* bill or one *Waiting for trucker*. It also answers the trucker's rate request on that trip: a different amount accepts it (the trip's basis reads *Trucker's request, accepted on the bill* when it is the amount asked for), the same amount keeps the rate (*Rate request kept* in the history); either way the request is cleared. The same amount with no request is refused. |
| `` `DELETE /bills/{id}/trips/{trip}` `` | `adjust bills` | Only a *Returned* bill; the trip can be billed again. |
| `` `POST /bills/{id}/adjustment` `` | `adjust bills` | `adjustment_amount`, `adjustment_remarks`. Recorded beside the total. |
| `` `POST /bills/{id}/charges` `` | `adjust bills` | `gl_account_id` (a GL account), `kind` (`add` / `deduct`), `amount` (0.01 to 99,999,999, 2 decimals), optional `remarks` (≤ 255). Any status. No tax; refused if the total would go below zero. |
| `` `DELETE /bills/{id}/charges/{charge}` `` | `adjust bills` | Any status. |

## Master data — `view masterlists` (page and feed), `edit masterlists` (the rest)

AJAX CRUD like Users and Roles. **Stores and Depots** also take `latitude` (-90 to 90) and `longitude` (-180 to 180), both optional, 422 outside the range; the server keeps `geo_source` itself (`manual` when a pin is new or moved, empty when it is cleared, unchanged when the same pin is saved again), never the request. The feed sends text unescaped (`pages/masterlists.js` escapes it). Deleting is a soft delete and is refused (422) while another record uses it. The feed takes `filter[column]=value` for the columns marked `filter` in `config/masterlists.php`. **Stores and Depots** also take `filter[pin]` = `none` (no pin, or half of one), `manual`, and for Stores `address` / `city` (`MapPins::filterOptions`); any other value is ignored, never an error.

| List | Endpoints |
|---|---|
| Truckers | `` `GET /truckers` `` · `` `POST /truckers` `` · `` `GET /truckers/{id}/edit` `` · `` `PUT /truckers/{id}` `` · `` `DELETE /truckers/{id}` `` |
| Internal truckers | `` `GET /internal-truckers` `` · `` `POST /internal-truckers` `` · `` `GET /internal-truckers/{id}/edit` `` · `` `PUT /internal-truckers/{id}` `` · `` `DELETE /internal-truckers/{id}` `` |
| Trucks | `` `GET /trucks` `` · `` `POST /trucks` `` · `` `GET /trucks/{id}/edit` `` · `` `PUT /trucks/{id}` `` · `` `DELETE /trucks/{id}` `` |
| Drivers and crew | `` `GET /drivers` `` · `` `POST /drivers` `` · `` `GET /drivers/{id}/edit` `` · `` `PUT /drivers/{id}` `` · `` `DELETE /drivers/{id}` `` |
| Stores (paged by the server) | `` `GET /stores` `` · `` `POST /stores` `` · `` `GET /stores/{id}/edit` `` · `` `PUT /stores/{id}` `` · `` `DELETE /stores/{id}` `` |
| Rates (paged by the server) | `` `GET /rates` `` · `` `POST /rates` `` · `` `GET /rates/{id}/edit` `` · `` `PUT /rates/{id}` `` · `` `DELETE /rates/{id}` `` |
| Salary matrix (paged by the server) | `` `GET /salary-rates` `` · `` `POST /salary-rates` `` · `` `GET /salary-rates/{id}/edit` `` · `` `PUT /salary-rates/{id}` `` · `` `DELETE /salary-rates/{id}` `` |
| Depots | `` `GET /depots` `` · `` `POST /depots` `` · `` `GET /depots/{id}/edit` `` · `` `PUT /depots/{id}` `` · `` `DELETE /depots/{id}` `` |
| GL accounts | `` `GET /gl-accounts` `` · `` `POST /gl-accounts` `` · `` `GET /gl-accounts/{id}/edit` `` · `` `PUT /gl-accounts/{id}` `` · `` `DELETE /gl-accounts/{id}` `` |
| Truck types | `` `GET /truck-types` `` · `` `POST /truck-types` `` · `` `GET /truck-types/{id}/edit` `` · `` `PUT /truck-types/{id}` `` · `` `DELETE /truck-types/{id}` `` |

**Rates are listed one per place** (depot, truck type, area, province, city): `GET /rates`, paged or not, holds the price in effect today, or the first to come where none has started. The other dates are reached through the history; a row has no Delete button of its own.

**Price lists need `view rates` too.** Rates and Salary matrix are `priced` in `config/masterlists.php`: every route of them (list and feed, edit, store, update, delete, history, the Excel template / download and the import) answers **403** without `view rates`, whatever `view masterlists` / `edit masterlists` the person holds (`Masterlist::guardPriced()`, a middleware of `MasterlistController` and `MasterlistImportController`). Their sidebar links and overview cards are left out (`requires` in `Navigation`). The depot has `view masterlists` and so keeps the other lists.

**Rate history** — `` `GET /rates/{id}/history` `` (`view masterlists` and `view rates`; 404 for a rate that is not there). The *History* button of a row. `{versions:[{amount, effective_date, state, added_at, added_by, changes:[{old_amount, new_amount, changed_at, changed_by}]}]}`: every live rate with the same depot, truck type and place (area, province, city compared as trips are priced), newest start date first; each with its `id`, and for `edit masterlists` also `edit_url`, `update_url`, `delete_url`; `state` is `current` (in effect today), `upcoming` or `past`; `added_by` is null when nobody was recorded; `changes` newest first.

Trucks and rates post `truck_type_id` (required; an id of a truck type that is not deleted, else 422). A truck type has one field, `name` (unique, stored upper case); one that trucks, rates or trips use cannot be deleted (422), and adding a deleted name again brings it back.

A salary rate posts `depot_id`, `truck_type_id`, `destination` (≤ 100), `driver_pay`, `crew_pay` (≥ 0) and `effective_date`.

*Truckers* and *Internal truckers* share the `truckers` table: each list shows, edits and deletes only its own (another's id is a 404). `fleet` is `Outside` or `Internal`; left out or empty it takes the list's own, and sending the other one moves the company.

Truckers post `vat_code_id` and `wtax_code_id` (optional; an id of a tax code of that type, else 422) and `gl_account_id` (optional; a GL account that is not deleted).

A GL account posts `account_number` (≤ 30, unique) and `name` (≤ 150), both required. One that truckers or tax codes use cannot be deleted (422); adding a deleted number again brings it back.

## Tax codes — `view settings` (page and feed), `edit settings` (the rest)

The same AJAX CRUD and view as the master lists, on a page of its own (`TaxCodeController`).

| List | Endpoints |
|---|---|
| Tax codes | `` `GET /tax-codes` `` · `` `POST /tax-codes` `` · `` `GET /tax-codes/{id}/edit` `` · `` `PUT /tax-codes/{id}` `` · `` `DELETE /tax-codes/{id}` `` |

Fields: `type` (`VAT` or `Withholding`), `code` (unique, stored upper case), `description`, `rate` (0–100), `gl_account_id?` (a GL account), `vat_relief?`, `vat_relief_category?`. A code a trucker uses cannot be deleted or change its type (422). Adding a deleted code again brings it back.

## Stop files — `view settings` (page), `edit settings` (the rest)

The files the depot attaches to each stop, by the **sale type** of its store (`StopFileTypeController`; a **Stop Files** link in the sidebar's Access group, and still linked from System Configuration → Billing). A write answers with a redirect and a flash (`success`), like the other forms of the work pages; the add / edit / remove windows are `<x-work.dialog>`s (`_dialog` reopens the window on a refusal).

| Method and path | Permission | Notes |
|---|---|---|
| `` `GET /stop-file-types` `` | `view settings` | Page: *Consignment* and *Outright*, each with its files (name, how many, *View example*). |
| `` `POST /stop-file-types` `` | `edit settings` | `sale_type` (`Consignment` / `Outright`), `counter_type?` (`Forecounter` / `Autocounter`) and `is_mother_account?` (`Yes` / `No`): empty = the file is asked of every store of the sale type, otherwise only of stores that match, `name` (≤ 80, unique per sale type + counter type + mother account, case ignored), `files` (1 to 10: how many of this file a stop takes **and needs**), `example?` (jpg, png, webp or pdf, ≤ 4 MB, private disk). |
| `` `PUT /stop-file-types/{id}` `` | `edit settings` | The same fields; `example` replaces the picture, `remove_example=1` drops it. The sale type of a file cannot change in practice (the window sends it back as it is). |
| `` `DELETE /stop-file-types/{id}` `` | `edit settings` | Soft delete; its example is deleted; files already attached keep their tag and their name on the bill. |
| `` `GET /stop-file-types/{id}/example` `` | `view trips`, `confirm trips`, `manage trips`, `dispatch trips` or `view settings` | The example picture (private disk, inline; `?download=1` attaches). |

**Store sync** — permission `edit masterlists`, 10 a minute:

| Endpoint | Notes |
|---|---|
| `` `POST /stores/sync` `` | `preview=1` only says what would change; without it, does it. The window writes a recipe: `chosen=1` with `modes[field]` = `update` (replace a value when the list differs), `fill` (only where the store has nothing) or `skip` (never touched; so is a field not sent), for any of `name`, `address`, `city`, `province`, `location`, `sale_type`, `counter_type`, `is_mother_account`; `scope` = `all` (default), `existing` (only the stores we have: nothing is added, our list stays as it is) or `new` (only add); `codes` (optional: store codes one per line or comma separated, up to 2,000; only those stores are looked at, and the answer says how many of them the customer list lacks). A new store always comes with its name and every field that is not `skip`. Without `chosen` everything is updated, as before. 422 for an unknown field, mode or scope, for `codes` with no usable code, and when nothing is left to do (every field skipped and scope `existing`). The **preview** answer also carries `details`: `fields` (label + number of stores it changes on), `changed` (the first 100 stores to update, each with its `edits`: label, from, to), `changed_more`, `new` (the first 100 stores to add, with the values they come with), `new_more`; a real sync answers `{status,message}` only. 422 when neither a field nor *add* is picked. Reads the view `customers_dbase` of the `items` connection (read only) and answers `{status,message}`. 422 when `ITEMS_DB_*` is not set, there are no stores yet (seed first), or the list is empty or cannot be read. |

A store is matched by `code` = `customer_number`: new numbers are added, known ones updated from `bos_customer_name` (name), `ship_to_address` (address), `city`, `province`, `bos_location` (location), `distribution_channel` (sale type), and, when the view has them, `counter_type` (read as Forecounter / Autocounter) and `is_mother_account` (1 / yes / true or 0 / no / false, stored as Yes / No); a view without those two columns still syncs. A blank (or `-`) in the list keeps what the store has. No store is removed, and a deleted one stays deleted.

**Import from an Excel file** — permission `edit masterlists` (an import 20 a minute):

| Endpoint | Notes |
|---|---|
| `` `GET /truckers/import/template` `` · `` `GET /internal-truckers/import/template` `` · `` `GET /trucks/import/template` `` · `` `GET /drivers/import/template` `` · `` `GET /rates/import/template` `` · `` `GET /salary-rates/import/template` `` | Download `.xlsx`: sheets *Instructions*, the data sheet (named as the page's title), *Lists* (the dropdowns). `current=1` fills it with what is there now (**rates: one row per place**, at the price in effect today or the first to come, as the Rates page lists them; every other list: every record). |
| `` `POST /truckers/import` `` · `` `POST /internal-truckers/import` `` · `` `POST /trucks/import` `` · `` `POST /drivers/import` `` · `` `POST /rates/import` `` · `` `POST /salary-rates/import` `` | `file` (`.xlsx`, ≤ 2 MB, ≤ 5,000 rows), `preview=1` only says what would change. Answers `{status,message,details:[[record, change]]}` (`details` only for a preview, ≤ 100 lines). 422 with `errors.file`, one line per bad row: then nothing is saved. |

**Truckers, internal truckers, trucks, drivers and crew:** the columns are the list's form fields (not *Fleet*), checked by the same rules; dropdown fields are typed as their name (truckers and drivers also by code). Rows are matched by code / plate number: a match changes what differs, any other row is new. An empty cell keeps what is there. 422 for a deleted code or plate, a company that is on the other truckers page, or a name that fits two records. A file never deletes and never moves a company between the two pages; a new one takes the page's fleet.

Rate columns: Depot, Truck type (both by name, must exist), Area, Province, City, Price per trip (≥ 1), Starts on (a date cell, `YYYY-MM-DD` or `M/D/YYYY`). A row whose depot, truck type, area, province, city and start date match a stored rate (places compared as `RateFinder::key` does) changes its price; any other row is a new rate, which needs a Province or an Area (a City needs its Province).

Salary matrix columns: From (depot), Truck type, To (required), Driver pay per trip, Crew pay per trip (both required, ≥ 0), Starts on. The same depot, truck type, destination (compared as `SalaryFinder::key` does) and start date change the amounts; any other row is new. In both, nothing is deleted and no trip is repriced.

**Trucker sign-ins** — permission `edit users` (and `AccessGuard` must cover the account):

| Endpoint | Notes |
|---|---|
| `` `GET /truckers/{id}/accounts` `` | The accounts that sign in for this company (outside or internal). |
| `` `POST /truckers/{id}/accounts` `` | `user_id`: an account with the *Trucker* role that has no company yet. |
| `` `POST /truckers/{id}/accounts/invite` `` | `create users`. `email` (a valid address; lower-cased). Sends a one-time sign-up link with the *Trucker* role **and this company** (`invitations.trucker_id`): the person who registers through it signs in for the company at once. **422** on `email` when the address already has an account (deleted ones too) or the sender may not give the *Trucker* role (`AccessGuard`). The page's dropdown suggests the company's contact email and its drivers' and crew's emails, but any address may be typed. Also answers **JSON** (`{status,message}`; 422 with `status:"failed"`) when the request expects it: that is the *Email invite* button of the trucker Edit drawer. |
| `` `POST /truckers/{id}/accounts/invite-link` `` | `create users`, throttled 12 a minute. `email` as above, same checks (422 `{status:"failed",message}`). Makes the same one-time invite for this company but **emails nothing** and returns `{status, message, link}`: the *Copy invite link* button of the trucker Edit drawer shows and copies it, to be sent by hand (chat, SMS). A new invite for an address replaces its earlier one. |
| `` `GET /truckers/{id}/accounts/invites` `` | `create users`. JSON `{invitations: [{email, details, resend_url, cancel_url}]}`: the invites of this company nobody has used yet (expired ones too), the same rows as `GET /invitations` but only those made for the company. *Resend* and *Cancel invite* in the Edit trucker drawer call `POST /invitations/{id}/resend` and `DELETE /invitations/{id}`; the urls are null for a role the viewer may not give. |
| `` `DELETE /truckers/{id}/accounts/{user}` `` | Unlink. |

## Account, auth and public pages

| Endpoint | Access | Notes |
|---|---|---|
| `` `GET /` `` | public | Welcome page (`WelcomeController`): the app's name, logo and the sign in / sign up buttons (or "Open dashboard" when signed in), with links to Help, Privacy and Terms. A product page replaces it. |
| `` `GET /support` `` | public | **Help and Support** page (no login, no permission; visitors and a user who has not finished their profile can read it). Shows the contact details an admin filled in (email as `mailto:`, phone as `tel:` with digits and `+` only, opening hours; each only when set) over the help text saved in System Configuration → Support, else the built-in FAQ (`resources/support/default.md`). Markdown rendered with raw HTML escaped and unsafe links dropped, `{app_name}` becomes the app name. |
| `` `GET /manifest.webmanifest` `` | public | The **web app manifest** that makes the app installable (`PwaController::manifest`, route `pwa.manifest`, `Content-Type: application/manifest+json`). Built from the settings, never typed: `name` = the app name, `short_name` = its first 12 characters, `theme_color` = the saved colour theme's accent (`Theme::accentColor()`), `start_url` `/dashboard` (someone not signed in is sent to sign in), `scope` `/`, `display` `standalone`. `icons`: the uploaded logo when it is a **square, at least 192 px** raster picture, else the built-in `public/images/pwa/icon-192.png` / `icon-512.png`; plus the built-in maskable icon. Nothing private in it, no query beyond the settings. |
| `` `GET /offline` `` | public | The page the service worker (`public/sw.js`) shows when a page cannot be reached (`PwaController::offline`, route `pwa.offline`, `offline.blade.php`): the app's logo and name, "You are offline" and a *Try again* button. No sign in, no query, no script from `/build`; the worker keeps a copy from when it was installed. |
| `` `GET /privacy-policy` `` | public | **Privacy policy** page (no login, no permission). Shows the text saved in System Configuration, else the built-in one (`resources/legal/privacy-policy.md`). Markdown rendered with raw HTML escaped and unsafe links dropped, `{app_name}` becomes the app name, "Last updated" shows once the page was saved and a *Write to us* block shows when its contact email is set. |
| `` `GET /terms-of-service` `` | public | **Terms of service** page. Same behaviour as `GET /privacy-policy` with its own text (`resources/legal/terms-of-service.md`), contact email and "Last updated". Both are served by `LegalPageController::show()` (route default `page`). |
| `` `GET /dashboard` `` | `auth`, `verified` | Dashboard (`DashboardController`): greeting, the widgets the user may see (`config/dashboard.php`, each behind its own permission) and "Jump to" links for what the user may open. Optional `month=YYYY-MM` turns the delivery calendar; anything else means this month. |
| `` `GET /dashboard/calendar` `` | `auth`, `profile.complete`; the calendar card's gate (`view dashboard-calendar` and a trips permission, else 403) | Only the delivery calendar box (HTML, `[data-dash-calendar]`), for its month arrows: `month=YYYY-MM` as on the dashboard, a trucker counts only their own company. `pages/dashboard-calendar.js` swaps it in without reloading the page. |
| `` `GET /overview/{group}` `` | `auth` (no permission of its own) | The page behind a sidebar group's title (`OverviewController`; `group` = `operations`, `master-data` or `access`, the keys of `App\Support\Navigation`): a card for each page of the group **this person may open** (each page keeps its own permission). **404** for an unknown group, and for a group with no page for them (so nobody learns it exists). Route name `overview.show`. |
| `` `GET /profile` `` | auth | Profile form. |
| `` `PATCH /profile` `` | auth | Update `first_name`, `last_name`, `email`. Rules in `App\Support\ProfileRules` (shared with sign up and *Complete your profile*): spaces trimmed and collapsed, email lowercased before the check; a name starts with a letter and holds letters, accents, spaces, dots, apostrophes, hyphens, at most 100 characters; `email:rfc`, at most 255, unique over every row (a closed account keeps its address). Redirects to `profile.edit` with `success` (*Your profile was updated.*), or `info` when nothing differs (nothing is written); **422**-style redirect with field messages otherwise. |
| `` `DELETE /profile` `` | auth | Close your own account (needs the current password). A soft delete that also drops the account's roles. Refused (redirect back with the error in the `userDeletion` bag) for a Super Admin. A module that must not orphan records adds its own refusal in `ProfileController::destroy`. |
| `` `POST /account/company` `` | auth (no permission: the check is the account's own list, `trucker_user`). `trucker_id`. Makes that company the one the account works in (`users.trucker_id`) and redirects to the dashboard with a flash message (a trip or bill page of the other company would be a 404). A company that is not in the account's list, and any staff account, gets the validation error `trucker_id` and nothing changes. The form is the *Working for* block of the account menu. |
| `` `PUT /password` `` | auth, `throttle:6,1` (**429** past it) | Change password: `current_password`, `password` (the one rule, and **not the same as the current one**), `password_confirmation`. Errors in the `updatePassword` bag; success redirects to `profile.edit` by name (never `back()`) with `success`. |
| `` `GET /register` `` | guest | Public self-registration (new users get the **Customer** role — see security.md). `?invite=<token>` fills the email (read only) from the invitation and keeps the invite on the Continue with Google link (`/auth/google?invite=<token>`); an unknown, used or expired token shows a notice and no Google button. |
| `` `POST /register` `` | guest, `throttle:register` (5 / minute and 30 / hour per IP, **429** past it; invalid attempts count) | `first_name`, `last_name`, `email`, `password`. Optional `invite_token`: the new account gets the invitation's role instead of Customer, `email` must be the invited one, and the invitation is used up; **422** on `email` when the token is no longer valid (no account is created). Notifies the staff watchers (`user_registered`). Redirects to the page the visitor was sent away from (`url.intended`), else the dashboard. |
| `` `GET /login` `` | guest | |
| `` `POST /login` `` | guest | Throttled per email + IP (Breeze). |
| `` `GET /complete-profile` `` | auth (outside `profile.complete`) | "One last step" form for a Google sign-up: `first_name`, `last_name` (prefilled). Redirects to `/dashboard` when the profile is already complete. |
| `` `POST /complete-profile` `` | auth (outside `profile.complete`) | `first_name`, `last_name`, both **required**. Sets `profile_completed_at`, then goes to the intended URL / `/dashboard`. A complete user is redirected, their details untouched. |
| `` `GET /auth/google` `` | guest, `throttle:20,1` | "Continue with Google": 302 to Google's consent screen. `?invite=<token>` (from the register page of an email invite) is kept in the session; the callback then gives the invited role, only for the Google account of the invited address, and sends a refusal back to `/register?invite=`. **404** until `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` are set. The redirect URI is `GOOGLE_REDIRECT_URI`; register exactly that URL in Google Cloud (a relative value is resolved against the host the browser used). |
| `` `GET /auth/google/callback` `` | guest, `throttle:20,1` | Google's return (`code`, `state`). Signs in the account with that `google_id`, else the account with the same verified email (and links it), else creates one with the **Customer** role and an **incomplete profile** (see `/complete-profile`). Refuses (back to `/login` with an `email` error): failed exchange, unverified Google email, deactivated (soft deleted) account, email linked to another Google account. Notifies the staff watchers when it created an account. Success: `/dashboard` (or the intended URL). |
| `` `POST /logout` `` | auth | |
| `` `GET /forgot-password` `` | guest | |
| `` `POST /forgot-password` `` | guest | |
| `` `GET /reset-password/{token}` `` | guest | |
| `` `POST /reset-password` `` | guest | |
| `` `GET /verify-email` `` | auth | |
| `` `GET /verify-email/{id}/{hash}` `` | auth, `signed`, `throttle:6,1` | |
| `` `POST /email/verification-notification` `` | auth, `throttle:6,1` | |
| `` `GET /confirm-password` `` | auth | |
| `` `POST /confirm-password` `` | auth | |
