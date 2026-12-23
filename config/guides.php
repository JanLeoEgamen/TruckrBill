<?php

// The page guides, keyed by route name. A page that has one gets a "?" button in the top right
// corner (ui/account-bar); it opens the guide drawn by <x-module-guide />. The words go through
// __() when drawn; keep the control names the same as the ones on the page.
//
// Write each step as a person would say it out loud: what to do, then why or what happens next.
// Short sentences, no jargon, the page's own button names in the text.
//
// A step: [title, what to do, control, scene, permission needed to see it (optional or null),
// condition (optional)]. A condition ties the step to what is switched on, so the guide never
// explains something the page does not have; "!" means "only while it is off". The names are
// the ones in <x-module-guide />.
// A scene is a small mock of that part of the screen, with sample data:
//   [type, heading, badge, rows, what happens after the control is pressed (or null)]
//   card  rows "left|right"; the control sits under them
//   form  rows "Label|value", filled in one by one; the control submits
//   list  heading = what is typed in the search box, rows "name|status"; badge says where the
//         control is: 'top' (beside the search) or 'row' (on the first row)
//   tabs  heading = the other tabs "A|B", rows = what the chosen tab shows ("left|right")

// The master data lists work the same way, so their guides are written once. $extra goes last.
$masterlist = fn (string $title, string $add, string $example, string $detail, array ...$extra) => [
    'title' => $title,
    'steps' => [
        ['Find a record', 'Type in the search box to narrow the list. The buttons beside it sort, filter and download it.', 'Edit', ['list', $example, 'row', [$example . '|' . $detail], null], 'edit masterlists'],
        ['Add a new one', 'Press the add button, fill in the form and save. It can be used right away.', $add, ['form', $add, null, ['Name|' . $example], 'Saved'], 'edit masterlists'],
        ['Look something up', 'Type a name or a code in the search box. The tabs above the list switch between the other lists. On a computer or tablet, Card shows them as cards instead of rows.', 'Search', ['list', $example, 'top', [$example . '|' . $detail], null]],
        ...$extra,
    ],
];

