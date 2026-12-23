# Software Requirements Specification

## TruckrBill — Trucking Operations and Billing System

| | |
|---|---|
| **Document ID** | TB-SRS-001 |
| **Version** | 1.0 |
| **Status** | Baseline for review |
| **Date** | 2026-12-18 |
| **Classification** | Internal — project stakeholders |
| **Prepared for** | TruckrBill business owners, Logistics, Depot, Finance, and the development team |
| **Standards followed** | ISO/IEC/IEEE 29148:2018 (requirements engineering), IEEE Std 830-1998 (SRS structure), ISO/IEC 25010 (quality model) |

<!-- pagebreak -->

## Document Control

### Revision history

| Version | Date | Author | Description |
|---|---|---|---|
| 1.0 | 2026-12-18 | Project team | First complete SRS, written from the build plan (`docs/plan.md`) and reconciled with the implemented system |

### Review and approval

| Role | Name | Signature | Date |
|---|---|---|---|
| Business owner | | | |
| Logistics lead | | | |
| Depot lead | | | |
| Finance lead | | | |
| Technical lead | | | |

### Distribution

Business owners, Logistics, Depot, Finance, the development team, and any external reviewer named by the business owner.

### How this document is kept current

This SRS describes the system as built and agreed. When a business rule, role, workflow, interface or quality target changes, the change is made in the matching section here, the revision history above gets a line, and the version number is raised. The detailed technical references (`docs/api.md`, `docs/database.md`, `docs/security.md`) remain the source of truth for endpoints, tables and permission names; this document states *what the system shall do and why*, those state *how it does it today*.

<!-- pagebreak -->

## Table of Contents

