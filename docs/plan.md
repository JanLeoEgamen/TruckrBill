# TruckrBill — build plan

A new web app that does what the TruckrBill AppSheet app does, with fixes. The AppSheet app stays; the two do not sync.
AppSheet's files are only the source of starting data and of the business rules.

Sources: `TruckrBill_WebApp.pptx` (modules, mockups), `TruckrBill_Current_Process_v4.pptx` (the 12-step flow),
the AppSheet *Application Documentation* PDF (formulas and buttons), and the master data spreadsheets.

## 1. Look and feel

Cucina's UI and UX (this app already runs on its shell): sidebar, top bar, bell, tables with search and export, slide-in
drawers, confirm dialogs, page guides, dark mode. **Theme: Emerald** (green, as in the mockups). Cucina's default is Ink.
An admin can change it in System Configuration → Branding.

Truckers and depot staff use the same pages on a phone: lists are cards with large buttons, not wide tables.

## 2. The process

| # | Who | Step | Trip / bill status afterwards |
|---|---|---|---|
| 1 | Logistics | Upload the schedule (CSV) | trip *Pending* |
| 2 | App | Email the trucker | |
| 3 | Trucker | Confirm or decline (**a trip with no stores cannot be confirmed**, added 2026-12-22: the button is off and the server refuses it). The trucker can also ask for another rate: it is a note, it does not stop the trip, and Logistics answers it on the bill (step 5) | *Confirmed* / *Declined* |
| 4 | Depot | Dispatch, mark each stop Served (a window asks for the proof file), Backload or **Cancelled** (in any order; added 2026-12-22: nothing was delivered there, the window asks for a note and welcomes a file, the store stays on the trip as a record, never goes to the waiting stops, and is left out of the trip's rate), close. **The trip closes once the last store is answered and the depot says yes to one "Close this trip?" question** (added 2026-12-23), if nothing else is in the way: a Served store with its file, a Cancelled store with its note, the driver's *Start trip* when that rule is on; if something is, the answers are kept and the page says what is left (the *Close trip* button stays as the way back). **A Served stop needs a file** (the signed receipt or a photo; added 2026-12-22), a backload does not, A truck can leave before the trucker confirms (added 2026-12-22): the trip is tagged *Not confirmed by trucker* and the trucker is told and cannot confirm it afterwards (decided 2026-12-22); the tag stays | *Dispatched* → *Closed* |
| 5 | App | Every Wednesday, one bill per trucker **and charging company** for the Thursday to Sunday before | bill *Waiting for trucker* |
| 6 | Trucker | Confirm the bill | *For 1st approval* |
| 7 | Logistics | 1st approval | *For 2nd approval* |
| 8 | Depot Head | The depot's work, and approves or turns down its incident reports (added 2026-12-22) |
| Manager | 2nd approval, and the bill charges of validated incident reports | *For check* |
| 9 | Finance | Check the bill | *Awaiting SI* |
| 10 | Trucker | Upload the sales invoice | *For process* |
| 11 | Finance | Export to BOS, type the RFP number (one bill or many at once), release the check | *For release* → *For closing* |
| 12 | Trucker | Confirm the payment | *Closed* |

When someone says no:

- **Request adjustment** (the trucker only, when confirming the bill; decided 2026-12-14): the bill is *Returned*; Logistics fixes it and resubmits it under the same number; all approvals start again.
- **Disapprove** (staff): the bill is *Archived* and its trips are released, so they can be billed again.
- Wrong invoice: back to *Awaiting SI*. Payment not received: back to *For release*.

## 3. Roles

| Role | Does |
|---|---|
| Trucker | Own company only: confirm trips, confirm bills, upload invoices, confirm payment, keep its drivers and helpers (added 2026-12-17; not in the AppSheet app) |
| Logistics | Upload schedules, reassign trips, fix bills, 1st approval, validate incident reports, master data |
| Depot | Dispatch, delivery results, close trips, file incident reports. **Never sees a rate** (added 2026-12-22): not on the trips, not the Rates or Salary matrix lists, not a rate request; the permission is `view rates` |
| Depot Head | The depot's work, and approves or turns down its incident reports (added 2026-12-22) |
| Manager | 2nd approval, and the bill charges of validated incident reports |
| Finance | Check, BOS export, RFP number, release |
| Super Admin | Everything (the BIU team) |

## 4. Business rules

- **Rate of a stop:** depot + truck type, using the price in effect on the delivery date: city price, else province-wide price, else the area's lowest price. No match shows **No rate** (never ₱0).
- **Rate of a trip:** the highest of its stop rates.
- **Who sees rates** (2026-12-22): the Depot and the Depot Head do not. They see the trip without its price (no rate, no "No rate", no rate request amount, no pay of our own crew), cannot open Rates or Salary matrix under Master Data, and are not told about a rate request. Trucker, Logistics, Manager, Finance and Super Admin do. An admin can give or take it on the Roles page (*view rates*). **Every rate says where it came from** (2026-12-22): city price, province-wide price, the area's lowest price, the salary matrix, or set by Logistics, with the place of the price list that matched. It is shown on the trip card and the trip page and is kept with the rate.
- **Truck type** (2026-12-14): a list under Master Data. A trip keeps the type its truck had when it was uploaded or reassigned; changing the truck afterwards does not reprice it.
- **Tax** (changed 2026-12-14): each trucker has a VAT code and a withholding code from the **Tax Codes** list, and a bill takes their rates. VAT is added on top of the trip rates; withholding is a share of the amount before VAT, shown on the bill and not subtracted from the total. A trucker missing either code is not billed until it is set (exempt is `VATIX` / `IC150`, not blank).
- **Bill number:** trucker code + running number (`ADRT000003`).
- **One bill per charging company** (2026-12-23): each depot has a *Charging company* (Master Data → Depots). The run splits a trucker's trips by the charging company of their depot and makes one bill for each, every one with its own number and its own approvals, invoice, RFP number and payment. Names are compared ignoring capitals and spaces at the ends; depots with no company share one bill that has no company. The bill keeps the name it was made with (a later rename does not change it) and shows it as *Charged to* on the bill, the list and the printed statement. Bills made before this stay as they were.
- **Who approves is a list of named people, and only people whose role allows it** (2026-12-23; not in the AppSheet app): a person gives an approval only when their role (or they) hold its approval permission AND an admin has picked them, on *Access → Approval Matrix*, for it; take the permission away and they stop at once. The eight approvals are: the **1st approval**, the **2nd approval** and the **check** of a bill, to **approve**, **validate** and **charge** an incident report, and **Approver 01** and **Approver 02** of a billing adjustment. Anyone on a level can give it, and only they are told when something waits for it. The matrix is live (a change applies to bills and reports already waiting), a **Super Admin** can always step in, **nobody approves what they changed or filed themselves** (a bill: whoever changed a rate, took a trip off, set the adjustment or sent it again; a report: whoever filed it), and the rules are the same for every amount (no extra level for a big bill). Roles still decide who can *see* and *work* on bills and reports.
- **Billing adjustment request** (2026-12-23; not in the AppSheet app): a trucker who finds a variance on an earlier bill or trip files a request on **Billing Adjustments**: the bill it is about (required), the trip (optional), *add to* or *take off* the next bill, the amount and why. It is **linked to that bill**. **Approver 01** reviews it and sends it on or turns it down; **Approver 02** sets the **final amount** (it may differ from the one asked for) or turns it down; both are people picked in the Approval Matrix, and two levels are always required. **Only the final amount is applied**, **automatically on the next bill** of that trucker (on the bill of the same charging company when the run makes one) as a charge with no VAT or withholding, booked to the one GL account of System Configuration → Billing → Billing adjustments, and **never more than once**: a disapproved bill hands it to the bill after. A deduction larger than the bill waits for a later one. The company is told every outcome, and the amount when it differs from what it asked.
- **Weekly run** (confirmed 2026-12-11): every Wednesday, the closed trips delivered **Thursday to Sunday** of the week before. The run day and both delivery days can be changed in System Configuration → Billing. **Monday to Wednesday deliveries are billed the following Wednesday** (confirmed 2026-12-11), as is any older trip that was closed late: the switch *Also bill older trips* is on by default. With it off, only the delivery days are billed and the Bills page warns about older trips.
- A bill's adjustment (amount and remarks) is recorded beside the total, as AppSheet does; it does not change the total, VAT or withholding.
- **Charges** (2026-12-14; not in the AppSheet app): Logistics adds or deducts named amounts on a bill, **in any status**. They change the total but not VAT or withholding tax, and nobody is asked to confirm or approve again. In the BOS file **each charge is its own line** (confirmed 2026-12-14) with the exempt codes (`VATIX` / `IC150`). *What is it for?* is picked from **Master Data → GL accounts** (each a number and a name; 2026-12-15): the number goes in **GL Account** and the name in *Item Remarks*. Truckers and tax codes pick their GL account from the same list; a trip line carries the trucker's. A charge can carry optional **remarks**, added to *Remarks* of its BOS line. *Remarks* of every line carries the billing period (first to last delivery day) after the bill number.
- **Our own trucks** (2026-12-14; not in the AppSheet app): a trucker marked *Internal* bills nothing. Its trips need no confirmation, and the driver and crew are paid per trip from the **Salary matrix** (depot, truck type, destination; highest of the stores). Two helpers share the crew amount; no helper, no crew pay. There is no allowance or backload deduction in the app (decided 2026-12-22): allowances are paid in cash, and a refused backload is charged on an incident report. The table amount is the whole pay (the sheet's basic rates are payroll's). System Configuration decides what happens after closing: a pay summary, weekly (default), biweekly or monthly (2026-12-15), the normal bill flow, or only shown on the trip.
- A trip keeps the rate it was given; later price changes do not alter it.
- **Cancelled trip** (2026-12-17; the choice added 2026-12-22): its stores always stay on it as a record. When cancelling, the person picks: *Cancel them with the trip* (default; the stores do **not** go to the waiting stops, and one that still needs delivery is scheduled again) or *Put them in the waiting stops* (each store also waits for another truck as a new stop). Stops removed from a trip, and backloads, still wait for a truck.
- **Driver pass** (2026-12-18; not in the AppSheet app): a driver has no account. The trucker makes **one login link for the company** (My Drivers) and gives each driver a **PIN** of 6 numbers; the driver opens the link, taps their name and types the PIN, and the phone stays signed in for 30 days. The driver sees only the trips that carry their name (a trip starts with its truck's usual driver; the trucker can name another driver per trip) with stores, addresses and a map link, **never a rate, pay or bill**. Five wrong PINs lock that driver for 15 minutes; the trucker unlocks, changes the PIN, turns a driver off or signs everyone out. Phase 1 is read only; photos, incident reports, delivery taps and phone alerts come later (known-issues T16).
- **Tracking link** (2026-12-16; not in the AppSheet app): a trip can be shared by a link that shows its progress and stores, without signing in and without prices.
- **Trips open on this week** (2026-12-23): the Trips list opens with the delivery dates filled in, Monday to Sunday of the current week; they can be changed or taken off. A link that arrives with a filter (a work queue count, for example) shows every date.
- **Archiving a trip** (2026-12-23): a trip can leave the Trips list. **By hand, in any status** (changed 2026-12-23): whoever holds the permission *archive trips* (a checkbox under Trips on the Roles page; Logistics and the Manager by default) presses *Archive trip* on the trip, even a pending or a dispatched one: it only hides the trip from the list, it is still worked, billed and counted everywhere else. **The automatic daily run** (after the number of days an admin sets in System Configuration, default 0 = off) is stricter and takes only a trip with nothing left to do: *Cancelled*, or *Closed* with its bill *Closed*, or *Closed* on our own truck that is paid by summary or shown only. It stays on its bill, in the reports and behind the *Archived* filter (everyone who sees trips can read it, a trucker only their own company's), and it can be brought back; a trip brought back is not archived again by the daily run. It is a flag, not a status.
- **Waiting stops** (2026-12-22): a stop with no truck can leave the list three ways: put on a trip of its depot (singly or ticked in bulk), **moved to Transpotify** (another logistics app takes it) or **returned to the farm** (the person picks the depot it goes back to). The last two take an optional note, are done by whoever can manage trips, and stay on record under *Sent away* with who and when; *Put back* returns one to the list. Nothing is sent to Transpotify: the app only records it. **Removing a stop from a trip** (2026-12-23) asks the same kind of question: *Put it in the waiting stops* (default) or *Remove it* (optional note): the stop leaves the trip and is **not** scheduled again; it is kept under *Sent away* as *Removed from a trip* (a soft delete) and *Put back* returns it to the waiting list.
- **Maps** (2026-12-18; not in the AppSheet app): stores and depots can have a pin. The trip page draws the depot and the stores in order (a check on served, a cross on backload), the tracking link draws the stores, never the depot, and so does the driver's phone page (for the trips still to drive). The route drawn between the stops follows the roads (2026-12-23; a free public route server by default, replaceable, with the old straight dashed line when it does not answer). An admin switches maps on or off, picks the map style, the route server and the starting view in System Configuration → Maps. The depot marks results at the depot, not at the store, so those are not locations. **Live position** (2026-12-18; opt in, all off until an admin turns it on in Maps): the driver presses *Start driving* on their phone page and the truck's place is sent about every minute while the trip is on the road; staff see it on the trip page (the trip's own company too, if chosen), the tracking link only if allowed and then rounded, with no trail; the trail is kept 7 days by default. A driver can also press *Start trip* when the truck leaves (the time and place are kept on the trip) and *I arrived* at each store, which keeps the time and place. It only works while the driver's page is open and the phone is awake.
- **Stop files by sale type** (2026-12-22): in System Configuration → Stop files an admin sets, for each sale type of a store (*Consignment*, *Outright*), the files its stops carry (a file can be limited to stores of one *counter type*, *Forecounter* or *Autocounter*, and / or to stores that are, or are not, a *mother account*: both come from the customer list, added 2026-12-23): a name (*Delivery receipt*), an example picture or PDF and how many (1 to 10). The depot adds each file to a stop **as** one of those kinds, and a store marked *Served* needs every kind in full before the trip closes. A store with another sale type, or none set, keeps the old rule: any file, up to ten. So does a *Cancelled* store: its file is any file (a photo of the closed shop, a letter), not the named ones. The bill names the kinds.
- **RFP number** (2026-12-14): required to move a bill from *For process* to *For release*, typed on the bill or for many bills at once.
- **Incidents** (added 2026-12-14; not in the AppSheet app): **the depot files** a report of a problem on a dispatched or closed trip (decided 2026-12-23: from dispatch onwards, not before), with photos; the trucker, Logistics and the manager cannot file one. **A report is approved, contested, validated, then charged** (2026-12-22): it waits as *Awaiting approval*, known only to staff, until the **depot head** (never the person who filed it) approves it or turns it down; only then is the company told, and it has **5 days** (System Configuration → Billing) to contest the report once, with a reason and photos. **Logistics validates** the report (and can attach photos or PDFs to it), weighing the depot's report and the company's contest: validating lets it stand (a contest is denied), withdrawing drops it (a contest is accepted), never the person who filed it, and it is final. Only a validated report goes to **the manager, who must enter the bill charges** (a validated report stays on their list until they do): every charge is booked to the one GL account picked in System Configuration → Billing, goes on the bill of the trip (or waits until it is billed), and follows the trip if it is taken off a bill or the bill is disapproved. Logistics resolves an approved report with a note. It does not change the trip or the rate.

## 5. Phases

| Phase | Delivers | Screens |
|---|---|---|
| 1. Master data | Depots, truckers, trucks, drivers, stores, rates, truck types; import from the Excel files; roles; theme | Master data pages |
| 2. Scheduling | CSV upload with row checks, trucker emails, confirm / decline / rate request note | Upload schedule, Trips, Trip |
| 3. Delivery | Dispatch with driver signature, served / backload, unassigned stops, close | Trip |
| 4. Billing | Wednesday run, trucker confirmation, two approvals, adjustment, disapprove | Bills, Bill |
| 5. Finance | Check, invoice upload, BOS file, RFP number, release, payment confirmation | Bill, Bills queues |
| 6. Dashboard | What is waiting for you | Dashboard |

A bill can be printed or saved as PDF or Excel (2026-12-16): its trips, then VATable or VAT-exempt amount, VAT, charges, withholding, total and adjustment.

Later: second trip uploader as its own screen, reports, reminder emails, import of past trips.

## 6. To confirm with the team

1. Are "Request adjustment" and "Disapprove" meant as in §2?
2. The BOS template puts the VAT code under "Vat Code Name" and the name under "Vat Code". The app copies that. Is it intended?
3. Is a signature on screen enough at dispatch?
4. How is a second trip priced?
5. What changes between Consignment and Outright stores?