return [

    'dashboard' => [
        'title' => 'Dashboard',
        'steps' => [
            ['Today at a glance', 'The big card shows the deliveries of today, or of the next day that has some.', 'See that day', ['card', 'Next delivery', null, ['Trips|3', 'Confirmed|2'], null], 'view dashboard-today'],
            ['What is waiting for you', 'Each line is something you can act on now. Press it to open that list.', 'Open', ['list', 'Waiting', 'row', ['Pending trips|2', 'Bills to approve|1'], null], 'view work-queue'],
            ['The month in dots', 'A dot and a number mark every day with trips. Press a day to see them.', 'Open', ['list', 'This month', 'row', ['Monday|3 trips', 'Tuesday|1 trip'], null], 'view dashboard-calendar'],
            ['The money this month', 'Three totals: what is still owed, what was paid and what the deliveries cost.', 'Open', ['card', 'Money', null, ['Owed|₱25,000.00', 'Paid|₱18,500.00'], null], 'view dashboard-money'],
            ['Bills that are stuck', 'Each stage shows how much is in it and how long the oldest bill has waited. Press one to open it.', 'Open', ['list', 'Bills', 'row', ['For check|2 bills', 'Awaiting SI|1 bill'], null], 'view dashboard-pipeline'],
            ['Eight weeks side by side', 'One bar per week for trips and one for cost. Point at a bar to read it.', 'Open', ['list', 'By week', 'row', ['Last week|12 trips', 'This week|5 trips'], null], 'view dashboard-trend'],
            ['Did the stores get their delivery', 'The share of stops that were served. The rest came back as backloads.', 'Open', ['card', 'Stops', null, ['Served|46', 'Backload|4'], null], 'view dashboard-delivery'],
            ['Who delivers and who says no', 'Each trucking company on one line: its trips, their cost, backloads and declines.', 'Open', ['list', 'By company', 'row', ['First company|24 trips', 'Second company|11 trips'], null], 'view dashboard-truckers'],
            ['Go to any page', 'The menu has every page you can use. On a phone it is at the bottom, and More opens the rest.', 'More', ['card', 'Menu', null, ['Home|', 'Trips|', 'Bills|'], null]],
        ],
    ],

    'trips.index' => [
        'title' => 'Trips',
        'steps' => [
            ['Find a trip', 'Press a status to see only those trips. Search by plate or trucker, or press Filters to pick dates and a depot. The list opens on this week, Monday to Sunday: change the dates, or remove them, to see other days.', 'Filters', ['list', 'Plate or trucker', 'top', ['Friday, 2 stops|Pending', 'Saturday, 1 stop|Confirmed'], null]],
            ['Answer a new trip', 'A Pending trip needs your answer. Open it to confirm it or decline it. If you want another rate, ask for it: the trip goes on and Logistics answers when it is billed.', 'Confirm trip', ['card', 'Friday, 2 stops', 'Pending', ['Rate|₱4,400.00'], 'Trip confirmed'], 'confirm trips'],
            ['Confirm several at once', 'Press Select, tap the Pending trips you will do (or tick Select all), then press Confirm selected. A trip with no stores yet cannot be confirmed, so it is left out.', 'Confirm selected', ['list', 'Trips', 'row', ['Friday, 2 stops|Pending', 'Saturday, 1 stop|Pending'], 'Trips confirmed'], 'confirm trips'],
            ['Add the next deliveries', 'Upload schedule takes a CSV file and makes the trips from it. Each trucker is told at once.', 'Upload schedule', ['card', 'Trips', null, ['This week|12'], null], 'upload trips'],
            ['Old trips', 'A trip can be archived in any status: it leaves this list but stays on its bill. Press Archived (it shows once there are some) to see them. Open a trip and press Archive trip to hide it, or Bring back to return it. An admin can also have finished trips archived by themselves after some days (System Configuration).', 'Archived', ['list', 'Trips', 'row', ['Friday, 2 stops|Closed', 'Saturday, 1 stop|Closed'], 'Trip archived'], 'archive trips'],
            ['Add just one trip', 'Add trip is for a single truck on a single day: pick the date, depot and truck, then type the store codes.', 'Add trip', ['form', 'Add trip', null, ['Truck|ABC 1234', 'Stores|10000675'], 'Trip added'], 'upload trips'],
        ],
    ],

    'trips.create' => [
        'title' => 'Add trip',
        'steps' => [
            ['Pick the day and the truck', 'Choose the delivery date, the depot and the truck. The trucking company and the driver come from the truck.', 'Add trip', ['form', 'Add trip', null, ['Delivery date|Friday', 'Truck|ABC 1234'], null]],
            ['Type the stores', 'Write one store code per line. Each store is a stop, and the trip takes the highest rate of them.', 'Add trip', ['card', 'Stores', null, ['Stop|10000675', 'Stop|10000712'], null]],
            ['Save it', 'Add trip makes the trip and opens it. The trucker is told to confirm it, unless it is one of our own trucks.', 'Add trip', ['card', 'Trip', 'Pending', ['Rate|₱4,400.00'], 'Trip added']],
        ],
    ],

    'trips.show' => [
        'title' => 'Trip',
        'steps' => [
            ['See whose turn it is', 'The box at the top says what happens next, and who has to do it.', 'Back to trips', ['card', 'What happens next', null, ['Waiting for|the trucker'], null]],
            ['Say if you will do it', 'Confirm the trip if your truck will go. If not, decline it and say why. You can also ask for another rate: it does not stop the trip, and Logistics answers it when the trip is billed.', 'Confirm trip', ['card', 'Will you do this trip?', 'Pending', ['Rate|₱4,400.00'], 'Trip confirmed'], 'confirm trips'],
            ['Send the truck out', 'Pick the driver, let them sign on the screen, then press Dispatch.', 'Dispatch', ['form', 'Dispatch', null, ['Driver|Juan Cruz', 'Signature|Signed'], 'Dispatched'], 'dispatch trips'],
            ['Record the deliveries', 'Step 1: for each store, press Served (a window opens: add the proof file and a note if you like, then confirm) or Backload (the window says it goes to the waiting stops) or Cancelled (nothing was delivered there: a note saying why is required, a file is welcome, the store stays on the trip as a record and does not count for the rate of the trip). Use Edit files & note to change them later. Stores can be answered in any order. When the last store is answered you are asked once to close the trip. If something is still missing (a file for a Served store, a note for a Cancelled one, or the Start trip of the driver) your answers are kept and the page says what is left; once it is done, press Close trip.', 'Close trip', ['card', 'Stops', null, ['First store|Served', 'Second store|Backload'], 'Trip closed'], 'dispatch trips'],
            ['Keep the papers with the store', 'Once the trip is confirmed, press Add files under a store to attach its delivery receipt or photos. You can pick several pictures or PDFs.', 'Add files', ['card', 'First store', null, ['File|receipt.jpg'], 'File added'], 'dispatch trips'],
            ['See where the stores are', 'The Map card shows the depot and the stores in order, with a check on the ones served and a cross on a backload. A store without a pin is listed under the map: place it in Master Data, Stores.', 'Map', ['card', 'Map', null, ['On the map|2', 'Not placed yet|1'], null], null, 'maps'],
            ['Watch the truck', 'While the trip is on the road, the map shows a dark round pin where the driver\'s phone last said the truck was, and a solid line for the way it drove. Under the map it says how long ago that was: if the phone goes quiet it reads "last seen 12 min ago" instead of pretending to be live. Where a driver pressed I arrived, the stop says when.', 'Map', ['card', 'Map', null, ['Truck|last seen 2 min ago', 'Stop 1|Arrived 9:42 AM'], null], 'view trips', 'live'],
            ['Let someone follow the trip', 'Press Create link, then Copy link and send it. Whoever has it sees the status and the stores without signing in, never the rate. Turn it off at any time.', 'Create link', ['card', 'Tracking link', null, ['Status|On the road', 'Stores|2'], 'Link created'], 'share trips'],
        ],
    ],

    'trips.unassigned' => [
        'title' => 'Waiting stops',
        'steps' => [
            ['Stores without a truck', 'A store lands here when it is taken off a trip, or comes back as a backload. Press Backload or Unassigned to see only those.', 'Backload', ['list', 'Store name or code', 'top', ['Taguig store|Backload', 'Imus store|Unassigned'], null]],
            ['Put it on a trip', 'Pick a trip from the same depot, then press Assign.', 'Assign', ['card', 'Taguig store', null, ['Trip|Saturday'], 'Stop assigned']],
            ['Move several at once', 'Press Select and tick the stores of one depot (or Select all). Pick the trip in the bar at the bottom, then press Assign selected.', 'Select', ['card', 'Sta. Rosa', null, ['Taguig store|Ticked', 'Imus store|Ticked'], 'Stops assigned']],
            ['Send it elsewhere', 'Press Send elsewhere on a stop (or tick several and use the bar) to move it to Transpotify, or return it to the farm and choose the depot. It leaves this list and stays under Sent away, where Put back undoes it.', 'Send elsewhere', ['card', 'Taguig store', null, ['Where|Transpotify'], 'Stop sent']],
        ],
    ],

    'adjustments.index' => [
        'title' => 'Billing adjustments',
        'steps' => [
            ['Find a request', 'Press a status to see the requests that wait for someone, or search by bill number or trucker.', 'Search', ['list', 'Bill number or trucker', 'top', ['+₱1,500.00|For Approver 01', '−₱200.00|Approved'], null]],
            ['Ask for an adjustment', 'When an earlier bill is not right, press Request an adjustment, pick the bill (and the trip, if it is about one), say if the amount is added or taken off, and explain why. Approver 01 reviews it, then Approver 02 sets the final amount, which may differ from yours.', 'Request an adjustment', ['form', 'Request an adjustment', null, ['Bill|TST000001', 'Amount|₱1,500.00'], 'Request sent'], 'request adjustments'],
        ],
    ],

    'adjustments.show' => [
        'title' => 'Billing adjustment',
        'steps' => [
            ['See where it is', 'The Approvals card says who has answered and what they wrote. Once approved, the final amount goes on the next bill of the trucker, once.', 'Back to adjustments', ['card', 'Approvals', 'For Approver 01', ['Approver 01|Waiting', 'Approver 02|After Approver 01'], null]],
            ['Review the request', 'Approver 01 reads the explanation and presses Send to Approver 02, or Turn down with a reason. The company is told when it is turned down.', 'Send to Approver 02', ['card', 'Approvals', 'For Approver 01', ['Your review is needed.|Send to Approver 02'], 'Sent on'], 'approve-first adjustments'],
            ['Set the final amount', 'Approver 02 presses Approve and types the final amount. It can be more or less than what was asked, and only this amount is applied. Turn down says why nothing is applied.', 'Approve', ['form', 'Approve', null, ['Final amount (₱)|1,200.00'], 'Approved'], 'approve-final adjustments'],
        ],
    ],

    'incidents.index' => [
        'title' => 'Incidents',
        'steps' => [
            ['Find an incident', 'Press Open to see what still needs an answer. Search by plate or trucker, or press Filters to pick a type and dates.', 'Filters', ['list', 'Plate or trucker', 'top', ['Truck breakdown|Open', 'Delay|Resolved'], null]],
            ['File a report', 'Open the trip it happened on once it is dispatched and press Report an incident. Add photos if you have them. The depot head approves it before the company is told.', 'Trips', ['card', 'Incidents', null, ['Trip|Friday'], null], 'report incidents'],
        ],
    ],

    'incidents.show' => [
        'title' => 'Incident',
        'steps' => [
            ['Read what happened', 'The top says which truck, when and where. Press a photo to see it large.', 'Back to incidents', ['card', 'Truck breakdown', 'Open', ['Reported by|Juan Cruz'], null]],
            ['Approve the report', 'A report you did not file waits for you under Approval: press Approve report (or Turn down, with a reason). Approving tells the company, which can then contest it for a few days. A turned down report is never shown to the company.', 'Approve report', ['card', 'Approval', 'Awaiting approval', ['Your approval is needed.|Approve report'], 'Approved'], 'approve incidents'],
            ['Validate the report', 'Once the company has had its time to contest (or has contested), Logistics weighs the depot\'s report and the contest. Press Validate report to let it stand (a contest is denied) or Withdraw report, with a reason, to drop it (a contest is accepted). Attach files (photos or PDFs) to back up the decision. Not the person who filed it. It is final.', 'Validate report', ['form', 'Validate report', null, ['Your note (optional)|Photos and the depot agree'], 'Validated'], 'validate incidents'],
            ['Add a bill charge', 'A manager adds the charges of a validated report: Add charge puts a cost or a deduction on the trip, named after the GL account of System Configuration. Every validated report needs its charge before it leaves your list. The charge goes on the bill of the trip.', 'Add charge', ['form', 'Add charge', null, ['Amount|₱1,500.00'], 'Added'], 'charge incidents'],
            ['Contest the report', 'When a report is approved against your company, press Contest the report and say why. Photos help. You can do this once, until the date shown, and no bill takes its charges meanwhile. Logistics decides.', 'Contest the report', ['form', 'Contest the report', null, ['Why do you contest it?|The goods were already damaged'], 'Contest sent'], 'contest incidents'],
            ['Close it off', 'When it is dealt with, press Mark as resolved and write what was done. The trucker is told.', 'Mark as resolved', ['form', 'Mark as resolved', null, ['What was done?|Another truck was sent'], 'Resolved'], 'resolve incidents'],
        ],
    ],

    'announcements.index' => [
        'title' => 'Announcements',
        'steps' => [
            ['Tell people something', 'Write a title and a message, pick everyone or some roles (the Trucker role reaches every trucking company), then send now or later.', 'New announcement', ['form', 'New announcement', null, ['Title|Holiday cut-off'], 'Sent']],
            ['Change your mind', 'One that was not sent yet can be cancelled.', 'Cancel', ['list', 'Announcements', 'row', ['Holiday|Scheduled'], null]],
        ],
    ],

    'schedule.create' => [
        'title' => 'Upload schedule',
        'steps' => [
            ['Prepare the file', 'Start from the CSV template. Each row is one store for one truck on one day.', 'CSV template', ['card', 'How to prepare the file', null, ['Columns|date, depot, plate, store'], null]],
            ['Check the rows', 'Choose your file and the app marks every row. Fix what it points out right in the table (or tick rows to change or remove several at once), then press Save changes: the rows are checked again.', 'To fix', ['list', 'Rows', 'top', ['Row 2|Ready', 'Row 3|Unknown store'], null]],
            ['Save for later', 'Not ready to submit? Save as draft keeps the file as it is. Open it from the Saved drafts list on this page and carry on.', 'Save as draft', ['card', 'Saved drafts', null, ['schedule.csv|120 rows'], 'Draft saved']],
            ['Submit', 'When nothing is left to fix, press Submit. The trips are made and the truckers are told.', 'Submit and tell truckers', ['card', 'Ready to send', null, ['Trips|4'], 'Schedule sent']],
        ],
    ],

    'bills.index' => [
        'title' => 'Bills',
        'steps' => [
            ['Find a bill', 'Press a status to see only those bills. Search by number or trucker, or press Filters to pick dates.', 'Filters', ['list', 'Bill number or trucker', 'top', ['Sample Trucking|For check', 'Blue Line|Closed'], null]],
            ['Print or save a bill', 'The three icons at the end of a row print the bill, or save it as a PDF or an Excel file, without opening it.', 'Filters', ['list', 'Bill number or trucker', 'top', ['Sample Trucking|For check', 'Blue Line|Closed'], null]],
            ['Make bills without waiting', 'The app makes the bills by itself every week. Make bills now does it right away, for the dates you pick.', 'Make bills now', ['form', 'Make bills now', null, ['Trips delivered from|Thursday', 'Until|Sunday'], 'Bills made'], 'generate bills'],
            ['Get the BOS file', 'BOS Excel file downloads the sheet to upload to BOS, with the bills waiting to be processed.', 'BOS Excel file', ['card', 'For process', null, ['Bills|3'], 'File saved'], 'process bills'],
            ['Type the RFP numbers', 'RFP numbers lists every bill that has none yet. Type them, or copy a column in Excel and paste it into the first box, then save once.', 'RFP numbers', ['form', 'RFP numbers', null, ['SMPL000001|10023', 'SMPL000002|10024'], 'Saved'], 'process bills'],
        ],
    ],

    'bills.rfp' => [
        'title' => 'RFP numbers',
        'steps' => [
            ['Type the first number', 'Press Fill in sequence: the boxes below count up from it. You can also type them, or paste a column from Excel.', 'Fill in sequence', ['form', 'RFP numbers', null, ['First RFP number|RFP-001'], 'Filled']],
            ['Check each bill', 'Make sure each number sits beside the right bill, and change any that is wrong. An empty box is skipped and stays on this page for later.', 'Fill in sequence', ['list', 'Bills', 'top', ['SMPL000001|RFP-001', 'SMPL000002|RFP-002'], null]],
            ['Save', 'Nothing is kept until you press Save RFP numbers and say yes. A bill that is For process moves to For release.', 'Save RFP numbers', ['card', 'Ready to save', null, ['Bills|2'], 'Saved']],
        ],
    ],

    'bills.show' => [
        'title' => 'Bill',
        'steps' => [
            ['See where the bill is', 'The box at the top says whose turn it is. History lists everything done so far.', 'Back to bills', ['card', 'What happens next', null, ['Waiting for|the trucker'], null]],
            ['Confirm your bill', 'Check the trips and the total. If they are right, press Confirm billing.', 'Confirm billing', ['card', 'Amount', 'Waiting for trucker', ['Total|₱9,520.00'], 'Confirmed'], 'confirm bills'],
            ['Send your invoice', 'When asked, press Send invoice to Finance, type its number and add its photos or PDF (you can add several).', 'Send invoice to Finance', ['form', 'Sales invoice', null, ['Sales invoice number|0001', 'Photos of the invoice|invoice.jpg'], 'Invoice sent'], 'confirm bills'],
            ['Give the 1st approval', 'Check the trips and rates. Approve the bill and it moves on to the Manager.', 'Approve (1st)', ['card', 'Amount', 'For 1st approval', ['Total|₱9,520.00'], 'Approved'], 'approve-first bills'],
            ['Give the 2nd approval', 'Approve the bill and it moves on to Finance.', 'Approve (2nd)', ['card', 'Amount', 'For 2nd approval', ['Total|₱9,520.00'], 'Approved'], 'approve-final bills'],
            ['Add or remove a charge', 'Under Amount, Add charge puts an extra such as toll on the bill, or deducts one. No tax is worked out on it. The x beside a charge removes it.', 'Add charge', ['form', 'Add charge', null, ['What is it for?|Toll fee', 'Amount|₱500.00'], 'Added'], 'adjust bills'],
            ['Print or download', 'Under Amount, the Print or download button opens a small menu: Print opens the bill on paper, Download PDF and Download Excel save a copy with the trips, the taxes and the total.', 'PDF', ['card', 'Amount', null, ['Total|₱9,520.00'], 'File saved']],
            ['Pay it', 'Finance checks the bill, types the RFP number from BOS, then releases the check. RFP numbers on the Bills page takes many bills at once.', 'Release check', ['card', 'Payment', 'For release', ['RFP number|10023'], 'Check released'], 'process bills'],
            ['When something is wrong', 'Before you confirm, Request adjustment sends the bill back to Logistics to be fixed. Say what is wrong so they know what to change.', 'Request adjustment', ['form', 'Request adjustment', null, ['What is wrong?|One rate is too low'], 'Sent back'], 'confirm bills'],
        ],
    ],

    'truckers.index' => $masterlist('Truckers', 'Add trucker', 'Sample Trucking', 'TST',
        ['Let them sign in', 'Accounts on a row says who signs in for that company. Those people only see their own trips and bills.', 'Accounts', ['list', 'Sample Trucking', 'row', ['Sample Trucking|TST'], null], 'edit users'],
        ['Our own trucks', 'Your own company is not listed here: it is on the Internal truckers tab. To move a company there, press Edit and set Fleet to Internal.', 'Edit', ['list', 'Own Fleet', 'row', ['Own Fleet|OWN'], null], 'edit masterlists'],
        ['Add many at once', 'Import takes an Excel file: download the current list or a blank template, fill it in, then check the file. It says what will change before you confirm, and nothing is deleted.', 'Import', ['card', 'Import truckers', null, ['To add|12', 'To change|5'], null], 'edit masterlists']),

    'internal-truckers.index' => $masterlist('Internal truckers', 'Add internal trucker', 'Own Fleet', 'OWN',
        ['How their trips work', 'Trips of these companies need no confirmation, and the driver and helpers are paid from the Salary matrix. To move a company to Truckers, press Edit and set Fleet to Outside.', 'Edit', ['list', 'Own Fleet', 'row', ['Own Fleet|OWN'], null], 'edit masterlists'],
        ['Add many at once', 'Import takes an Excel file: download the current list or a blank template, fill it in, then check the file. It says what will change before you confirm, and nothing is deleted.', 'Import', ['card', 'Import internal truckers', null, ['To add|12', 'To change|5'], null], 'edit masterlists']),

    'trucks.index' => $masterlist('Trucks', 'Add truck', 'NAB 5678', 'L300',
        ['Add many at once', 'Import takes an Excel file: download the current list or a blank template, fill it in, then check the file. It says what will change before you confirm, and nothing is deleted.', 'Import', ['card', 'Import trucks', null, ['To add|12', 'To change|5'], null], 'edit masterlists']),

    'drivers.index' => $masterlist('Drivers and crew', 'Add driver', 'Juan Cruz', 'Driver',
        ['Add many at once', 'Import takes an Excel file: download the current list or a blank template, fill it in, then check the file. It says what will change before you confirm, and nothing is deleted.', 'Import', ['card', 'Import drivers and crew', null, ['To add|12', 'To change|5'], null], 'edit masterlists']),

    'stores.index' => $masterlist('Stores', 'Add store', 'Taguig store', 'Metro Manila',
        ['Get them from the customer list', 'Sync adds new stores from the company customer list and updates yours. It says what will change before you confirm, and a blank there never erases anything here.', 'Sync', ['card', 'Sync stores', null, ['To add|12', 'To update|5'], null], 'edit masterlists'],
        ['Put a store on the map', 'In the add or edit form, click the map where the store is, or drag the pin. The coordinates fill in by themselves. A store without a pin is left off the trip maps. To find the ones still to place, open Filters and choose No pin under Map pin.', 'Edit', ['form', 'Edit store', null, ['Latitude|14.5176', 'Longitude|121.0509'], 'Saved'], 'edit masterlists', 'maps']),

    'rates.index' => $masterlist('Rates', 'Add rate', 'Cavite, L300', '₱4,400.00',
        ['A price change', 'Add the new price with the date it starts. Trips that already have a rate keep it.', 'Add rate', ['form', 'Add rate', null, ['Amount|₱4,600.00', 'Starts|January 1'], 'Saved'], 'edit masterlists'],
        ['See a price over time', 'Each place is listed once, at the price in effect. History on its row has every other date, upcoming ones too, with who added and corrected each.', 'History', ['card', 'Price history', null, ['₱4,600.00|From January 1', '₱4,400.00|In effect'], null]],
        ['Fix or remove one date', 'In History, edit or delete any one date. Deleting the price in effect brings back the one before it.', 'History', ['card', 'Price history', null, ['₱4,400.00|In effect'], 'Deleted'], 'edit masterlists'],
        ['Add many at once', 'Import takes an Excel file: download the current rates or a blank template, fill it in, then check the file. It says what will change before you confirm, and nothing is deleted.', 'Import', ['card', 'Import rates', null, ['To add|12', 'Prices to change|5'], null], 'edit masterlists']),

    'salary-rates.index' => $masterlist('Salary matrix', 'Add salary rate', 'Cavite, ELF', '₱750.00',
        ['How a trip is matched', 'To can be a store name, city, province or area, tried in that order. A trip takes the highest amount of its stores.', 'Search', ['list', 'Cavite', 'top', ['Cavite|Driver ₱750.00'], null]],
        ['Add many at once', 'Import takes an Excel file: download the current salary rates or a blank template, fill it in, then check the file. It says what will change before you confirm, and nothing is deleted.', 'Import', ['card', 'Import salary rates', null, ['To add|12', 'To change|5'], null], 'edit masterlists']),

    'crew-pay.index' => [
        'title' => 'Crew Pay',
        'steps' => [
            ['Pick the days', 'It opens on the last pay period that is over. Switch between Weekly, Biweekly and Monthly, step with Previous and Next, or type the days and press Show.', 'Show', ['card', 'Days', null, ['From|Monday', 'To|Sunday'], null]],
            ['Take it to payroll', 'Download Excel gives the total per person and every trip behind it.', 'Download Excel', ['card', 'Per person', null, ['Juan Cruz|₱3,600.00'], 'Downloaded']],
        ],
    ],

    'my-drivers.index' => [
        'title' => 'My Drivers',
        'steps' => [
            ['Add your people', 'Press Add driver, type the name, pick Driver or Crew and save. Logistics sees them right away.', 'Add driver', ['form', 'Add driver', null, ['Name|Juan Cruz', 'Role|Driver'], 'Saved']],
            ['Keep them up to date', 'Press Edit to change a name or number. Remove takes someone off your list. The usual driver of a truck cannot be removed until Logistics changes the truck.', 'Edit', ['list', 'Juan Cruz', 'row', ['Juan Cruz|Driver'], null]],
            ['Let drivers see their trips', 'Press Create link and send the one link to your drivers. On each driver press Give a PIN, then type 6 numbers or press Generate for a random one, and tell it to the driver. Show PIN on the card reads it again and Hide PIN covers it. Generate all PINs gives every driver that has none a random one. The driver opens the link, taps their name, presses the 6 numbers of the PIN on the keypad, then sees their own trips and stores, never the rates.', 'Create link', ['card', 'Driver login link', null, ['Link|On', 'Drivers|2 can sign in'], 'Link ready']],
            ['If something goes wrong', 'Change PIN signs the driver out. Unlock lets a driver try again after five wrong PINs. Turn off stops one driver. Sign everyone out makes every driver type the PIN again. New link replaces the link if it got to the wrong person.', 'Unlock', ['list', 'Juan Cruz', 'row', ['Juan Cruz|Locked'], null]],
        ],
    ],

    'depots.index' => $masterlist('Depots', 'Add depot', 'Sta Rosa', 'Laguna',
        ['Put the depot on the map', 'In the add or edit form, click the map where the depot is. The trip page then draws the route from it. The tracking link never shows it.', 'Edit', ['form', 'Edit depot', null, ['Latitude|14.3122', 'Longitude|121.1114'], 'Saved'], 'edit masterlists', 'maps']),

    'truck-types.index' => $masterlist('Truck types', 'Add truck type', 'CLOSE VAN', 'Truck type',
        ['How they are used', 'Every truck and every rate has a truck type, and a trip is priced with the rates of its type. A type in use cannot be deleted.', 'Search', ['list', 'L300', 'top', ['L300|Truck type'], null]]),

    'gl-accounts.index' => $masterlist('GL accounts', 'Add GL account', '56001010', 'GL account',
        ['How they are used', 'A trucker, a tax code and a charge (What is it for?) pick from this list, and the number goes to GL Account in the BOS file.', 'Search', ['list', '56001010', 'top', ['56001010|Hauling fees'], null]]),

    'tax-codes.index' => [
        'title' => 'Tax Codes',
        'steps' => [
            ['What these are', 'Each trucker has a VAT code and a withholding tax code. Their bills take the rates of those codes. On a computer or tablet, Card shows them as cards instead of rows.', 'Search', ['list', 'VATINP', 'top', ['VATINP-S|12%', 'VATIX|0%'], null]],
            ['Add a code', 'Press the add button, pick the type, type the code and its rate, and save.', 'Add tax code', ['form', 'Add tax code', null, ['Code|WI160', 'Rate (%)|2'], 'Saved'], 'edit settings'],
            ['Change a rate', 'Press Edit and type the new rate. Bills made from then on use it. Bills that exist stay as they are.', 'Edit', ['list', 'WC160', 'row', ['WC160|2%'], null], 'edit settings'],
        ],
    ],

    'roles.index' => [
        'title' => 'Roles',
        'steps' => [
            ['Create a role', 'Name it after the job, for example Support. A role is a bundle of permissions you can give to many people.', 'Add Role', ['form', 'Create Role', null, ['Role Name|Support'], null], 'create roles'],
            ['Tick its permissions', 'Choose exactly what its people may do, and nothing more. You can only give access that you have yourself.', 'Create Role', ['card', 'Permissions', null, ['view users|✓', 'edit users|✓', 'view audit-logs|✓'], 'Role created'], 'create roles'],
            ['Review a role', 'See what a role allows and how many users hold it. Protected roles are locked and cannot be changed. On a computer or tablet, Card shows them as cards instead of rows.', 'View', ['list', 'All roles', 'row', ['Support|2 users', 'Customer|140 users'], null]],
        ],
    ],

    'users.index' => [
        'title' => 'Users',
        'steps' => [
            ['Add a user', 'Enter their name, email and a password.', 'Add User', ['form', 'Create User', null, ['First Name|Maria', 'Email|maria@example.com', 'Password|••••••••••'], null], 'create users'],
            ['Give them a role', 'Pick at least one role. A user without a role cannot open any page that needs a permission.', 'Create User', ['card', 'Select roles', null, ['Customer|✓', 'Support|'], 'User created'], 'create users'],
            ['Invite by email', 'Enter an address and pick a role, add another row for each person, then send. Each gets a one-time link to sign up with that role. Unused invites are listed below, to resend or cancel.', 'Invite', ['form', 'Invite People', null, ['Email address|maria@example.com', 'Role|Customer'], 'Invite sent'], 'create users'],
            ['Find someone', 'Search by name or email, or filter by role to see who holds it. On a computer or tablet, Card shows them as cards instead of rows.','All roles', ['list', 'maria', 'top', ['Maria Santos|Customer', 'Mario Cruz|Support'], null]],
            ['Change an account', 'Edit details, reset a password or change roles. You cannot change your own roles, so nobody can promote themselves.', 'Edit', ['list', 'maria', 'row', ['Maria Santos|Customer'], null], 'edit users'],
        ],
    ],

    'settings.index' => [
        'title' => 'System Configuration',
        'steps' => [
            ['Make it yours', 'Branding sets the app name, the logo and the colour theme. The change shows on every page after you save.', 'Branding', ['tabs', 'Notifications|Public pages', null, ['App name|Acme', 'Theme|Emerald'], null]],
            ['Set notices', 'Notifications says how updates are delivered and who else gets a copy. Public pages holds the help, privacy and terms texts.', 'Notifications', ['tabs', 'Branding|Public pages', null, ['Email|On', 'Watchers|2'], null]],
            ['Follow the trucks', 'Live position is off until you turn it on. When it is on, a driver presses Start driving on their phone page and the truck\'s place is sent every number of seconds you set, while the trip is on the road. Choose who sees it: staff only, or also the trucker of that trip. Leave Show it on the tracking link off unless customers really need it: it tells strangers where a loaded truck is. The trail is deleted after the days you set. I arrived button lets the driver mark each store. Start trip button lets the driver mark when the truck leaves: the time and place are kept with the trip, and with Record truck position on it also starts sharing the truck\'s place.', 'Maps', ['tabs', 'Branding|Notifications', null, ['Record truck position|Off', 'Keep the trail for|7 days'], null]],
            ['Choose the map', 'Maps switches maps on or off, says whether the tracking link shows one, and sets which map style is drawn. Leave the style empty for the built-in map.', 'Maps', ['tabs', 'Branding|Notifications', null, ['Show maps|On', 'Tracking link|On'], null]],
            ['Undo a mistake', 'A setting you changed is marked Edited and shows its old value. Press Undo to put just that one back before you save.', 'Undo', ['card', 'App name', 'Edited', ['Was|Acme', 'Now|Acme Freight'], 'Restored'], 'edit settings'],
            ['Save', 'One button saves the changes of every tab together. If something is wrong, the page opens the tab with the problem and tells you what to fix.', 'Save Configuration', ['card', 'Unsaved changes', '2', ['Theme|Edited', 'Email|Edited'], 'Saved'], 'edit settings'],
        ],
    ],

    'audit-logs.index' => [
        'title' => 'Audit Trail',
        'steps' => [
            ['Search the history', 'Filter by person, action, record, type, result or dates to find out who did what and when. Entries cannot be edited or deleted.', 'Search', ['list', 'maria', 'top', ['Maria signed in|OK', 'Mario changed a role|OK'], null]],
            ['Open an entry', 'See who did it, from which address and browser, and what changed before and after. A Failed result shows something that was refused.', 'Details', ['list', 'maria', 'row', ['Role updated|OK', 'Sign in|Failed'], null]],
            ['Export it', 'Download the filtered list as a CSV file to keep, share or check in Excel.', 'Export CSV', ['card', 'Filtered list', null, ['Entries|128'], 'audit-trail.csv saved']],
        ],
    ],

    'audit-logs.show' => [
        'title' => 'Audit entry',
        'steps' => [
            ['Read the entry', 'This is who did it, when, with which result and from which browser.', 'Details', ['card', 'Role updated', 'OK', ['Person|Mario Cruz', 'When|Dec 1, 10:12'], null]],
            ['Compare the values', 'What changed lists each field with its value before and after. Passwords are never stored in the trail.', 'What changed', ['card', 'Name', null, ['Before|Support', 'After|Support team'], null]],
            ['Go back', 'Return to the whole list with your filters still in place.', 'Back to the list', ['card', 'Audit entry', null, ['Result|OK'], null]],
        ],
    ],

    'notifications.index' => [
        'title' => 'Notifications',
        'steps' => [
            ['Read your updates', 'Everything that concerns you lands here, newest first. Unread ones are marked so you can spot them. Press one to open what it is about.', 'Open', ['list', 'Latest', 'row', ['Your access was updated|Unread', 'Welcome|'], null]],
            ['Use the bell', 'The bell in the top corner shows how many are unread and the latest few, on every page, so you do not have to come back here.', 'Notifications', ['card', '🔔 Latest', '2', ['Your access was updated|now', 'Welcome|5m'], null]],
            ['Also by email', 'The same updates are sent to your account email address, so you still hear about them when you are not on the site.', 'Notifications', ['card', 'New email', null, ['Your access was updated|now'], null], null, 'email'],
            ['Clear the badge', 'Mark everything as read in one go, and the number on the bell goes away.', 'Mark all as read', ['card', 'Notifications', '2', ['Unread|2'], 'All caught up']],
        ],
    ],

    'profile.edit' => [
        'title' => 'Profile',
        'steps' => [
            ['Keep your details right', 'Update your name and email. Staff and the notifications use these, so keep them current. Save changes turns on once you change something, and a field tells you what is wrong as soon as you leave it.', 'Save changes', ['form', 'Profile Information', null, ['First Name|Maria', 'Last Name|Santos'], 'Saved']],
            ['Change your password', 'Type your current password, then the new one twice. The bar under it shows how strong it is, and the eye shows what you typed. Use a long one you do not use anywhere else.', 'Update password', ['form', 'Update Password', null, ['Current Password|••••••••', 'New Password|••••••••••'], 'Saved']],
            ['Leave only if you mean it', 'Delete Account removes your account for good, and asks you to confirm with your password first.', 'Delete Account', ['card', 'Delete Account', null, ['Confirmation|required'], null]],
        ],
    ],

];