1. [Introduction](#1-introduction)
2. [Overall Description](#2-overall-description)
3. [Business Process and Domain Model](#3-business-process-and-domain-model)
4. [Functional Requirements](#4-functional-requirements)
5. [External Interface Requirements](#5-external-interface-requirements)
6. [Data Requirements](#6-data-requirements)
7. [Non-Functional Requirements](#7-non-functional-requirements)
8. [Verification and Traceability](#8-verification-and-traceability)
9. [Open Issues, Assumptions to Confirm and Known Limitations](#9-open-issues-assumptions-to-confirm-and-known-limitations)
10. [Appendices](#10-appendices)

<!-- pagebreak -->

## 1. Introduction

### 1.1 Purpose

This document specifies the requirements of **TruckrBill**, a web application that runs the trucking process of a retail distribution business from the **delivery schedule to the payment of the trucker**. It is the agreed description of what the system shall do, for whom, under which rules and constraints. It is written for:

- **Business stakeholders** (Logistics, Depot, Finance, Management) to confirm the rules the system applies;
- **Developers and testers** to design, build and verify against;
- **Reviewers and auditors** who need to understand how money, approvals and personal data are handled.

### 1.2 Scope

**Product name:** TruckrBill (the product's displayed name is a setting and can be changed by an administrator).

**What the product does.** TruckrBill takes a delivery schedule uploaded by Logistics and turns it into trips; lets each trucking company confirm, decline or question the price of its trips; lets the Depot dispatch trucks, record each store's result and close trips; automatically bills each trucker every week for the trips completed; routes each bill through trucker confirmation, two internal approvals, a finance check, sales-invoice upload, an accounting export (BOS), an RFP number, release of the payment and the trucker's confirmation of receipt. It also supports our own trucks (pay of drivers and helpers), incident reporting, a driver sign-in by phone, a public tracking link, maps and live truck position, notifications, an audit trail and a dashboard.

**In scope**

- Master data: depots, truckers (outside companies and our own fleet), trucks, truck types, drivers and crew, stores, rates and their history, the salary matrix, GL accounts and tax codes.
- Schedule upload, trip lifecycle, waiting stops, dispatch and delivery results, stop documents.
- Weekly billing, bill approval workflow, charges, adjustments, printable and exportable statements, BOS export, RFP numbers.
- Own-fleet pay (Crew Pay).
- Incidents with photos and optional charges.
- Driver pass (phone sign-in without an account), tracking link, maps, live position.
- Users, roles, permissions, invitations, sign-in (form and Google), audit trail, notifications (in-app and optional email), dashboard, system configuration, public help and legal pages, installable app (PWA).

**Out of scope**

- Synchronisation with the AppSheet TruckrBill application (the two systems run side by side and do not exchange data; AppSheet files are only the source of the starting data and the business rules).
- Posting to the accounting system: TruckrBill produces the BOS upload file; it does not connect to BOS.
- Payment execution, bank integration, check printing.
- Native mobile apps, background GPS tracking, offline operation (see §9).
- Reports and analytics beyond the dashboard; reminder emails; import of historical trips and bills (see §9, deferred work).
- Multi-language user interface (English only).

### 1.3 Definitions, acronyms and abbreviations

| Term | Definition |
|---|---|
| **Trucker** | A trucking company that delivers for the business. Also the name of the role given to a person who signs in for that company. Context makes clear which is meant; this document writes *trucker company* or *Trucker role* where it matters. |
| **Own fleet / Internal trucker** | A trucker company marked *Internal*: our own trucks. It bills nothing; its drivers and crew are paid per trip. |
| **Outside trucker** | A trucker company that bills the business. |
| **Depot** | A distribution warehouse from which trucks leave; also the business unit whose staff dispatch them. |
| **Stop** | One store visited on a trip. |
| **Trip** | One truck on one delivery day, with one or more stops. |
| **Backload** | A stop whose goods came back undelivered. It becomes a *waiting stop* for a later truck. |
| **Waiting stop** | A stop that is not on any trip: removed from a trip, or a backload. |
| **Bill** | The weekly statement of one trucker for the trips completed in a period, with tax and charges. |
| **Charge** | A named amount added to or deducted from a bill (or from an incident report) by Logistics or the manager (for an incident report). |
| **Adjustment** | An amount and remark recorded beside a bill's total; it does not change the total. |
| **Incident** | A reported problem on a trip (accident, breakdown, delay, damaged or missing goods, other). |
| **Driver pass** | The way a driver signs in on a phone without a user account: the company's link plus the driver's PIN. |
| **Tracking link** | A public, unguessable address that shows the progress of one trip without prices. |
| **Rate** | The agreed price of a delivery for a depot, truck type and place, valid from a start date. |
| **Salary matrix** | The per-trip pay of the driver and crew of our own trucks, by depot, truck type and destination. |
| **BOS** | The business's accounting system; TruckrBill produces its 20-column upload sheet. |
| **RFP** | Request for payment; its number is typed on the bill by Finance. |
| **SI** | Sales invoice issued by the trucker. |
| **VAT** | Value-added tax (a *VAT code* with a rate is held per trucker). |
| **Withholding tax** | Expanded withholding tax (a *withholding code* with a rate is held per trucker). |
| **GL account** | General-ledger account (number and name) chosen for a charge or tax code. |
| **PIN** | A 6 digit number a driver presses on a keypad with the company's link. |
| **PWA** | Progressive web app: a website that can be installed on a phone or computer. |
| **RBAC** | Role-based access control. |
| **Soft delete** | A record is marked deleted and hidden, but kept. |
| **AppSheet app** | The existing no-code application of the same name that TruckrBill replaces in function. |
| **Cucina shell** | The reusable platform (sign-in, users, roles, settings, notifications, audit trail, theming) on which TruckrBill is built. |

### 1.4 References

| ID | Document |
|---|---|
| [R1] | `TruckrBill_WebApp.pptx` — modules and screen mock-ups |
| [R2] | `TruckrBill_Current_Process_v4.pptx` — the 12-step current process |
| [R3] | AppSheet *Application Documentation* (PDF) — formulas and buttons |
| [R4] | Master data spreadsheets (`truckrbill_masterlist.xlsx`, `DIR LIST v2.xlsx`, salary matrix workbook) |
| [R5] | `docs/plan.md` — build plan and business rules |
| [R6] | `docs/architecture.md`, `docs/api.md`, `docs/database.md`, `docs/security.md`, `docs/frontend.md`, `docs/testing.md`, `docs/known-issues.md`, `docs/changelog.md` |
| [R7] | ISO/IEC/IEEE 29148:2018, *Systems and software engineering — Life cycle processes — Requirements engineering* |
| [R8] | IEEE Std 830-1998, *Recommended Practice for Software Requirements Specifications* |
| [R9] | ISO/IEC 25010:2011, *Systems and software quality models* |
| [R10] | Republic Act 10173, Data Privacy Act of 2012 (Philippines), as the applicable privacy regime (see §7.8) |

### 1.5 Document overview

Section 2 gives the context: the product, its users and constraints. Section 3 describes the business process and the status models that the requirements refer to. Section 4 holds the functional requirements, grouped by feature. Section 5 lists external interfaces; Section 6 the data the system keeps; Section 7 the quality attributes. Section 8 explains how each requirement is verified, Section 9 lists open questions and known limitations, and the appendices hold the role–permission matrix, the settings catalogue and traceability tables.

### 1.6 Conventions

**Requirement language.** *Shall* states a mandatory requirement. *Should* states a desirable one. *May* states an option. Each requirement has a unique, stable ID of the form `PREFIX-nn`.

**Priority.**

| Code | Meaning |
|---|---|
| **M** | Must — required for the system to be accepted |
| **S** | Should — important; omission needs a recorded reason |
| **C** | Could — desirable, scheduled if capacity allows |

**Status.** Unless a row says otherwise, every requirement in §4 is **implemented** in version 1.0 and covered by automated tests (§8). Requirements not yet met are listed in §9.

**Prefixes.** `AUTH` sign-in · `USR` users, roles, invitations · `MD` master data · `SCH` schedule upload · `TRP` trip lifecycle · `WS` waiting stops · `DLV` dispatch and delivery · `BIL` billing · `FIN` finance processing · `CHG` charges and adjustments · `STM` statements and exports · `INT` own fleet pay · `INC` incidents · `DRV` drivers and driver pass · `TRK` tracking link · `MAP` maps and live position · `NTF` notifications · `AUD` audit trail · `DSH` dashboard and action stickers · `SET` system configuration · `PUB` public pages · `PWA` installable app · `NFR` non-functional.

<!-- pagebreak -->

## 2. Overall Description

### 2.1 Product perspective

TruckrBill is a **new, self-contained web application**. It does what the AppSheet TruckrBill application does, with corrections and additions (own-fleet pay, charges, incidents, driver pass, maps). The two do not synchronise: the AppSheet files serve only as the source of starting data and of business rules. TruckrBill is built on the platform shell of the Cucina Ordering Management System, which supplies sign-in, users, roles and permissions, system configuration, notifications, the audit trail and the themed user interface.

**System context**

```
                          +----------------------------------+
   Trucker (browser,      |                                  |      Google (OAuth sign-in)
   phone, PWA)  --------> |                                  | ---> SMTP mail server
   Logistics / Depot /    |            TruckrBill            | ---> Map style / tile server
   Manager / Finance ---> |   (web app + queue worker +      | ---> Nominatim (geocoding)
   Driver (phone, PIN) -> |    scheduler + database)         | <--- Customer list database
   Stranger with a        |                                  |      (read only, "items")
   tracking link -------> |                                  | ---> BOS upload file (Excel)
                          +----------------------------------+      Statements (PDF / Excel / print)
```

### 2.2 Product functions (summary)

| # | Function | Summary |
|---|---|---|
| 1 | Master data | Maintain depots, truckers, trucks, truck types, drivers, stores, rates (with history), salary matrix, GL accounts and tax codes; import from Excel; sync stores from the company customer list |
| 2 | Schedule upload | Upload a CSV, check every row, edit in place, save as draft, and create trips; add a single trip by hand |
| 3 | Trip lifecycle | Confirm, decline, ask for another rate (a note), reassign, cancel, set a rate |
| 4 | Dispatch and delivery | Dispatch with a signature, mark each stop served or backload, attach stop documents, close |
| 5 | Waiting stops | Assign stops that wait for a truck to a trip, singly or in bulk |
| 6 | Weekly billing | Create one bill per trucker and charging company automatically every week; tax from the trucker's codes |
| 7 | Bill workflow | Trucker confirmation, 1st and 2nd approval, finance check, invoice upload, BOS export, RFP number, release, receipt |
| 8 | Charges and adjustments | Add or deduct named amounts on a bill in any status; record an adjustment |
| 9 | Statements | Print, PDF and Excel billing statements; BOS export |
| 10 | Own-fleet pay | Pay of driver and crew of our own trucks from the salary matrix, summarised per period |
| 11 | Incidents | Report, photograph, resolve and reopen problems on trips; optional charges |
| 12 | Drivers and driver pass | Truckers keep their drivers; drivers sign in by phone with a company link and PIN and see only their own trips |
| 13 | Tracking link | A public, price-free progress page for one trip |
| 14 | Maps and live position | Store and depot pins, trip map, optional live truck position and "I arrived" |
| 15 | Notifications | In-app bell and optional email, queued |
| 16 | Dashboard and action stickers | Role-based widgets and a floating list of what a person must act on |
| 17 | Access and audit | Users, roles, permissions, invitations, privilege rules, append-only audit trail |
| 18 | System configuration | Branding, theme, billing days, own-fleet pay options, notifications, maps, public pages |
| 19 | Installable app | Install on a phone or computer; offline page only |

### 2.3 User classes and characteristics

| User class | Typical person | Technical skill | Frequency | Access |
|---|---|---|---|---|
| **Trucker** | Dispatcher or owner of a trucking company, on a phone | Low to medium | Daily | Own company only: confirm trips, confirm bills, upload invoices, confirm payment, keep own drivers, report incidents |
| **Logistics** | Planner / coordinator | Medium | Daily | Upload schedules, reassign trips, fix bills, 1st approval, master data, charges, validates incident reports |
| **Depot** | Warehouse staff at a depot | Low to medium, often on a phone | Daily | Dispatch, delivery results, close trips, stop documents |
| **Manager** | Operations manager | Medium | Weekly | 2nd approval, dashboards |
| **Finance** | Accounting staff | Medium | Weekly | Check, BOS export, RFP number, release |
| **Super Admin / Administrator** | The business's system owner | High | As needed | Everything: users, roles, configuration, audit trail |
| **Driver** | Truck driver | Low | Daily | No account: own trips only, never a price; phone page by company link and PIN |
| **Visitor with a tracking link** | A store or colleague | None | Occasional | Read-only progress of one trip, no prices |
| **Public visitor** | Anyone | None | Occasional | Welcome, help, privacy, terms pages |
| **Customer** (placeholder) | A self-registered account | — | — | A role with no permissions until the business decides what end customers should see (§9, P1) |

### 2.4 Operating environment

| Item | Requirement |
|---|---|
| Server runtime | PHP 8.2 or later, Laravel 12, `gd` extension for the logo on PDFs, OPcache enabled |
| Database | MySQL / MariaDB in production; SQLite for tests and quick local runs |
| Web server | Apache (rules in `public/.htaccess`) or nginx with equivalent rules; HTTPS required in production |
| Background processing | One queue worker (`queue:work --queue=notifications,default`) and the scheduler (`schedule:run` every minute) |
| Cache and sessions | File driver by default; Redis recommended with more than one application server |
| Clients | Current Chrome, Edge, Safari or Firefox on desktop; Chrome or Safari on Android and iOS phones. JavaScript is required. |
| Build | Node.js and npm for the front-end build (Vite 6) |

### 2.5 Design and implementation constraints

| ID | Constraint |
|---|---|
| C-01 | The application is a server-rendered monolith (Blade, Alpine.js, Tailwind 3). Pages and forms are submitted in the background (soft navigation) and only the page area is swapped. |
| C-02 | Data access is through query-builder model classes; Eloquent is used only where a package requires it (users, roles). |
| C-03 | Authorisation is declared per controller action (`permission:<name>`); nothing relies on hidden buttons. |
| C-04 | Money is stored as `decimal(10,2)`; a price is copied onto the record that uses it so that later price changes never alter it. |
| C-05 | Colours and the product name come from settings; none is typed in code. |
| C-06 | A table that grows with trade (trips, bills, stores, rates) shall be paged by the server. |
| C-07 | Notifications are queued; the web request only enqueues one job. Production shall not run the queue in synchronous mode. |
| C-08 | Migrations that have been applied are never edited; schema changes are new migrations. |
| C-09 | The service worker shall never store a page, a feed or any application reply. |
| C-10 | The same user interface and motion are delivered to every device; the only exception is the operating system's reduced-motion preference. |

### 2.6 Assumptions and dependencies

| ID | Assumption or dependency |
|---|---|
| A-01 | Each trucker company has a named contact and at least one signed-in account to receive notifications; otherwise it is reached only by the people who open the app for it. |
| A-02 | The master data spreadsheets are available to seed the first load and are not committed to source control. |
| A-03 | An SMTP service is available if email notifications are switched on. |
| A-04 | The company customer list database (`customers_dbase` view on the `items` connection) is reachable read-only for store sync. |
| A-05 | A free map style service (OpenFreeMap by default) and Nominatim are available when maps and geocoding are used; the map style address is a setting and can be changed. |
| A-06 | Drivers' phones allow location access when live position is switched on, and the page stays open and the phone awake (§9, M3). |
| A-07 | The open business questions in §9.2 are answered by the business owners before the corresponding behaviour is treated as final. |

### 2.7 Apportioning of requirements

Requirements that are deliberately deferred (second-trip upload screen, reminder emails, reports, import of past trips, driver phase 2 and 3, offline use) are listed in §9.3 and are **not** part of the baseline of this version.

<!-- pagebreak -->

## 3. Business Process and Domain Model

### 3.1 The end-to-end process

| # | Who | Step | Trip / bill status afterwards |
|---|---|---|---|
| 1 | Logistics | Upload the schedule (CSV) | Trip *Pending* |
| 2 | System | Email / notify the trucker | |
| 3 | Trucker | Confirm or decline; may also ask for another rate (a note: the trip goes on and Logistics answers it on the bill) | *Confirmed* / *Declined* |
| 4 | Depot | Dispatch, mark each stop *Served* or *Backload*, close | *Dispatched* → *Closed* |
| 5 | System | Every Wednesday, one bill per trucker and charging company for the Thursday to Sunday before | Bill *Waiting for trucker* |
| 6 | Trucker | Confirm the bill | *For 1st approval* |
| 7 | Logistics | 1st approval | *For 2nd approval* |
| 8 | Manager | 2nd approval | *For check* |
| 9 | Finance | Check the bill | *Awaiting SI* |
| 10 | Trucker | Upload the sales invoice | *For process* |
| 11 | Finance | Export to BOS, type the RFP number (one bill or many), release the check | *For release* → *For closing* |
| 12 | Trucker | Confirm the payment | *Closed* |

### 3.2 Trip status model

| From | Action | Actor (permission) | To |
|---|---|---|---|
| — | Upload / add by hand | Logistics (`upload trips`) | *Pending* (own-fleet trucks: *Confirmed*) |
| *Pending* | Confirm | Trucker (`confirm trips`) | *Confirmed* |
| *Pending* | Decline (with reason) | Trucker | *Declined* |
| *Pending*, *Confirmed*, *Dispatched*, *Closed* (not yet billed) | Ask for another rate (a note) | Trucker | unchanged |
| *Declined* | Reassign to another truck | Logistics | *Pending*, repriced |
| *Pending*, *Confirmed*, *Declined* | Cancel (with reason) | Logistics | *Cancelled* (stores stay on the trip) |
| *Confirmed* | Dispatch (with signature) | Depot (`dispatch trips`) | *Dispatched* |
| *Pending* | Dispatch without confirmation (signature and a tick box) | Depot (`dispatch trips`) | *Dispatched*, tagged *Not confirmed by trucker* |
| *Dispatched* | Mark stops, close | Depot | *Closed* |
| *Closed* | Weekly billing run | System | Trip carries a bill |
| any status (by hand); the daily run takes *Cancelled* and *Closed* (bill closed, or own-fleet not billed) | Archive / bring back | Holders of `archive trips` (Logistics, Manager by default); the daily run when set | unchanged, flagged *archived* |

### 3.3 Bill status model

```
APPROVAL
  Waiting for trucker --confirm--> For 1st approval --approve--> For 2nd approval
  For 2nd approval --final-approve--> For check --check--> Awaiting SI

PAYMENT
  Awaiting SI --invoice--> For process --process (RFP number)--> For release
  For release --release--> For closing --receive--> Closed

EXCEPTIONS
  Waiting for trucker --request adjustment (Trucker)--> Returned
  Returned --resubmit (Logistics)--> Waiting for trucker   (all approvals start again)
  For 1st approval, For 2nd approval, For check or Returned --disapprove--> Archived (trips released)
  For process --return invoice--> Awaiting SI
  For closing --payment not received--> For release
```

| Status | Meaning | Who acts next |
|---|---|---|
| *Waiting for trucker* | Created by the weekly run | Trucker |
| *For 1st approval* | Confirmed by trucker | Logistics |
| *For 2nd approval* | First-approved | Manager |
| *For check* | Second-approved | Finance |
| *Awaiting SI* | Checked; invoice requested | Trucker |
| *For process* | Invoice received | Finance |
| *For release* | RFP number typed | Finance |
| *For closing* | Check released | Trucker |
| *Closed* | Payment confirmed | — |
| *Returned* | Trucker requested adjustment | Logistics |
| *Archived* | Disapproved; its trips are free to be billed again | — |

### 3.4 Core business rules

| ID | Rule |
|---|---|
| BR-01 | **Rate of a stop:** by depot and truck type, using the price in effect on the delivery date: city price, else province-wide price, else the lowest price of the area. If nothing matches, the stop shows **No rate**; it is never priced at zero. |
| BR-02 | **Rate of a trip:** the highest of its stop rates. A trip keeps the rate it was given; later price changes do not alter it. |
| BR-03 | **Truck type:** a trip keeps the truck type its truck had when the trip was uploaded or reassigned. Changing the truck afterwards does not reprice it. |
| BR-04 | **Tax:** each trucker holds one VAT code and one withholding code from the Tax Codes list; a bill copies code, name and rate at the time it is made. VAT is added on top of the trip rates. Withholding is a share of the amount before VAT, shown on the bill and **not** subtracted from the total. A trucker missing either code is not billed until both are set (exempt is `VATIX` / `IC150`, never blank). |
| BR-05 | **Bill number:** the trucker's code followed by a running six-digit number (for example `ADRT000003`). |
| BR-06 | **Weekly run:** every Wednesday (configurable), the closed trips delivered Thursday to Sunday (configurable) of the week before. Monday to Wednesday deliveries, and any older trip closed late, are billed the following Wednesday while *Also bill older trips* is on (default). |
| BR-07 | A bill's **adjustment** (amount and remark) is recorded beside the total; it does not change the total, VAT or withholding. |
| BR-08 | **Charges** change the total but not VAT or withholding; nobody is asked to confirm or approve again. Total = subtotal + VAT + charges. A charge that would take the total below zero is refused. |
| BR-09 | **Own fleet:** a trucker marked Internal bills nothing. Its trips need no confirmation. Driver and crew are paid per trip from the salary matrix (highest of the stores). Two helpers share the crew amount; no helper means no crew pay. There is no allowance or backload deduction in the app: allowances are paid in cash, and a refused backload is charged on an incident report. |
| BR-10 | **Cancelled trip:** its stores stay on it as a record. Cancelling asks what to do with them: by default they do **not** go to the waiting stops (a store that still needs delivery is scheduled again); or the person can put them in the waiting stops, where each store waits for a truck as a new stop. Stops removed from a trip, and backloads, still wait for a truck. |
| BR-11 | **RFP number** is required to move a bill from *For process* to *For release*. |
| BR-12 | **Request adjustment** is available to the trucker only, while confirming a bill. **Disapprove** is for staff reviewers and archives the bill, releasing its trips. |
| BR-13 | A typed trip rate is limited to ₱1 to ₱1,000,000 with two decimals. |
| BR-14 | A trucker sees only their own company's data; permissions that show every company are never given to the Trucker role. |
| BR-15 | **Archiving** hides a trip from the Trips list; it never changes its status, rate or bill. By hand a trip of any status can be archived; the automatic run takes only a trip with nothing left to do (see TRP-13, TRP-14). |

<!-- pagebreak -->

## 4. Functional Requirements

### 4.1 Use-case summary

| UC | Name | Primary actor | Related requirements |
|---|---|---|---|
| UC-01 | Sign in and sign out | Any user | AUTH-01 to AUTH-09 |
| UC-02 | Invite a person with a role | Administrator | USR-08 to USR-13 |
| UC-03 | Maintain master data | Logistics | MD-01 to MD-16 |
| UC-04 | Upload a schedule and create trips | Logistics | SCH-01 to SCH-12 |
| UC-05 | Confirm, decline or question a trip | Trucker | TRP-01 to TRP-09 |
| UC-06 | Assign waiting stops | Logistics | WS-01 to WS-06 |
| UC-07 | Dispatch, record results and close a trip | Depot | DLV-01 to DLV-10 |
| UC-08 | Generate and confirm a weekly bill | System, Trucker | BIL-01 to BIL-10 |
| UC-09 | Approve a bill | Logistics, Manager | BIL-11 to BIL-16 |
| UC-10 | Check, export and pay a bill | Finance | FIN-01 to FIN-10 |
| UC-11 | Add a charge or adjustment | Logistics | CHG-01 to CHG-08 |
| UC-11a | Request, review and approve a billing adjustment | Trucker, Approver 01, Approver 02 | ADJ-01 to ADJ-10 |
| UC-12 | File, approve, contest, validate, charge and resolve an incident | Depot, Depot Head, Trucker, Logistics, Manager | INC-01 to INC-17 |
| UC-13 | Sign in as a driver and follow own trips | Driver | DRV-06 to DRV-17 |
| UC-14 | Share a trip tracking link | Logistics, Depot | TRK-01 to TRK-07 |
| UC-15 | Review pay of own-fleet crew | Logistics, Finance | INT-01 to INT-10 |
| UC-16 | Configure the system | Administrator | SET-01 to SET-14 |
| UC-17 | Review the audit trail | Administrator | AUD-01 to AUD-09 |

### 4.2 Authentication and account (AUTH)

| ID | Requirement | Pri |
|---|---|---|
| AUTH-01 | The system shall let a person sign in with email and password. Failed attempts shall be throttled per email and IP address. | M |
| AUTH-02 | The system shall let a person register an account with first name, last name, email and password; the number of registrations per IP shall be limited (5 per minute, 30 per hour). | M |
| AUTH-03 | A password shall have at least 8 characters including a letter, a number and a special character; the sign-up page shall show strength live as a guide while the server decides. | M |
| AUTH-04 | The system shall offer **Continue with Google** when Google credentials are configured. Accounts shall be matched on Google's stable identifier, then on the verified email; unverified emails, soft-deleted accounts and emails linked to another Google identity shall be refused. | S |
| AUTH-05 | A person who signs up with Google shall be held on a *Complete your profile* page until first and last names are saved; no other page shall be reachable meanwhile. | M |
| AUTH-06 | The system shall provide password reset by email link and password change for a signed-in person (current password required). | M |
| AUTH-07 | A signed-in person shall be able to update their name and email and to close their own account (current password required); closing is a soft delete that drops the account's roles. A Super Admin shall not be able to close their own account this way. | M |
| AUTH-08 | A self-registered account shall receive the *Customer* role, which carries no permissions until the business assigns some; if the role does not exist the account stays role-less and every gated page answers 403. | M |
| AUTH-09 | Logging out in one browser tab shall end the session for all tabs; other tabs shall be sent to the sign-in page on their next action. Session lifetime is 120 minutes. | S |

### 4.3 Users, roles, permissions and invitations (USR)

| ID | Requirement | Pri |
|---|---|---|
| USR-01 | The system shall provide a Users page to list, add, edit and soft-delete users and to give each one or more roles. | M |
| USR-02 | The system shall provide a Roles page to list, add, edit and delete roles and to choose their permissions from the single permission list (Appendix B). | M |
| USR-03 | The *Super Admin* role shall hold every permission, cannot be edited or deleted from the application, and shall be given only to an account the seeder has just created or by another Super Admin. | M |
| USR-04 | **Privilege rule:** nobody shall give, change or remove more access than they hold. Specifically: a role may be given only if the giver holds every permission in it; a user may be edited or deleted only if the account has no permission the editor lacks; one's own roles never change; a role may be created or edited only with permissions the editor holds, and edited or deleted only if the editor holds all of its current permissions. The check shall run on the server. | M |
| USR-05 | The system shall guarantee that at least one Super Admin remains reachable through the application: a Super Admin cannot be deleted and nobody changes their own roles. | M |
| USR-06 | A role that is still assigned to users shall not be deleted. The *Customer* role can be edited but never renamed or deleted. | M |
| USR-07 | The *Trucker* role shall never receive the permissions that show every company (`view trips`, `view bills`, `view incidents`); the server shall refuse them. | M |
| USR-08 | The system shall let an administrator invite people by email, each with a chosen role. The role shall come from the one-time token in the link, never from the email address. | M |
| USR-09 | An invitation shall be single-use, valid for 7 days, stored only as a SHA-256 hash, and replaced when the same address is invited again. | M |
| USR-10 | The privilege rule shall be checked both when the invitation is sent and when the link is used. A bad, used or expired token shall fail and never fall back to a plain sign-up. | M |
| USR-11 | An invited person shall also be able to sign up with Google, provided the Google account's email is the invited address. | S |
| USR-12 | An administrator shall be able to list pending invitations, resend (new token, 7 more days) and cancel them. | S |
| USR-13 | An administrator with `edit users` shall be able to link a user holding the *Trucker* role to a trucker company; that link is what limits the person to that company. Only an account with the Trucker role and no company can be linked. | M |
| USR-14 | The system shall tell the person when their roles change or their password is reset by staff (NTF-05). | S |

### 4.4 Master data (MD)

| ID | Requirement | Pri |
|---|---|---|
| MD-01 | The system shall maintain these lists, each with search, filters, column export and add / edit / delete: **Truckers**, **Internal truckers**, **Trucks**, **Drivers and crew**, **Stores**, **Rates**, **Salary matrix**, **Depots**, **GL accounts**, **Truck types**. Tax codes are maintained on their own page under the settings permissions. | M |
| MD-02 | A truck shall have a unique plate number, a trucker, a truck type, capacities (boxes, pieces) and an optional usual driver. | M |
| MD-03 | A trucker shall have a unique code (the start of its bill numbers), company name, contact, address, BOS code, one VAT code, one withholding code and a GL account. *Truckers* and *Internal truckers* are two lists over the same records, split by fleet. | M |
| MD-04 | A store shall have a unique store code, name, address, city, province, area, sale type and an optional map pin (latitude -90 to 90, longitude -180 to 180). | M |
| MD-05 | A rate shall hold depot, truck type, area, province, optional city (blank = whole province), amount and start date. Several start dates of one place coexist; the price in effect on the delivery date applies. | M |
| MD-06 | The Rates page shall list one row per place (the price in effect today, else the first to come). Each rate shall keep who added it and every change of its price (old price, new price, who, when) in a History drawer. | M |
| MD-07 | A new way of writing a rate amount shall record the change in the rate history. Changes made before history existed are unknown. | M |
| MD-08 | A truck type, GL account or tax code that is in use shall not be deleted; adding a deleted name or code again shall restore it. | M |
| MD-09 | A tax code shall have a type (VAT or Withholding), unique code, description and rate 0 to 100, and optional GL account and VAT-relief fields. A code used by a trucker cannot be deleted or change type. Whoever keeps the master lists shall not thereby be able to change a tax rate (separate permission). | M |
| MD-10 | The system shall import records from an Excel template for truckers, internal truckers, trucks, drivers and crew, rates and the salary matrix. An import shall be validated in full first and saved all-or-nothing, shall offer a *preview* that changes nothing, shall never delete a record, and shall never write users, roles or PINs. Limits: `.xlsx`, 2 MB, 5,000 rows, formulas refused. | M |
| MD-11 | The system shall provide Excel downloads that serve as a blank template or as the current data. | S |
| MD-12 | The system shall sync stores with the company customer list: matched by customer number; add new stores and update changed values; never remove a store; never overwrite a value with a blank. A preview shall be available. The sync shall refuse while there are no stores yet. | S |
| MD-13 | Store sync shall not silently change a trip price: the store's city and province drive rate matching and shall be written with that in mind. | M |
| MD-14 | A trucker shall be able to keep the drivers and helpers of its **own company only** on a My Drivers page (name, role, mobile, email); the driver's code is made by the system; a truck's usual driver cannot be removed by the trucker. | M |
| MD-15 | A soft-deleted record shall be hidden from lists and choices but kept. | M |
| MD-16 | Large lists (stores, rates, salary matrix) shall be paged by the server. | M |

### 4.5 Schedule upload (SCH)

| ID | Requirement | Pri |
|---|---|---|
| SCH-01 | The system shall let a user with `upload trips` upload a schedule as a CSV (up to 2 MB and 2,000 rows) with at least `delivery_date`, `depot`, `plate_number` and `store_code`, and provide a CSV template. | M |
| SCH-02 | Uploading shall create a **preview** that saves nothing, keyed by a random token and visible only to the uploader, kept for one hour. | M |
| SCH-03 | The system shall check every row (date, depot, truck, store) and show each problem against its row. | M |
| SCH-04 | Repeated rows of one store shall be treated as **one stop**, not an error. | M |
| SCH-05 | The user shall be able to correct the five editable columns (date, depot, plate, trip number, store code) in the preview, and copies of one stop shall be corrected together. The check shall run again after each edit. | M |
| SCH-06 | Submitting shall re-check and then save every trip, or nothing if any row has a problem. | M |
| SCH-07 | The system shall price each trip by BR-01 to BR-03, setting the trip's own truck type. | M |
| SCH-08 | A trip on an outside trucker's truck shall be *Pending* and the trucker shall be told; a trip on an Internal trucker's truck shall be *Confirmed* and priced from the salary matrix (BR-09). | M |
| SCH-09 | A user shall be able to save a checked file as a **draft** (up to 20 per person, each up to 2,000 rows), reopen it later (it is re-checked on opening) and delete it; a draft is used up when submitted. Drafts are private to their owner. | S |
| SCH-10 | A user with `upload trips` shall be able to add a **single trip by hand** (date, depot, truck, store codes, optional call time, trip number, boxes, pieces, helper), which shall pass through the same checks and pricing as an upload. | M |
| SCH-11 | A store listed on a stop that is not found shall be reported, not guessed. | M |
| SCH-13 | A truck's trips of one day shall be numbered by **trip number**: empty or 1 is the first trip, 2 the second, 3 the third; rows with the same truck, day and trip number are the stops of ONE trip. A trip added by hand without a number takes the truck's next free one. | M |
| SCH-14 | A trip that is a copy of another (same depot, truck and day with the very same stores, whatever its trip number) shall be refused, in a file and by hand. | M |
| SCH-12 | An upload shall not be able to bypass a rule a CSV could not (editing and drafts grant nothing more than a fresh upload). | M |

### 4.6 Trip lifecycle (TRP)

| ID | Requirement | Pri |
|---|---|---|
| TRP-01 | The system shall list trips as cards with filters (status, plate or trucker, delivery dates, depot, trucker, *no rate*). A trucker shall see only their own company's trips. | M |
| TRP-02 | The trip page shall show its stops in order, status, a plain-words hint of what happens next, the actions this person has, files, and (when enabled) a map. | M |
| TRP-03 | A trucker shall be able to **confirm** one or many *Pending* trips (up to 500 at once); trips not *Pending* or of another company are left alone and counted in the message. | M |
| TRP-04 | A trucker shall be able to **decline** a *Pending* trip with a reason. Every decline shall be recorded in a decline log that a later reassignment does not erase. | M |
| TRP-05 | A trucker shall be able to **ask for a new rate** (₱1 to ₱1,000,000, two decimals) with a reason on a trip that is not billed yet. The request is a note on the trip: it shall not change the trip's status and the trucker can still confirm or decline it. Logistics shall be told, shall see the request on the bill, and shall answer it there (accept by saving the new rate, or keep the rate) while the bill is *Waiting for trucker* or *Returned*. | M |
| TRP-06 | Logistics shall be able to **accept** the requested rate (the trip keeps it and the rate is locked) or **keep** the current rate; the trip returns to *Pending* and the trucker is told. | M |
| TRP-07 | Logistics shall be able to **set a trip's rate** by hand; a typed rate is locked against repricing. This is refused once the trip is on a bill (the rate is then changed on the bill) and on own-fleet trucks (use pay). | M |
| TRP-08 | Logistics shall be able to **reassign** a trip to another truck: it returns to *Pending* and is repriced (an Internal truck: *Confirmed* and priced from the salary matrix). | M |
| TRP-09 | Logistics shall be able to **cancel** a trip with a reason. Its stops stay on it; the person chooses whether they also go to the waiting stops. | M |
| TRP-10 | Logistics or the Depot shall be able to add a stop by store code to, and remove a stop from, a *Pending* or *Confirmed* trip; a removed stop goes to the waiting list, or, when the person chooses *Remove it*, is kept on record under *Sent away* and not scheduled again (*Put back* returns it to the waiting list). | M |
| TRP-11 | Every state change shall lock the trip and re-check its status inside a transaction, so two simultaneous clicks cannot both succeed. | M |
| TRP-12 | A trip whose stop has no rate shall show **No rate** and be listed on the dashboard reminder. | M |
| TRP-13 | A trip **in any status** shall be **archivable by hand** by whoever holds the permission `archive trips` (a checkbox on the Roles page; Logistics and the Manager by default): it leaves the Trips list and its counts and stays on its bill and in the reports; the *Archived* filter shows it, and it can be brought back. Archiving is a flag, never a status. | S |
| TRP-14 | An administrator shall be able to set, in System Configuration, a number of days after which finished trips (*Cancelled*, or *Closed* with its bill *Closed*, or *Closed* on an own-fleet truck that is not billed) are archived automatically each day (0 = only by hand). A trip a person brought back shall not be archived again by it. | S |

### 4.7 Waiting stops (WS)

| ID | Requirement | Pri |
|---|---|---|
| WS-01 | The system shall list stops waiting for a truck with filters (depot, store name or code, kind: *backload* or *unassigned*). | M |
| WS-02 | Logistics shall be able to assign one stop, or many selected stops (up to 300), to a *Pending* or *Confirmed* trip of the same depot. The trip is repriced once. Stops that are no longer waiting are left alone and counted. | M |
| WS-03 | The person shall be able to send a waiting stop, singly or ticked in bulk (up to 300), somewhere other than a trip: **to Transpotify** (another logistics app) or **returned to the farm**, choosing the depot it returns to, with an optional note (up to 500 characters). The stop leaves the waiting list; nothing is sent to Transpotify. | M |
| WS-06 | A stop that was sent away shall stay on record under *Sent away* (where it went, the depot, who, when, the note), shall not be assignable to a trip, and shall be put back in the waiting list by one action. | M |
| WS-04 | A store already on the target trip shall not be added twice by the code entry; the same safeguard on bulk assign is a known gap (§9.4, T14). | S |
| WS-05 | A cancelled trip's stores shall appear here only when the person chose *Put them in the waiting stops* while cancelling (BR-10). | M |

### 4.8 Dispatch and delivery (DLV)

| ID | Requirement | Pri |
|---|---|---|
| DLV-01 | The Depot shall be able to **dispatch** a *Confirmed* trip by capturing the driver's signature on screen. The signature shall be a real PNG (verified by its bytes, at most 300,000 characters) and kept privately. | M |
| DLV-12 | The Depot shall also be able to dispatch a trip that is still *Pending* (the trucker has not answered). It shall tick a box that says so, the trip shall carry the tag **Not confirmed by trucker** from then on (on the trip, in the trip list, and after it is closed), and the trucker's company shall be notified. The trucker shall not be able to confirm it afterwards (the truck is already out); the tag stays. A trip that is *Declined* or *Cancelled* shall not be dispatched. | S |
| DLV-02 | While a trip is *Dispatched*, the Depot shall mark each stop **Served** or **Backload** with optional remarks; partial saves are allowed. | M |
| DLV-03 | **Closing** a trip shall require a result for every stop. A backload shall create a new waiting stop for the same store whose remark starts with *Backload:*. | M |
| DLV-14 | A trip shall **close without a separate button press** once every store has a result (*Served*, *Backload* or *Cancelled*) and the user answers yes to one "Close this trip?" question, provided closing is allowed: every Served store has its file(s), every Cancelled store has a note, and DLV-11 is satisfied. Otherwise the answers shall be kept, the trip stays *Dispatched* and the message says what is left; the *Close trip* button remains for that case. | M |
| DLV-11 | A trip that has a driver shall not be closed until the driver has pressed *Start trip*, while that button is on in System Configuration (the Close button is disabled with the reason and the server refuses the close). With no driver named, or the button off, the rule does not apply. | M |
| DLV-04 | The Depot or Logistics shall be able to attach **documents** to a stop (delivery receipts, photos): up to 10 per stop, `jpg`, `png`, `webp` or `pdf`, 8 MB each, only while the trip is *Confirmed*, *Dispatched* or *Closed*. Files are private and served only through authorised routes. | M |
| DLV-05 | A trucker shall be able to see a stop's documents of their own company but not add or remove them. After the trip is billed only Logistics (`manage trips`) can remove one. | M |
| DLV-13 | An administrator shall be able to set, in System Configuration (*Stop files*), the **files a stop carries** for each store sale type, *Consignment* and *Outright*: a name (for example *Delivery receipt*), an example picture or PDF, and how many files of it (1 to 10). The depot shall add each file to a stop as one of those kinds, up to its number, and a store marked *Served* shall need every kind in full before the trip can be closed (the message names what is short). A store whose sale type has nothing set keeps DLV-04 (any files). The bill shall name the kinds of a stop's files. | M |
| DLV-06 | The bill's readers shall be able to open the stop documents of the trips on that bill without a trip permission, limited to those trips. | S |
| DLV-07 | On an own-fleet trip the Depot or Logistics shall be able to set the driver and helpers; Logistics (`manage trips`) may type the driver and crew amounts. | M |
| DLV-08 | When an own-fleet trip closes, the setting *After a trip is closed* shall be copied onto the trip as its pay mode, so a later change of setting never pays a trip twice. | M |
| DLV-09 | The system shall record who confirmed, dispatched and closed a trip, and when. | M |
| DLV-10 | The depot's result is a mark at the depot, not at the store: it is not a location. | S |

### 4.9 Weekly billing and the bill workflow (BIL)

| ID | Requirement | Pri |
|---|---|---|
| BIL-01 | The system shall run the billing job daily at 06:00 and bill only on the configured run day (default Wednesday). Logistics with `generate bills` shall also be able to run it by hand for chosen dates. | M |
| BIL-02 | The run shall create **one bill per trucker and charging company** (the *Charging company* of each trip's depot; depots with none share one bill) containing its closed, unbilled trips delivered in the billing period (default Thursday to Sunday before the run), plus older unbilled closed trips while *Also bill older trips* is on. Each bill has its own number and goes through the flow on its own. | M |
| BIL-03 | Any query for trips to bill shall exclude trips already on a bill, so a trip is never billed twice. | M |
| BIL-04 | A trucker lacking a VAT code or a withholding code shall be skipped and reported. | M |
| BIL-05 | A bill shall copy the VAT and withholding code, name and rate from the trucker at the time it is made and compute subtotal, VAT, withholding and total per BR-04 and BR-08. Later changes to the trucker's codes shall not alter an existing bill. | M |
| BIL-06 | A bill number shall be unique and follow BR-05. | M |
| BIL-07 | Each bill shall keep a **history** of every step (who, when, remark). | M |
| BIL-08 | The system shall tell the party that the bill now waits for (the trucker, or the staff holding the next permission) through a notification. | M |
| BIL-09 | The bill list shall show a count per status and filters (status, search, trucker, period); a trucker shall see only their own bills. | M |
| BIL-10 | The bill page shall show its trips, amounts, history and only the buttons the person may use at the bill's current status. | M |
| BIL-11 | The workflow shall be data-driven: each button, the status it moves from and to, and its permission are defined in one table (`BillFlow::STEPS`), and routes are made from it. | M |
| BIL-12 | The trucker shall be able to **confirm** the bill (→ *For 1st approval*), or **request adjustment** with a reason (→ *Returned*). | M |
| BIL-13 | Logistics shall be able to give **1st approval** (→ *For 2nd approval*); the Manager **2nd approval** (→ *For check*). | M |
| BIL-14 | Reviewers shall be able to **disapprove** with a reason: the bill is *Archived* and its trips are released so they can be billed again. | M |
| BIL-15 | Logistics shall be able, on a *Returned* bill only, to change a trip's rate or take a trip off the bill, then **resubmit** it with a reason; it returns to *Waiting for trucker* under the same number and every approval starts again. | M |
| BIL-16 | A bill step shall be checked twice: the route requires some bill-step permission, then the controller requires the permission for that step at the bill's status, and the change is made under a row lock that re-checks the status. A step that does not fit the status shall be refused with an error. | M |
| BIL-27 | **Who gives an approval shall be a list of named people, and only people whose role allows it** (2026-12-23): a person gives an approval only when they hold the approval permission (`... approvals`, with the permission to see what is approved) **and** are picked on the level; taking the permission away stops them at once. the 1st approval, the 2nd approval and the check of a bill, and approving, validating and charging an incident report, are each given by the people an administrator picks on the *Approval Matrix* page (`manage approvals`, Super Admin only; one list per level, staff accounts only). Anyone on the list can give it and only they are told when it waits. A change shall apply at once to bills and reports already waiting; a Super Admin shall always be able to give any approval; and nobody shall approve what they changed or filed themselves (a bill: whoever changed a rate, took a trip off, set the adjustment or sent it again; a report: its filer). There is no extra level for a large bill. | M |

### 4.10 Finance processing (FIN)

| ID | Requirement | Pri |
|---|---|---|
| FIN-01 | Finance shall be able to **check** a bill (→ *Awaiting SI*), asking the trucker to send the sales invoice. | M |
| FIN-02 | The trucker shall be able to upload the **sales invoice**: an SI number and 1 to 10 files (`jpg`, `png`, `webp`, `pdf`, 8 MB each) (→ *For process*). | M |
| FIN-03 | Finance shall be able to **return the invoice** with a reason (→ *Awaiting SI*). | M |
| FIN-04 | Finance shall be able to **export the bills in *For process* to a BOS Excel file** with the 20-column upload layout, one line per bill and depot profit center (amount before VAT), then one line per charge (exempt codes), carrying the billing period after the bill number in *Remarks*. | M |
| FIN-05 | The BOS file shall write cells as text or numbers, never as formulas. | M |
| FIN-06 | Finance shall be able to type the **RFP number** for one bill or for many bills at once (up to 200, empty boxes skipped, an existing number not replaced); a *For process* bill with a number moves to *For release*, and one notification covers all of them. | M |
| FIN-07 | The RFP number shall be required to move *For process* → *For release* (BR-11). | M |
| FIN-08 | Finance shall be able to **release** the check (→ *For closing*). | M |
| FIN-09 | The trucker shall be able to confirm **I received the payment** (→ *Closed*, final) or report **Payment not received** with a reason (→ *For release*). | M |
| FIN-10 | The BOS template places the VAT code under *Vat Code Name* and the name under *Vat Code*; the system copies the template as given (to be confirmed, §9.2, T1). | S |

### 4.11 Charges and adjustments (CHG)

| ID | Requirement | Pri |
|---|---|---|
| CHG-01 | Logistics (`adjust bills`) shall be able to add or deduct a named **charge** on a bill **in any status**, including a paid bill. | M |
| CHG-02 | A charge shall be picked from the GL accounts list (number and name); the number is copied to *GL Account* and the name to *Item Remarks* of its BOS line. It shall have an amount (0.01 to 99,999,999, two decimals), a kind (add or deduct) and optional remarks (up to 255). | M |
| CHG-03 | A charge shall not carry VAT or withholding, and shall not require anyone to confirm or approve again. | M |
| CHG-04 | A charge that would take the total below zero shall be refused. | M |
| CHG-05 | Logistics shall be able to remove a charge in any status; the bill history keeps what was on the bill. | M |
| CHG-06 | Logistics shall be able to record an **adjustment** (amount and remarks) beside the total; it changes nothing else (BR-07). | M |
| CHG-07 | A bill charge can be made only on a **validated** incident report (INC-11, INC-15), by the manager (`charge incidents`): it shall go on the bill of the trip, or wait unattached until the trip is billed. Any way of taking a trip off a bill, releasing it, or copying it shall take, release or carry its incident charges with it. | M |
| CHG-08 | Charges changed on a bill that is already approved, invoiced, exported or paid shall not notify anyone or correct the invoice or BOS entry (to be confirmed with Finance, §9.2, T10). | S |

### 4.12 Statements and exports (STM)

| ID | Requirement | Pri |
|---|---|---|
| STM-01 | Each bill shall be available as a **printable page**, an **A4 PDF** (`Billing_<number>.pdf`) and an **Excel file** (`Billing_<number>.xlsx`), all from one data source so the paper agrees with the screen. | M |
| STM-02 | The statement shall list trips and their stores (one row per store in Excel), then VATable or VAT-exempt amount, VAT, charges, withholding, total and adjustment, with the bill's own tax codes and rates, and signature lines for *Confirmed by*, *Checked by* and *Approved by*. | M |
| STM-03 | Every statement value shall be escaped; an Excel text cell shall be stored as text so a charge named `=…` is not a formula. | M |
| STM-04 | A trucker shall be able to open statements of their own company's bills only. | M |

### 4.13 Own-fleet pay (INT)

| ID | Requirement | Pri |
|---|---|---|
| INT-01 | A trucker marked *Internal* shall bill nothing; its trips are *Confirmed* on upload. | M |
| INT-02 | Pay shall be looked up in the **salary matrix** by depot, truck type and destination, the destination being matched with the store's name, city, province, then area; the trip takes the highest of its stores. | M |
| INT-03 | Two helpers shall share the crew amount; with no helper there is no crew pay. | M |
| INT-04 | The trip shall hold no allowance and no backload deduction: allowances are paid in cash outside the system and a refused backload is charged on an incident report. The table amount is the whole pay; the sheet's basic rates belong to payroll. | M |
| INT-05 | The setting **After a trip is closed** shall choose: a pay summary (default), the normal bill flow, or only shown on the trip. | M |
| INT-06 | The **Crew Pay** page shall list pay per driver and helper of closed internal trips marked for the summary, for a chosen period (weekly, biweekly or monthly; days and anchor are settings), and download it as Excel. | M |
| INT-07 | The Crew Pay page and file shall require `view crew-pay`. | M |
| INT-08 | The system shall never pay one trip twice through the pay mode copied at closing. | M |
| INT-09 | A trip priced from the salary matrix shall be repriced by `Trip::reprice` when its truck changes; any new way of making or changing an internal trip shall set the internal flag and price it. | M |
| INT-10 | Limitations: a trip's pay can still be edited after its week is paid (no "paid" mark) and helpers are typed names (§9.4, T13). | S |

### 4.14 Incidents (INC)

| ID | Requirement | Pri |
|---|---|---|
| INC-01 | The **Depot** (and the Depot Head) shall be able to **file** an incident report on a *Dispatched* or *Closed* trip (from dispatch onwards, never before): type (accident, breakdown, delay, damaged, missing, other), time (not in the future), description (up to 2,000), optional store on the trip, optional location, and up to 5 photos (`jpg`, `png`, `webp`, 8 MB each). Logistics, the manager and a trucker shall not be able to file one. | M |
| INC-02 | The report shall copy the trip's truck and company as they were, so a later reassignment does not show the old report to a new company. | M |
| INC-03 | The trip shall be locked and its company re-checked while the report is written. | M |
| INC-04 | A filed report shall tell only the people who hold `approve incidents` (the depot head); the company and Logistics are told when it is approved. | M |
| INC-05 | A report shall change nothing on the trip or its rate. | M |
| INC-06 | Logistics (`resolve incidents`) shall be able to **resolve** an open incident with a note and **reopen** a resolved one. | M |
| INC-07 | The incidents list shall show cards, newest first, 20 per page, with filters (status, type, search, dates, trucker). Without `view incidents` a person sees only their own company's. | M |
| INC-08 | A person with `charge incidents` (the manager) shall be able to add or withdraw **bill charges** on a **validated** incident report, and **must** enter them: a validated report stays on the manager's list until a charge is entered. Every charge shall be named after, and booked to, the one GL account picked in System Configuration → Billing; with none picked, no charge can be added. | M |
| INC-09 | An incident's charges shall be shown only to people who may see bills (or charge incidents), never to the Depot. A company shall see an incident only after it is approved. | M |
| INC-10 | Photos shall be private, named by the system and served only through the incident route after the company check. | M |
| INC-11 | A filed report shall be **pending**: only staff see it, nobody can resolve, validate or charge it, until someone with `approve incidents` (the depot head) approves it or turns it down with a reason. A turned down report shall never be shown to the company. | M |
| INC-12 | The person who filed a report shall **never** approve it, turn it down or validate it; the server shall refuse it under a row lock, whatever the screen shows. | M |
| INC-13 | An approval shall tell the company (a trucker account), Logistics and the person who filed it, and open a **time to contest** (System Configuration → Billing, default 5 days, 0 to 30; 0 = none). | M |
| INC-14 | The company (`contest incidents`, own company only) shall be able to **contest** an approved report **once**, with a reason (up to 1,000) and up to 5 photos, before the time ends and before Logistics validates it. Staff shall not contest for a company. | M |
| INC-15 | **Logistics** (`validate incidents`) shall **validate** an approved report, weighing the depot's report and the company's contest, once the time to contest is over or the company contested: validating lets the report stand (an open contest is denied), withdrawing drops it (an open contest is accepted, its charges are dropped); a note is required to withdraw. Logistics shall be able to **attach files** (up to 10 photos or PDFs, 8 MB each) to an approved report, on their own or with the decision, which everyone who can see the report can open. The decision is final, tells the company and the person who filed it, and on a validation the manager. | M |
| INC-16 | A charge shall go on a bill only when its report is approved and validated. The weekly run shall take such charges for the trips it bills; a trip already on a bill shall get them within the hour (`incidents:apply-charges`) and straight after a charge is added. A deduction larger than the bill shall stay off. | M |
| INC-17 | The depot head shall see *Reports to approve*, Logistics *Reports to validate*, the manager *Reports to charge* and the company *Reports you can contest*, in the work queue and the floating stickers; each event shall notify the people concerned. | M |

### 4.14a Billing adjustment requests (ADJ)

| ID | Requirement | Pri |
|---|---|---|
| ADJ-01 | A **trucker** (`request adjustments`, an account with a company) shall be able to file a **Billing Adjustment Request** for a billing discrepancy: the **bill** it is about (its own company's, not disapproved), optionally a **trip on that bill**, whether to **add to** (positive) or **take off** (negative) the next bill, the **amount** (above zero, 2 decimals) and a supporting **explanation** (up to 2,000). Each request is linked to the earlier bill or trip. | M |
| ADJ-02 | A request shall be routed to **Approver 01**, who sends it on to Approver 02 or turns it down with a reason. **Two-level approval is required**: Approver 02 shall not be able to answer before Approver 01. | M |
| ADJ-03 | **Approver 02** shall set the **final approved amount**, which may differ from the amount requested, or turn the request down with a reason. **Only the final amount is applied.** | M |
| ADJ-04 | Approver 01 and Approver 02 shall be **named people** picked in the Approval Matrix (levels `adjustment_first`, `adjustment_final`), not roles; a Super Admin can always give either. | M |
| ADJ-05 | An approved adjustment shall be **carried onto the next bill** of that trucker automatically by the weekly run (on the bill of the same charging company as the bill it is about, else the first bill made), as a charge with no VAT or withholding, booked to the one GL account picked in System Configuration → Billing; with none picked it cannot be approved. | M |
| ADJ-06 | An adjustment **shall not be applied more than once**: it makes one charge that sits on one bill, a disapproved bill hands it to the next bill, and a charge from an adjustment cannot be removed from a bill by hand. | M |
| ADJ-07 | A deduction that would take a bill below zero shall stay off the bill and wait for a later one; the run shall not fail. | M |
| ADJ-08 | Each answer shall be a row-locked change that re-checks the status, so two clicks answer once and a decided request cannot be answered again. | M |
| ADJ-09 | A company account shall see only its own requests (another company's is a 404); staff who view adjustments, or give either approval, see every company. The Trucker role shall not hold `view adjustments`. | M |
| ADJ-10 | Approver 01 shall be told of a new request, Approver 02 when it is sent on, and the company of every outcome, with the amount asked for when the final amount differs; the work queue and stickers shall show each approver *Adjustments to review* / *Adjustments to approve*. | M |

### 4.15 Drivers and the driver pass (DRV)

| ID | Requirement | Pri |
|---|---|---|
| DRV-01 | A driver shall **not** be a user account. | M |
| DRV-02 | A trucker (`manage drivers`) shall make **one login link** for the company (a 40-character secret), replace it (the old address dies at once) or turn it off. Phones already signed in stay signed in when the link changes. | M |
| DRV-03 | A trucker shall give a driver (not a helper) a **PIN** of exactly 6 digits. Easy PINs (`000000`, `123456`, `654321`, `123123`, `121212`) shall be refused. A PIN is stored hashed and never shown again. | M |
| DRV-04 | A trucker shall be able to change a PIN, **unlock** a driver, turn a driver's access off, and **sign everyone out**; each of these shall end the affected phones' sessions. | M |
| DRV-05 | My Drivers shall show each driver's last sign-in and lock state. | S |
| DRV-06 | A driver shall open the company's link, see the company name and the drivers who have a PIN as a short name ("Juan C."), tap their name and type the PIN. A name that is not on the list shall answer exactly as a wrong PIN. | M |
| DRV-07 | **Five wrong PINs** in a row shall lock that driver for 15 minutes (the right PIN is refused too), counted under a row lock; the sign-in shall also be throttled per phone. | M |
| DRV-08 | The phone shall keep an encrypted cookie for 30 days that is re-checked in one query on every request: the PIN must still be on with the same session version, the driver must still exist as a *Driver*, and the company must not be deleted. | M |
| DRV-09 | A driver's page shall show only the trips whose driver is theirs: confirmed trips from today on, cancelled ones marked, trips on the road, completed ones of the last 14 days (at most 60), each with plate, truck type, depot, call time and stores in order (name, address, city, province, delivered or not, a link to open the place in a map). | M |
| DRV-10 | A driver's page shall **never** show a rate, pay, bill, helper, signature, file, remark or reason; the view shall be given picked fields only, never a trip row. | M |
| DRV-11 | Every driver page reply shall be `no-store`, `noindex` and `no-referrer`; forms shall redirect by route name, never "back". | M |
| DRV-18 | When maps are on, a driver's page shall draw the stores of each trip still to drive (at most the first 3 on the page) in order, with results; never the depot, a rate or any other field of the trip. | S |
| DRV-12 | The page shall refresh itself about every 2 minutes (not while live position is on, which would end its timers). | S |
| DRV-13 | A driver shall be able to sign out of the phone. | M |
| DRV-14 | The driver's sign-in shall not be audited (the audit trail records signed-in users); the trucker's own actions on the pass shall be. | M |
| DRV-15 | A trip shall belong to a driver through the trip's driver. It starts as the truck's usual driver (or comes from the pay form on own-fleet trucks). | M |
| DRV-16 | Not built: drivers cannot report problems, add delivery photos or mark a store; there is no push or SMS; helpers cannot sign in (§9.4, T16). | — |
| DRV-17 | A trucker (own company) or Logistics shall be able to name another driver of that company on a single outside trip that is *Pending*, *Confirmed* or *Dispatched*; the truck's usual driver shall not change. A helper or another company's driver shall be refused. | M |

### 4.16 Tracking link (TRK)

| ID | Requirement | Pri |
|---|---|---|
| TRK-01 | A user with `share trips` shall be able to make a trip's tracking link (a 40-character secret) and turn it off; a new link has a new address. A trucker account may share only its own company's trips. | M |
| TRK-02 | The link shall work without sign-in until 7 days after the trip is completed or cancelled. Making a link for a cancelled trip, or one that would already have ended, shall be refused. | M |
| TRK-03 | The public page shall show the status (*Scheduled*, *Confirmed*, *On the road*, *Completed*, *Cancelled*), plate, truck type, depot, date, call time, departure and completion time, and each store with city, province and *Waiting* / *Delivered* / *Not delivered*. | M |
| TRK-04 | The page shall **never** show a price, pay, driver or helper name, trucking company, signature, file, remark, reason or incident; a decline or rate request shall read *Scheduled*. The view shall be given picked fields only. | M |
| TRK-05 | The page shall be sent `noindex`, `no-referrer` and `no-store`, and limited to 60 requests per minute; the token shall be kept out of the audit trail. | M |
| TRK-06 | The page shall show stores as pins when maps are on and public tracking is allowed, never the depot. | S |
| TRK-07 | The page shall refresh itself periodically to show progress. | S |

### 4.17 Maps and live position (MAP)

| ID | Requirement | Pri |
|---|---|---|
| MAP-01 | The system shall let a store and a depot carry a pin; the add and edit forms shall draw a map to drop it on. The server shall decide how the pin was set (`manual`, `address`, `city`). | S |
| MAP-02 | The command `truckrbill:geocode` shall find pins for stores with none from their addresses, then their city (approximate, drawn dashed), at about one request per second, without ever replacing a person's pin. | S |
| MAP-03 | The trip page shall draw the depot and the stores in order, with a check on served stores and a cross on backloads. | S |
| MAP-04 | **Off means off**: when maps are switched off, no view shall print a map and no browser shall contact a tile server. | M |
| MAP-05 | The map style address shall be an administrator setting, HTTPS only, validated and re-checked on read. | M |
| MAP-06 | Live position shall be **opt in** (all switches off by default) and off while maps are off. | M |
| MAP-07 | Nothing shall be read from the phone until the driver presses **Start driving** (or **I arrived**) and allows location in the phone's own prompt; the page shall say what is shared and that sharing stops with *Stop* or when the trip closes. | M |
| MAP-08 | The system shall accept a position only from the driver's own trip while it is *Dispatched*; coordinates shall be validated and a point sooner than half the interval ignored. | M |
| MAP-09 | Staff with `view trips` shall see the truck on the trip page; the trip's own company only when the audience setting allows; another company shall get 404. | M |
| MAP-10 | The tracking link shall show the truck only when allowed, rounded to about 100 m, only while on the road, and with **no trail**. | M |
| MAP-11 | Points older than the retention setting (default 7 days; 0 keeps only the latest point) shall be deleted nightly, even while the feature is off. | M |
| MAP-12 | *I arrived* shall keep a time and, if allowed, one place on the stop, shown to whoever may watch the truck while the button is on. | S |
| MAP-13 | Location shall not be read in the background; a locked phone or a closed tab stops it and the trip page shows *last seen N minutes ago* (§9.4, M3). | S |
| MAP-14 | The privacy text shall state what is read, when and for how long, and shall be updated when what is recorded changes. | M |
| MAP-15 | *Start trip* (off until an admin turns it on; off with maps) shall let the driver of a trip that is *Dispatched* keep its start time and, if allowed, one place on the trip; the first press stands; staff see it on the trip page, never the tracking link. With live position on, the same press shall also start sharing the truck's place, and the form shall say so. | S |
| MAP-16 | While the truck is on the road the driver's page shall guide the driver step by step: *Start trip* first (floating at the bottom, asking first), then each store in order; only the store whose turn it is shall have its *I arrived* and map buttons. | S |

### 4.18 Notifications (NTF)

| ID | Requirement | Pri |
|---|---|---|
| NTF-01 | The system shall tell the right people about each event: a trucker company, or the staff holding a permission. Notifications shall be created **after** the event's transaction has committed. | M |
| NTF-02 | A **bell** with an unread badge and a Notifications page (20 per page, mark all read) shall show a person's own notifications; each has a title, body and a link that opens the page only if the person may. | M |
| NTF-03 | The bell shall refresh about every second while the tab is visible, without losing the flash message of a form that has just been submitted. | M |
| NTF-04 | Delivery shall be **queued**: the request pushes one job; a worker writes all recipients in one bulk insert, with 3 tries and backoff. A failure to queue shall never fail the change. | M |
| NTF-05 | Events include: user registered (to watchers), role changed, password reset by staff, trip declined, trip rate requested (to who adjusts bills), trip cancelled, incident filed (to the depot head), incident reported (to the company when approved), incident approved (to Logistics), incident approved or turned down (to who filed it), incident contested (to Logistics), incident validated or withdrawn, incident to charge (to the manager), incident resolved, and a bill arriving in a status that waits for a party. A new event shall add a constant, a method and two texts (person and watcher). | M |
| NTF-06 | **Watchers** chosen in System Configuration shall receive a copy of every event except the ones they caused themselves; staff-only events go only to them. A person who is also a watcher shall get one notification, in their own words. | S |
| NTF-07 | An optional **email copy** (off by default) shall send the same text by email to everyone who got the bell notification, branded with the app's name, colours and logo. The email job shall not be retried, so nobody is emailed twice. | S |
| NTF-08 | A trucker shall be emailed only through a linked account (§9.4, T3). | S |
| NTF-09 | Read notifications shall be pruned daily. | S |

### 4.19 Audit trail (AUD)

| ID | Requirement | Pri |
|---|---|---|
| AUD-01 | The system shall record, by **one middleware** and not by calls in controllers, every change a signed-in person makes (POST / PUT / PATCH / DELETE) whatever the result: success, refused by a rule (*failed*), refused by access (*denied*) or an error. | M |
| AUD-02 | Each entry shall hold who (name and email copied), what (a readable sentence), which record (id and label copied before the request ran), what changed (field: before → after), what was sent, IP, browser and time. | M |
| AUD-03 | Sign-in, sign-out, failed sign-in (the address typed, never the password), lockout, registration and password reset shall be recorded. | M |
| AUD-04 | The audit trail shall never store passwords, tokens, secrets or PINs (any input whose name contains `password`, `token`, `secret`, `pin`, `card`, `cvv` is hidden), nor uploads (only file names), nor query strings, nor guests' requests. | M |
| AUD-05 | The audit trail shall be **append only**: no route updates or deletes an entry; the only delete is the pruning command (`audit:prune`, daily, default 365 days, 0 keeps forever), which itself writes a system entry. | M |
| AUD-06 | An audit failure shall be logged and shall never affect the person's request. | M |
| AUD-07 | A person with `view audit-logs` shall be able to list (25 / page by default, filters), open one entry and export up to 10,000 rows to CSV (cells starting `= + - @` prefixed). The export is itself recorded. | M |
| AUD-08 | A controller that refuses with a redirect shall flash an error so the entry is recorded as *failed*. | M |
| AUD-09 | Page views may be logged by configuration (`AUDIT_LOG_VIEWS`), never table feeds or polls. | C |

### 4.20 Dashboard and action stickers (DSH)

| ID | Requirement | Pri |
|---|---|---|
| DSH-01 | The dashboard shall be built from **widgets**, each behind its own permission, listed in one registry. Data shall be read **only** for widgets the person may see. | M |
| DSH-02 | The nine widgets are: *Deliveries today*, *Waiting for you* (work queue), *Worth a look* (reminders: no trips tomorrow, trips without a rate, stops without a truck), *Delivery calendar*, *Money* (not yet paid, paid this month, delivered this month), *Bill pipeline*, *Weekly trend*, *Delivery success*, *Trucker comparison*. | M |
| DSH-03 | A widget that has nothing to show shall be left out. Each line that links to a page shall also require that page's permission. A trucker account shall count only its own company. | M |
| DSH-04 | The five management widgets (money, pipeline, trend, delivery, trucker comparison) shall cover every company and be seeded to the Manager only. | M |
| DSH-05 | A **floating action sticker** corner shall appear on every signed-in page with one sticker per thing the person must act on (an approval, a trip to confirm, an invoice to send), each with a count, linking to that list filtered by status, approvals first. It shall use the same permission and numbers as *Waiting for you*. | S |
| DSH-06 | Stickers shall refresh on page load, soft navigation, a bell arrival and every minute; the handle shall be draggable and its place remembered. | S |
| DSH-07 | The sidebar's groups (Operations, Master Data, Access) shall each have an overview page with a card per page the person may open and a few figures, scoped as the lists are. A group with nothing the person may open shall be a 404. | S |
| DSH-08 | A page search (*quick links*) in the top bar shall let a person with `view quick-links` jump to a page they may open. | C |

### 4.21 System configuration (SET)

| ID | Requirement | Pri |
|---|---|---|
| SET-01 | System Configuration (`view settings` / `edit settings`) shall be one form with tabs; a refused save shall store nothing and show the errors above the save bar. | M |
| SET-02 | **Branding:** app name (1 to 60 characters, plain text), logo (raster only: `jpeg`, `png`, `jpg`, `webp`, 2 MB; SVG and GIF refused), and colour theme chosen from a fixed list (default *Emerald*; light and quiet look; dark mode switch). | M |
| SET-03 | **Billing:** run day (default Wednesday), first and last delivery day (default Thursday and Sunday), *Also bill older trips* (default on), the *time to contest* an incident report (default 5 days) and the one *GL account for incident charges*. | M |
| SET-04 | **Own fleet:** what happens after closing (summary / bill / show), pay period (weekly, biweekly, monthly) with its weekday, anchor date and month day. | M |
| SET-05 | **Notifications:** the watchers and the email switch (off by default); the page shall warn when the mailer only logs. | M |
| SET-06 | **Maps:** show maps, public tracking map, style address (HTTPS), starting view, live position switches (live, interval, audience, show on tracking link, retention days), *I arrived* button. | M |
| SET-07 | **Public pages:** support email, phone, hours and Markdown help text; privacy policy and terms of service text and contact email. | M |
| SET-08 | Settings shall be read from **one cached array**; a write shall drop it. | M |
| SET-09 | The page shall show what was edited with an *Edited / Was / Undo* indicator, and the colour theme preview shall be applied before saving. | C |
| SET-10 | A change of theme shall reload the page once after Save, because soft navigation does not replace the page head. | M |
| SET-11 | An unsaved-changes prompt shall protect drawers, modals and forms. | S |
| SET-12 | Each administrator's page guide ("?") shall explain the page; a guide that names a feature shall be shown only to those who have it. | C |
| SET-13 | An unsaved key shall fall back to its built-in default. | M |
| SET-14 | Secrets (Google, mail, database credentials) shall live in the environment file only, never in settings. | M |

### 4.22 Public pages and the installable app (PUB, PWA)

| ID | Requirement | Pri |
|---|---|---|
| PUB-01 | The system shall serve public pages without sign-in: welcome page, **Help and Support** (`/support`), **Privacy Policy** and **Terms of Service**. | M |
| PUB-02 | The privacy and terms text and the help text shall be administrator-written Markdown rendered through a safe renderer (raw HTML escaped, unsafe links dropped); a built-in default shall be used until the administrator saves a change, and saving text equal to the built-in shall be stored as empty. | M |
| PUB-03 | The support page shall show contact details only when set and shall have no form (it is not a ticket system). | S |
| PUB-04 | The built-in privacy text shall be updated when the application starts collecting something new. | M |
| PWA-01 | The application shall be installable: a web app manifest built from the settings (name, theme colour, logo) and an *Install app* entry that runs the browser's install prompt where supported; on iOS it shall explain Share → Add to Home Screen. | S |
| PWA-02 | A service worker shall keep only the *offline* page and the hashed `/build/*` files, shall handle only same-origin GET requests, and shall **never store a page, a feed, a file or any reply of the application**, so that a shared phone shows nothing of the last person. | M |
| PWA-03 | When the network is unreachable the application shall show an *offline* page with a *Try again* button. Working offline is not supported. | S |
| PWA-04 | The service worker shall be given a new version number whenever it or the offline page changes. | M |

<!-- pagebreak -->

## 5. External Interface Requirements

### 5.1 User interfaces

| ID | Requirement | Pri |
|---|---|---|
| UI-01 | The interface shall be **light and quiet**: warm off-white page, white cards, the theme colour used only on what matters. Action buttons and the current menu page are solid; other highlights are a pale shape with a coloured border; quiet controls (Cancel, close, pagers) stay gray. | M |
| UI-02 | Colours shall come from the chosen theme (CSS variables); no colour shall be hard-coded. Every theme's button colour shall keep white text at a contrast of at least 4.5 : 1. | M |
| UI-03 | **Dark mode** shall be a switch, defaulting to the operating system's preference. | M |
| UI-04 | Navigation shall be a sidebar of groups (Operations, Master Data, Access) with a bottom bar of pages on a phone; the current page shall be highlighted. | M |
| UI-05 | Truckers and depot staff use the same pages on a phone: lists shall be **cards with large buttons**, not wide tables, on small screens. | M |
| UI-06 | Pages and forms shall be submitted in the background; only the page area is swapped; a download link or form shall opt out. | M |
| UI-07 | Tables shall have search, column export (Excel and PDF) and, where large, server paging. | M |
| UI-08 | Add and edit shall use slide-in drawers; destructive actions shall ask for confirmation in a dialog. | M |
| UI-09 | Motion shall be short and shall stop when the operating system's reduced-motion preference is set; no effect shall be removed for a particular device class. | M |
| UI-10 | Errors shall render a themed page with fixed wording per status; exception details (SQL, paths) shall never be printed. | M |
| UI-11 | The interface language is English. Money is shown in pesos (₱). | M |

### 5.2 Hardware interfaces

None of its own. The driver's phone is read for **location** (browser Geolocation) and screen wake (Wake Lock) only after the driver's explicit action (MAP-07). Printing uses the browser's print function.

### 5.3 Software and external system interfaces

| ID | System | Direction | Purpose | Notes |
|---|---|---|---|---|
| IF-01 | **BOS** (accounting) | Out (file) | The 20-column Excel upload sheet of bills *For process* | No live connection; written by `BosExport` |
| IF-02 | **Google OAuth** | Out / in | Optional sign-in | Needs `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` and a full registered callback URL |
| IF-03 | **SMTP** | Out | Invitations, password reset, optional notification email | Configured in the environment; the `log` mailer only records |
| IF-04 | **Company customer list** | In (read only) | Store sync from the `customers_dbase` view on the `items` connection | The session is opened `READ ONLY`; a connection error goes to the log, never the screen |
| IF-05 | **Map style / tile server** | Browser → server | Map pictures | OpenFreeMap by default; address is a setting; the visitor's browser contacts it, so it sees their IP |
| IF-06 | **Nominatim** | Out | `truckrbill:geocode` store addresses → pins | About 1 request per second; business addresses only |
| IF-07 | **Excel workbooks** | In / out | Master data import, rate and salary templates, Crew Pay, bill statements, BOS file | `.xlsx` only; read as data, formulas refused |
| IF-08 | **Source spreadsheets** | In | First load of master data and the salary matrix (`truckrbill:import`, `truckrbill:import-salary`) | Folder outside source control |
| IF-09 | **PDF** | Out | Bill statement | Generated server-side; remote files and embedded PHP disabled |

### 5.4 Communications interfaces

| ID | Requirement |
|---|---|
| CI-01 | All production traffic shall use HTTPS; the service worker and location access require it. |
| CI-02 | The application exposes **no public REST API and no tokens**; every endpoint is a session-authenticated web route. AJAX calls are the table feeds, drawer loads and form submits of the pages. |
| CI-03 | Successful AJAX writes answer `{status:"success", message}`; business-rule failures `{status:"failed", message}` with 404, 422 or 403; validation errors are Laravel's default 422 body. |
| CI-04 | Every non-GET request shall carry a CSRF token. |
| CI-05 | The only public endpoints are the welcome, support, privacy, terms, manifest and offline pages, the tracking link, the driver pass, and the sign-in and registration pages. |
| CI-06 | Behind a proxy or load balancer, trusted proxies shall be configured so the client IP and scheme are right. |

<!-- pagebreak -->

## 6. Data Requirements

### 6.1 Logical data model

```
users *-* roles *-* permissions                    users 1-* user_notifications     users 1-* schedule_drafts
users *-1 truckers (trucker_id)                    invitations *-1 roles, users
truckers 1-* trucks, drivers, trips, bills         truckers 1-1 driver_links        drivers 1-1 driver_pins
truckers *-1 tax_codes (VAT), tax_codes (withholding), gl_accounts
truck_types 1-* trucks, rates, trips               depots 1-* rates, trips, salary_rates
trips 1-* trip_stops *-1 stores                    trip_stops 1-* trip_stop_documents
trips 1-* trip_declines, trip_positions, incidents
bills 1-* trips, bill_charges, bill_events         incidents 1-* bill_charges
rates 1-* rate_histories                           audit_logs (copies of user name and email, no foreign key)
```

### 6.2 Principal entities

| Entity | Key attributes | Notes |
|---|---|---|
| **Trip** | delivery date, depot, truck, **own truck type**, trucker, driver, helper, call time, trip number, boxes, pieces, rate (null = no rate), rate locked, status, share token, who/when confirmed, dispatched, closed, signature, bill, internal flag and pay fields | One truck, one day, many stops |
| **Trip stop** | trip (null = waiting), store, depot, delivery date, rate, result (served / backload), remarks, arrival time and place | |
| **Stop document** | stop, private path, original name, uploader | Max 10 per stop |
| **Bill** | number, trucker, period, status, VAT and withholding code/name/rate (copied), subtotal, VAT, total, withholding, charges amount, adjustment amount and remarks, SI number and files, RFP number, reason | |
| **Bill charge / event** | description, amount (negative = deduction), remarks, GL account, incident; history rows of who did what | |
| **Incident** | trip, truck and trucker (copied), store, type, time, location, description, photos, status, reporter, resolver, resolution, GL account | |
| **Trucker** | code, company name, contact, address, BOS code, VAT code, withholding code, GL account, fleet | |
| **Truck / Driver / Store / Depot / Truck type** | as in §4.4 | |
| **Rate / Rate history** | depot, truck type, place, amount, start date, creator; every price change | |
| **Salary rate** | depot, truck type, destination, driver pay, crew pay, start date | |
| **Tax code / GL account** | type, code, description, rate, GL; number and name | |
| **User / Role / Permission** | names, email, Google id, profile completion, trucker link | Spatie tables |
| **Driver link / Driver PIN** | company token; PIN hash, session version, failed tries, lock, last sign-in | Separate from `drivers` so Master Data never holds a secret |
| **Trip position** | trip, driver, coordinates, accuracy, time | Personal data; retention applies |
| **Notification, invitation, setting, audit log, schedule draft** | see `docs/database.md` | |

### 6.3 Data rules

| ID | Requirement |
|---|---|
| DR-01 | Money shall be `decimal(10,2)`. A line's price is copied at the time and never follows a later change of the source. |
| DR-02 | Records people may remove shall be soft deleted; every read shall filter deleted rows. The email of a deleted account stays reserved. |
| DR-03 | A trip stores its own truck type; a bill stores its own tax code, name and rate; an incident stores its own truck and company; a charge stores its own description and GL account number. |
| DR-04 | An applied migration shall never be edited. A column that must not drift on old databases (permissions given to existing roles) shall be handled by a data migration. |
| DR-05 | A new timestamp column shall be a `dateTime` (with a default if not nullable), never a bare `timestamp`, to avoid self-updating values on older MariaDB. |
| DR-06 | Secrets shall not be placed on `drivers` or `truckers`. |
| DR-07 | Uploaded files shall be stored on the private disk under generated names; only the logo is public. |
| DR-08 | Cached reads shall be dropped by the write that changes the data (a single listener bumps a version for every table written); a cached read shall name every table it reads. |

### 6.4 Retention

| Data | Retention |
|---|---|
| Audit trail | `AUDIT_RETENTION_DAYS`, default 365; 0 keeps forever |
| Truck positions | `maps.live_keep_days`, default 7; 0 keeps only the latest point of a trip |
| Read notifications | Pruned daily |
| Failed queue jobs | Pruned after a week |
| Pending invitations | Expire after 7 days; kept 30 days in the list |
| Tracking link | Dead 7 days after the trip is completed or cancelled |
| Closed user account | Row and email kept (no erasure yet, §9.4, F27) |

<!-- pagebreak -->

## 7. Non-Functional Requirements

### 7.1 Performance and capacity

| ID | Requirement | Pri |
|---|---|---|
| NFR-P1 | With the database on another machine **every query costs a network round trip** (about 350 ms measured). The number of queries per request, not PHP time, shall be treated as the cost; each GET endpoint shall be profiled (`scripts/profile-endpoints.php`) after a controller or model change. | M |
| NFR-P2 | A save of many rows shall not run a query per row: existing rows are read once, new rows inserted as one array, inside one transaction. | M |
| NFR-P3 | Tables that grow with trade shall be paged by the server (default and maximum page lengths enforced, search limited to 6 words, `LIKE` wildcards escaped). | M |
| NFR-P4 | The signed-in user and the roles and permissions shall be cached (default 300 seconds) and shall never be stale after a write to the related tables. | M |
| NFR-P5 | Settings shall be read from one cached array; the bell state shall be cached per person. | M |
| NFR-P6 | The notification bell polling (about once a second per open tab) shall be a count and an indexed range read; for more than a few dozen simultaneous users the interval shall be raised or a push channel considered. | S |
| NFR-P7 | The map library shall load lazily, only on a page with a map. | S |
| NFR-P8 | The web server shall compress text responses and cache `/build/*` for one year as immutable. | S |
| NFR-P9 | Capacity targets (baseline for sizing): a schedule file of up to 2,000 rows; an Excel import of up to 5,000 rows; up to 500 trips confirmed in one action, 300 stops assigned in one action and 200 RFP numbers typed in one action. | M |

### 7.2 Reliability and availability

| ID | Requirement | Pri |
|---|---|---|
| NFR-R1 | A change of state under a race (two clicks, two workers) shall lock the row inside a transaction and re-check there. | M |
| NFR-R2 | A schedule submit, an import and a billing run shall each be **all or nothing**. | M |
| NFR-R3 | A failure of a secondary function (audit write, notification enqueue, email) shall be logged and shall never fail the person's request. | M |
| NFR-R4 | A queued notification shall be retried 3 times with backoff and written by one idempotent bulk insert; the email job shall not be retried. | M |
| NFR-R5 | A transaction shall not be wrapped in a catch of a generic runtime exception to report a business rule (it would show SQL); rule violations shall use a dedicated exception. | M |
| NFR-R6 | Target availability: office hours on working days; planned maintenance outside the Wednesday billing run. Formal uptime targets, backup and restore, and a deployment runbook are open (§9.4, Q4). | S |

### 7.3 Security

| ID | Requirement | Pri |
|---|---|---|
| NFR-S1 | Authentication shall use sessions with bcrypt (12 rounds) hashing and the password policy of AUTH-03. | M |
| NFR-S2 | Authorisation shall be enforced on the server for every route by permission; hidden buttons are hints only. A user with no role shall be refused on every gated page. | M |
| NFR-S3 | The privilege rules of USR-04 shall prevent privilege escalation by any way of writing users, roles or their pivots. | M |
| NFR-S4 | A trucker shall be isolated to their own company across lists, files, statements and pages; another company's record shall answer **404**. | M |
| NFR-S5 | Every write shall be validated on the server; ids in paths are numeric only; the database shall be accessed with bound parameters. | M |
| NFR-S6 | Output shall be escaped by default; dynamic values in controller-built HTML shall be escaped with `e()`. User-written Markdown shall be rendered with raw HTML escaped. | M |
| NFR-S7 | Uploads shall use allow-lists of types and size limits, generated names and the private disk; the logo shall refuse SVG. | M |
| NFR-S8 | CSRF protection shall cover every non-GET route. | M |
| NFR-S9 | Throttling shall protect sign-in, registration, Google sign-in, driver sign-in, the tracking link, imports, store sync and invitations. | M |
| NFR-S10 | Public secrets (tracking link, driver link) shall be 40 random characters; the page shall be `noindex`, `no-referrer`, `no-store`; the token shall be kept out of the audit trail. The server's access logs record the address as they do every URL. | M |
| NFR-S11 | A public page shall never be handed a database row; it is given picked fields only. | M |
| NFR-S12 | Secrets live in the environment file; `.env` and the source spreadsheets are never committed. Production shall run with `APP_DEBUG=false`, secure cookies and `APP_ENV=production` (the seeded test administrator exists only in `local` and `testing`). | M |
| NFR-S13 | The driver PIN and the invitation token shall be stored hashed; the hash of a short PIN is as sensitive as a password hash and shall be treated so. | M |
| NFR-S14 | The service worker shall not store application data (PWA-02). | M |
| NFR-S15 | Open security items (security headers and CSP, dependency audits, the password rule for admin-created accounts) are listed in `docs/security.md` and §9.4. | S |

### 7.4 Usability and accessibility

| ID | Requirement | Pri |
|---|---|---|
| NFR-U1 | A trucker or depot user shall complete their daily task (confirm trips, dispatch and close) on a phone with large touch targets. | M |
| NFR-U2 | Every status shall carry a plain-words hint of what happens next and who acts. | M |
| NFR-U3 | A confirm dialog shall describe the consequence of a step in plain words (for example, "The bill goes to the Manager for the 2nd approval"). | M |
| NFR-U4 | Colour shall never be the only carrier of meaning (status badges carry text). Theme buttons shall keep a 4.5 : 1 text contrast. | M |
| NFR-U5 | Forms shall keep what the person typed after a refused save and shall warn before discarding unsaved changes. | S |
| NFR-U6 | Page guides shall explain each page and shall not describe a feature the person lacks. | C |

### 7.5 Maintainability and portability

| ID | Requirement | Pri |
|---|---|---|
| NFR-M1 | A new workflow step shall be one entry in the bill-flow table; a new page one entry in the navigation table; a new list one entry in the master list configuration; a new widget one registry entry. | M |
| NFR-M2 | Every new endpoint shall come with a permission entry and a 403 test; every new permission shall be listed in the permission catalogue and used by something. | M |
| NFR-M3 | Documentation shall change in the same change as code: API, security, database, frontend, architecture, testing, known issues and changelog; the harness script shall fail when they drift. | M |
| NFR-M4 | Code is hand-formatted to the project's style; automated reformatting of existing files is prohibited. Comments explain *why*. | S |
| NFR-M5 | The schema shall run on both SQLite and MySQL / MariaDB; date SQL that differs shall live in one helper. | M |
| NFR-M6 | The application shall not depend on a particular host; the queue worker and scheduler shall run under cron on shared hosting or under a supervisor. | S |

### 7.6 Compatibility

| ID | Requirement | Pri |
|---|---|---|
| NFR-C1 | Support the current and previous major versions of Chrome, Edge, Safari and Firefox on desktop, and Chrome and Safari on phones. | M |
| NFR-C2 | On Windows development hosts the PHP certificate bundle and OPcache shall be configured (documented in the gotchas). | S |
| NFR-C3 | Language labels shall avoid names that equal a Laravel language file (a trap on case-insensitive file systems). | S |

### 7.7 Auditability

| ID | Requirement | Pri |
|---|---|---|
| NFR-A1 | Every change to money, approvals, access and master data shall be traceable to a person, time and before/after value (AUD-01, AUD-02). | M |
| NFR-A2 | Bill history shall show every workflow step with the person and remark. | M |
| NFR-A3 | The audit trail is append-only through the application; tamper evidence against someone with database access is not provided (§9.4, A1). | S |

### 7.8 Privacy and compliance

| ID | Requirement | Pri |
|---|---|---|
| NFR-D1 | The system processes **personal data** (names, emails, IP addresses, driver names and mobiles, and — only when switched on — truck location). Processing shall follow the Data Privacy Act of 2012 (RA 10173): purpose, proportionality, consent where location is read, access control, retention and a stated contact. | M |
| NFR-D2 | Location shall be opt-in, minimal, time-limited and visible to the driver (MAP-06 to MAP-14). | M |
| NFR-D3 | The built-in privacy policy and terms shall be reviewed by whoever is responsible for data protection and re-read whenever a feature starts collecting something new; they are starting points, not legal advice. | M |
| NFR-D4 | The audit trail and the position trail shall be accessible only to authorised holders and excluded from any public export. | M |
| NFR-D5 | No tool shall send personal or project data to an outside service except those listed in §5.3 and only for the stated purpose. | M |
| NFR-D6 | A process for erasing or anonymising a closed account is open (§9.4, F27). | S |

### 7.9 Quality summary

| ISO/IEC 25010 characteristic | Where addressed |
|---|---|
| Functional suitability | §3, §4 |
| Performance efficiency | §7.1 |
| Compatibility | §5.3, §7.6 |
| Usability | §5.1, §7.4 |
| Reliability | §7.2 |
| Security | §4.2, §4.3, §7.3, §7.8 |
| Maintainability | §7.5 |
| Portability | §2.4, §7.5, §7.6 |

<!-- pagebreak -->

## 8. Verification and Traceability

### 8.1 Verification methods

| Method | Used for |
|---|---|
| **Test** (automated) | Business rules, permissions (a 403 test for every action), state transitions, validation, privilege rules, the notification rows, theme contrast, service worker contents. PHPUnit 11 on in-memory SQLite — baseline **725 tests** at 2026-12-18. |
| **Browser test** (automated) | Soft navigation, unsaved-changes prompts, invitations, access rules for a limited manager, sidebar, quick links, installable app, action stickers, maps. Playwright in an installed browser on a throwaway database. |
| **Inspection** | Documentation drift (the harness script checks that every route, permission, table and page module is documented and that code changes are logged). |
| **Demonstration** | Visual checks of themes and map behaviour in a real browser; MySQL / MariaDB behaviour of new grouped queries and migrations on a throwaway database. |
| **Analysis** | Query counts of each endpoint (`scripts/profile-endpoints.php`); server timing on the deployed host (`perf:check`). |

### 8.2 Acceptance criteria

The system version 1.0 is accepted when:

1. The automated test suite and the documentation harness pass (`php scripts/harness.php`), and the front-end build succeeds (`npm run build`).
2. Each must-have requirement of §4 has been demonstrated by the owner of its process: Logistics (SCH, TRP, WS, CHG), Depot (DLV), Trucker (TRP, BIL, FIN, DRV), Manager (BIL), Finance (FIN, STM), Administrator (USR, SET, AUD).
3. One complete cycle has been run end to end with real users: schedule → confirmation → dispatch → close → weekly bill → approvals → BOS export → RFP → release → receipt.
4. The open business questions of §9.2 have an answer recorded.
5. The production deployment checklist of §9.5 has been completed.

### 8.3 Requirement groups to evidence

| Group | Primary evidence |
|---|---|
| AUTH, USR | Feature and privilege-rule tests; browser specs for invitations and access rules |
| MD | Master-data and import tests; rate history tests; store sync tests |
| SCH | Schedule import, edit, draft and add-by-hand tests |
| TRP, WS, DLV | Trip state tests (including race), dispatch signature checks, stop document tests |
| BIL, FIN, CHG, STM | Billing run, bill flow, charges, BOS export and statement tests |
| INT | Salary matrix, crew pay and pay-mode tests |
| INC | Incident tests (scope, photos, charges) |
| DRV, TRK, MAP | Driver pass, tracking link and maps tests; browser map spec |
| NTF, AUD | Notification and audit tests (rows asserted, because failures are swallowed on purpose) |
| DSH, SET, PUB, PWA | Dashboard widget permission tests, settings tests, theme contrast test, PWA tests and spec |

<!-- pagebreak -->

## 9. Open Issues, Assumptions to Confirm and Known Limitations

Priorities: **P0** fix before any real use · **P1** before go-live · **P2** next sprint · **P3** hygiene. The living list is `docs/known-issues.md`; this section is the snapshot at the date of this version.

### 9.1 Blocking items before real use

| ID | Pri | Item |
|---|---|---|
| H1 | **P0** | The live host answers good pages with *406 Not Acceptable* (likely a web-application firewall rule); the server's firewall rule needs to be excluded for this domain. |
| S3 | **P0** | The seeded `test@example.com` administrator exists on any database seeded with `APP_ENV=local`. Seed real servers with `APP_ENV=production`. |
| S8 | **P1** | Production defaults: `APP_DEBUG=false`, secure session cookie. |

### 9.2 Business rules to confirm with the team

| ID | Pri | Question |
|---|---|---|
| T1 | **P1** | Is the BOS template's swap of *Vat Code* and *Vat Code Name* intended? Is a signature on screen enough at dispatch? How is a **second trip** priced? Are *Request adjustment* and *Disapprove* meant as in §3.3? What changes between Consignment and Outright stores? |
| T5 | **P1** | Is Finance's check for the bill's **total**, or the total less withholding? (No net amount is computed; AppSheet did not either.) |
| T10 | **P1** | Charges: the BOS lines for charges (one per charge, exempt codes, last profit center, a deduction in *Credit*) are our choice; charges can change on a bill already approved, invoiced, exported or paid with no one told. |
| T12 | **P1** | Own trucks: conflicting Forward crew amounts for some destinations (700 and 650; 700 used); destinations that match only a store of that name; no amount for Elf to BEPCO from the distribution centres. |
| T6 | **P2** | Trucker tax data to fix: three truckers have no VAT code and BOS code (the run skips them); two share a BOS code; every trucker holds the corporate withholding code. |
| P1 | **P2** | Decide whether self-registration stays open, and what *Customer* means; replace the generic landing page, FAQ and legal text with trucking wording. |

### 9.3 Deferred scope (not in the baseline)

| ID | Pri | Item |
|---|---|---|
| T2 | **P2** | A screen for second-trip uploads, reminder emails, reports, import of past trips and bills. |
| T16 | **P3** | Driver pass phase 2 and 3: problems, delivery photos, signing at dispatch and marking a store from the phone; push or SMS; own PIN change; helper sign-in; other languages. |
| T9 | **P3** | Incidents: edit or delete a report, photos or notes afterwards, a printable report, a dashboard card of its own. |
| I1 | **P3** | Offline use (the installed app helps only with a weak signal). |

### 9.4 Known limitations

| ID | Pri | Limitation |
|---|---|---|
| T13 | **P2** | Crew pay has no "paid" mark, so a trip's pay can change after its week was paid. |
| T20 | **P3** | Incident contests: one contest per incident, decided only by Logistics' validation, no appeal or comment thread. |
| T19 | **P2** | Incident reports: nothing reminds the depot head, Logistics or the manager who do not act; charges held at the billing run are not listed. |
| T11 | **P2** | An incident charge can be left unbilled (trip cancelled or given to another company; a deduction larger than the bill). |
| T3 | **P2** | A trucker is emailed only through a linked account. |
| T8 | **P2** | Phone photos can exceed PHP's upload limits; raise `upload_max_filesize`, `post_max_size` (and `client_max_body_size` on nginx). |
| M1 | **P2** | Stores have no map pin until `truckrbill:geocode` runs; pins by city only are approximate. |
| M2 | **P3** | Maps rely on a free map service with no uptime promise (replaceable by a setting). |
| M3 | **P2** | Live position works only while the driver's page is open and the phone is awake; for dependable tracking use a GPS device or a native app (neither exists). |
| M4, M5 | **P3** | The trip map follows the roads only through a route server (the public one is for light use) and in the order the stores were added; live visibility has no per-company or per-person choice. |
| F27 | **P2** | No erasure of a closed account. |
| F18 | **P2** | Notifications depend on a running queue worker that is not yet supervised or monitored. |
| F25 | **P3** | Notification emails are best effort and have no per-user opt-out. |
| A1 | **P2** | The audit trail is append-only by code, not by the database; no hash chain. |
| S12–S17 | **P2/P3** | Password rule for admin-created accounts; `verified` middleware is a no-op; no security headers or CSP; no dependency audits in a pipeline; logo not re-encoded. |
| Q2–Q4 | **P1/P2** | The documentation-sync stop hook is not installed; there is no CI pipeline; no backup / restore, deployment or production runbook. |
| Q14 | **P3** | Tests run on SQLite only; writing flows have not been run on MySQL. |

### 9.5 Production readiness checklist

1. HTTPS enabled; `APP_ENV=production`, `APP_DEBUG=false`; secure cookies; trusted proxies set if behind a proxy.
2. `php artisan optimize` on every deploy; `public/hot` removed; `npm run build` done; OPcache loaded.
3. Queue worker running under a supervisor or cron (`queue:work --queue=notifications,default`), restarted on every deploy; scheduler cron (`schedule:run`) every minute.
4. `QUEUE_CONNECTION` is not `sync`; `failed_jobs` monitored.
5. Database user for store sync can only read; credentials in the environment only.
6. Owner account seeded through the configuration keys; roles seeded; permissions seeded; the test administrator absent.
7. Master data loaded; salary matrix loaded; store pins geocoded; tax codes complete for every outside trucker.
8. Mail credentials set and a test email sent if email notifications are on; Google redirect URL registered exactly if Google sign-in is on.
9. Backups of the database and the private upload folder scheduled and a restore tested.
10. Built-in privacy and terms texts reviewed by the data-protection owner.

<!-- pagebreak -->

## 10. Appendices

### Appendix A — Glossary of screens

| Screen | Purpose | Who |
|---|---|---|
| Dashboard | Widgets of what is waiting and how the business is doing | Everyone signed in |
| Trips | Cards of trips with filters; trip page | Staff, Trucker |
| Upload Schedule | CSV upload, preview, edit, drafts; Add trip | Logistics |
| Waiting stops | Stops with no truck | Logistics |
| Bills | List with status counts; bill page; statements; BOS export; RFP | Staff, Trucker |
| Crew Pay | Pay of own-fleet drivers and helpers | Logistics, Manager, Finance |
| Incidents | Reports of problems with photos | Staff, Trucker |
| My Drivers | A trucker's drivers, PINs and the driver login link | Trucker |
| Master Data | Truckers, Internal truckers, Trucks, Drivers and crew, Stores, Rates, Salary matrix, Depots, GL accounts, Truck types | Logistics, Depot, Finance (view) |
| Tax Codes | VAT and withholding codes with rates | Administrator |
| Roles, Users | Access management and invitations | Administrator |
| System Configuration | Branding, billing, own fleet, notifications, maps, public pages | Administrator |
| Audit Trail | Searchable, exportable record of what people did | Administrator |
| Notifications | The person's own notifications | Everyone signed in |
| Driver page | The driver's own trips on a phone | Driver (public, by PIN) |
| Tracking page | Progress of one trip | Anyone with the link |
| Help and Support, Privacy, Terms | Public information | Anyone |

### Appendix B — Role and permission matrix (seeded defaults)

The five business roles are created by the seeder with the permissions below. An administrator can change them on the Roles page (subject to the privilege rules). **Super Admin** holds every permission. *Customer* holds none. ● = granted.

| Permission | Trucker | Logistics | Depot | Manager | Finance |
|---|:-:|:-:|:-:|:-:|:-:|
| `view trips` (every company) | | ● | ● | ● | |
| `upload trips` | | ● | | | |
| `manage trips` | | ● | ● | | |
| `dispatch trips` | | | ● | | |
| `confirm trips` (own company) | ● | | | | |
| `share trips` | | ● | ● | | |
| `view bills` (every company) | | ● | | ● | ● |
| `generate bills` | | ● | | | |
| `adjust bills` (also charges) | | ● | | | |
| `bill-first approvals` (and a place in the approval matrix, BIL-27) | | ● | | | |
| `bill-final approvals` (and a place in the matrix) | | | | ● | |
| `bill-check approvals` (and a place in the matrix) | | | | | ● |
| `process bills` | | | | | ● |
| `confirm bills` (own company) | ● | | | | |
| `view incidents` (every company) | | ● | ● | ● | |
| `report incidents` (also the Depot Head role) | | | ● | | |
| `resolve incidents` | | ● | | | |
| `incident-validate approvals` (and a place in the matrix) | | ● | | | |
| `incident-charge approvals` (and a place in the matrix) | | | | ● | |
| `incident-approve approvals` (the Depot Head role; and a place in the matrix) | | | | | |
| `manage approvals` (edits the approval matrix; Super Admin only) | | | | | |
| `contest incidents` (own company) | ● | | | | |
| `view crew-pay` | | ● | | ● | ● |
| `manage drivers` (own company) | ● | | | | |
| `view masterlists` | | ● | ● | | ● |
| `edit masterlists` | | ● | | | |
| `view work-queue` | ● | ● | ● | ● | ● |
| `view dashboard-today` | ● | ● | ● | ● | |
| `view dashboard-reminders` | | ● | ● | | |
| `view dashboard-calendar` | ● | ● | ● | ● | |
| `view dashboard-money`, `-pipeline`, `-trend`, `-delivery`, `-truckers` | | | | ● | |
| `view roles`, `create roles`, `edit roles`, `delete roles` | | | | | |
| `view users`, `create users`, `edit users`, `delete users` | | | | | |
| `view settings`, `edit settings` | | | | | |
| `view audit-logs` | | | | | |
| `view quick-links` | | | | | |

The last five rows are held by Super Admin only until an administrator grants them. Permissions that show every company (`view trips`, `view bills`, `view incidents`) are never given to the Trucker role.

### Appendix C — System configuration catalogue

| Key | Default | Meaning |
|---|---|---|
| `app.name` | TruckrBill | Product name shown everywhere |
| `app.logo` | built-in | Uploaded logo (raster only) |
| `theme.accent` | emerald | Colour theme, a key of the theme list |
| `billing.run_day` | 3 (Wednesday) | Day of the weekly run |
| `billing.from_day` / `billing.to_day` | 4 / 7 (Thursday / Sunday) | Delivery days billed |
| `billing.include_older` | 1 | Also bill older unbilled closed trips |
| `incidents.contest_days` | 5 | Days the company can contest an approved incident report |
| `incidents.gl_account_id` | none | The one GL account every incident charge is booked to |
| `adjustments.gl_account_id` | none | The one GL account every approved billing adjustment is booked to |
| `trucker.company_mode` | switch | An account of several companies: work in one at a time (switch) or see all combined |
| `internal.after_close` | summary | Own-fleet trip after closing: summary / bill / show |
| `internal.pay_period` | weekly | weekly / biweekly / monthly |
| `internal.pay_weekday`, `internal.pay_anchor`, `internal.pay_month_day` | 1, 2026-01-05, 1 | Period start rules |
| `notifications.watchers` | none | Users who receive a copy of every event |
| `notifications.email_enabled` | 0 | Email copy of notifications |
| `maps.enabled`, `maps.public_tracking` | off | Show maps; map on the tracking link |
| `maps.style`, `maps.center_lat`, `maps.center_lng` | OpenFreeMap, config | Style address (HTTPS) and starting view |
| `maps.routing`, `maps.router` | On, public OSRM server | Draw the planned route along the roads; address of the route server (HTTPS) |
| `maps.live`, `maps.live_interval`, `maps.live_audience`, `maps.live_public`, `maps.live_keep_days`, `maps.arrived`, `maps.started` | all off | Live position options |
| `support.*`, `privacy_policy.*`, `terms_of_service.*` | built-in text | Public page content and contacts |

### Appendix D — Scheduled and console jobs

| Command | Schedule | Purpose |
|---|---|---|
| `bills:generate` | Daily 06:00 (acts only on the run day) | The weekly billing run (also by hand) |
| `notifications:prune` | Daily | Delete read notifications |
| `audit:prune` | Daily | Delete audit entries past retention |
| `positions:prune` | Daily 03:30 | Delete old truck positions |
| `queue:prune-failed` | Daily | Delete failed jobs older than a week |
| `truckrbill:import <folder>` | By hand | First load of master data |
| `truckrbill:import-salary <file>` | By hand | Load the salary matrix |
| `truckrbill:geocode` | By hand | Find map pins of stores |
| `perf:check` | By hand on the server | Time a database commit, a cache write and a file write |

### Appendix E — Requirement count by feature

| Prefix | Feature | Requirements |
|---|---|---|
| AUTH | Sign-in and account | 9 |
| USR | Users, roles, invitations | 14 |
| MD | Master data | 16 |
| SCH | Schedule upload | 12 |
| TRP | Trip lifecycle | 12 |
| WS | Waiting stops | 5 |
| DLV | Dispatch and delivery | 10 |
| BIL | Billing and workflow | 16 |
| FIN | Finance processing | 10 |
| CHG | Charges and adjustments | 8 |
| STM | Statements | 4 |
| INT | Own-fleet pay | 10 |
| ADJ | Billing adjustment requests | 10 |
| INC | Incidents | 17 |
| DRV | Drivers and driver pass | 16 |
| TRK | Tracking link | 7 |
| MAP | Maps and live position | 14 |
| NTF | Notifications | 9 |
| AUD | Audit trail | 9 |
| DSH | Dashboard and stickers | 8 |
| SET | System configuration | 14 |
| PUB, PWA | Public pages, installable app | 8 |
| UI, CI, DR, NFR | Interfaces, data and quality | see §5 to §7 |

*End of document.*
