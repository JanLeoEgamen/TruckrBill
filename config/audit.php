<?php

return [

    /*
     * The audit trail (docs/security.md, "Audit trail"). AUDIT_ENABLED=false switches the
     * whole thing off (nothing is written); the viewer page keeps working on what exists.
     */
    'enabled' => (bool) env('AUDIT_ENABLED', true),

    /*
     * Also log the pages a person opens (one row per full page load, never the AJAX polls
     * and table feeds). OFF by default: navigation is the bulk of the rows and says little.
     * Changes, refusals and sign in / out / failed sign in are logged either way (they do not
     * depend on this switch). Turn on with AUDIT_LOG_VIEWS=true.
     */
    'log_views' => (bool) env('AUDIT_LOG_VIEWS', false),

    /*
     * Days an entry is kept; `php artisan audit:prune` (scheduled daily) deletes older ones.
     * 0 keeps everything for ever.
     */
    'retention_days' => (int) env('AUDIT_RETENTION_DAYS', 365),

    /*
     * Routes never logged: sign out has its own entry (from the auth event), the rest are
     * the polls that would only add noise.
     */
    'skip_routes' => [
        'logout',
        'notifications.feed',
        'notifications.open',
        // Its address is the key to the page: it must not be written down.
        'track.show',
    ],

    /*
     * GET routes that are not pages but still matter: they are logged as an action.
     */
    'always_log' => [
        'audit-logs.export',
    ],

    /*
     * A field whose name CONTAINS one of these is stored as "[hidden]" in the input.
     */
    'hidden_fields' => ['password', 'token', 'secret', 'pin', 'card', 'cvv'],

    /*
     * The record a route is about, found by the route prefix (`users.destroy` -> `users`) and
     * the `{id}` in the URL. It is read BEFORE the request runs (so a record that is deleted
     * still has its label) and again AFTER (so the difference can be stored).
     *
     *   table / key  where the record lives
     *   label        the columns that name it, joined with a space
     *   hide         columns never copied into a log row
     */
    'subjects' => [
        'users' => ['table' => 'users', 'key' => 'id', 'label' => ['first_name', 'last_name'], 'hide' => ['password', 'remember_token', 'google_id']],
        'roles' => ['table' => 'roles', 'key' => 'id', 'label' => ['name'], 'hide' => []],
        'invitations' => ['table' => 'invitations', 'key' => 'invitation_id', 'label' => ['email'], 'hide' => ['token_hash']],
        'trips' => ['table' => 'trips', 'key' => 'id', 'label' => ['delivery_date'], 'hide' => ['signature_path', 'share_token']],
        'adjustments' => ['table' => 'billing_adjustments', 'key' => 'id', 'label' => ['type', 'requested_amount'], 'hide' => []],
        'incidents' => ['table' => 'incidents', 'key' => 'id', 'label' => ['type', 'happened_at'], 'hide' => ['photos']],
        'announcements' => ['table' => 'announcements', 'key' => 'id', 'label' => ['title'], 'hide' => []],
        'bills' => ['table' => 'bills', 'key' => 'id', 'label' => ['number'], 'hide' => ['si_files']],
        'truckers' => ['table' => 'truckers', 'key' => 'id', 'label' => ['company_name'], 'hide' => []],
        'internal-truckers' => ['table' => 'truckers', 'key' => 'id', 'label' => ['company_name'], 'hide' => []],
        'truck-types' => ['table' => 'truck_types', 'key' => 'id', 'label' => ['name'], 'hide' => []],
        'gl-accounts' => ['table' => 'gl_accounts', 'key' => 'id', 'label' => ['name'], 'hide' => []],
        'trucks' => ['table' => 'trucks', 'key' => 'id', 'label' => ['plate_number'], 'hide' => []],
        'drivers' => ['table' => 'drivers', 'key' => 'id', 'label' => ['name'], 'hide' => []],
        'my-drivers' => ['table' => 'drivers', 'key' => 'id', 'label' => ['name'], 'hide' => []],
        'stores' => ['table' => 'stores', 'key' => 'id', 'label' => ['name'], 'hide' => []],
        'rates' => ['table' => 'rates', 'key' => 'id', 'label' => ['province', 'city', 'truck_type_id'], 'hide' => [], 'lookup' => ['truck_type_id' => ['truck_types', 'name']]],
        'depots' => ['table' => 'depots', 'key' => 'id', 'label' => ['name'], 'hide' => []],
        'salary-rates' => ['table' => 'salary_rates', 'key' => 'id', 'label' => ['destination', 'truck_type_id'], 'hide' => [], 'lookup' => ['truck_type_id' => ['truck_types', 'name']]],
        'tax-codes' => ['table' => 'tax_codes', 'key' => 'id', 'label' => ['code'], 'hide' => []],
        'stop-file-types' => ['table' => 'stop_file_types', 'key' => 'id', 'label' => ['sale_type', 'name'], 'hide' => ['example_path']],
        // A module adds its records here: 'trips' => ['table' => 'trips', 'key' => 'trip_id', 'label' => ['reference'], 'hide' => []],
    ],

    /*
     * What each change is called in the log. A route that is not here is still logged, under
     * its headline ("Roles Store"); add a line to give it a proper sentence.
     */
    'actions' => [
        'schedule.preview' => 'Checked a schedule file',
        'schedule.store' => 'Uploaded a schedule',
        'schedule.rows.update' => 'Edited the rows of a schedule preview',
        'schedule.drafts.store' => 'Saved a schedule as a draft',
        'schedule.drafts.destroy' => 'Deleted a schedule draft',
        'trips.store' => 'Added a trip by hand',
        'trips.confirm' => 'Confirmed a trip',
        'trips.confirm-many' => 'Confirmed several trips',
        'trips.decline' => 'Declined a trip',
        'trips.ask-rate' => 'Asked for another trip rate',
        'trips.rate' => 'Set a trip rate',
        'trips.driver' => 'Named the driver of a trip',
        'trips.reassign' => 'Changed the truck of a trip',
        'trips.cancel' => 'Cancelled a trip',
        'trips.archive' => 'Archived a trip',
        'trips.unarchive' => 'Brought an archived trip back',
        'trips.share.store' => 'Created the tracking link of a trip',
        'trips.share.destroy' => 'Turned off the tracking link of a trip',
        'trips.stops.store' => 'Added a stop to a trip',
        'trips.stops.destroy' => 'Removed a stop from a trip',
        'trips.stops.documents.store' => 'Added a file to a stop',
        'trips.stops.documents.destroy' => 'Removed a file from a stop',
        'stops.assign' => 'Put a waiting stop on a trip',
        'stops.assign-many' => 'Put several waiting stops on a trip',
        'stops.dispose' => 'Send waiting stops to Transpotify or back to the farm',
        'stops.undispose' => 'Put sent-away stops back in the waiting list',
        'trips.dispatch' => 'Dispatched a truck',
        'trips.results' => 'Saved delivery results',
        'trips.close' => 'Closed a trip',
        'trips.incidents.store' => 'Filed an incident report',
        'adjustments.store' => 'Requested a billing adjustment',
        'adjustments.first' => 'Reviewed a billing adjustment (Approver 01)',
        'adjustments.final' => 'Decided a billing adjustment (Approver 02)',
        'incidents.approve' => 'Approved an incident report',
        'incidents.reject' => 'Turned down an incident report',
        'incidents.validate' => 'Validated or withdrew an incident report',
        'incidents.files.store' => 'Attached files to an incident report',
        'incidents.resolve' => 'Resolved an incident',
        'incidents.reopen' => 'Opened an incident again',
        'incidents.charges.store' => 'Added a bill charge from an incident',
        'incidents.contest' => 'Contested an incident report',
        'incidents.charges.destroy' => 'Removed a charge from an incident',
        'approvals.update' => 'Changed who gives an approval',
        'announcements.store' => 'Sent an announcement',
        'announcements.destroy' => 'Cancelled an announcement',
        'bills.generate' => 'Made bills',
        'bills.confirm' => 'Confirmed a bill',
        'bills.approve' => 'Approved a bill (1st)',
        'bills.final-approve' => 'Approved a bill (2nd)',
        'bills.check' => 'Checked a bill',
        'bills.invoice' => 'Sent a sales invoice',
        'bills.process' => 'Processed a bill',
        'bills.rfp.store' => 'Added RFP numbers',
        'bills.release' => 'Released a payment',
        'bills.receive' => 'Confirmed a payment',
        'bills.resubmit' => 'Resubmitted a bill',
        'bills.return-invoice' => 'Returned a sales invoice',
        'bills.not-received' => 'Reported a payment as not received',
        'bills.request-adjustment' => 'Asked to adjust a bill',
        'bills.disapprove' => 'Disapproved a bill',
        'bills.trips.rate' => 'Changed a rate on a bill',
        'bills.trips.destroy' => 'Removed a trip from a bill',
        'bills.adjustment' => 'Set a bill adjustment',
        'bills.charges.store' => 'Added a charge to a bill',
        'bills.charges.destroy' => 'Removed a charge from a bill',
        'truckers.accounts.store' => 'Linked an account to a trucker',
        'truckers.accounts.invite' => 'Invited someone to sign in for a trucker',
        'truckers.accounts.destroy' => 'Unlinked an account from a trucker',
        'company.switch' => 'Switched the active trucking company',
        'truckers.store' => 'Added a trucker',
        'truckers.update' => 'Edited a trucker',
        'truckers.destroy' => 'Deleted a trucker',
        'truckers.import' => 'Checked or imported a truckers file',
        'internal-truckers.store' => 'Added an internal trucker',
        'internal-truckers.update' => 'Edited an internal trucker',
        'internal-truckers.destroy' => 'Deleted an internal trucker',
        'internal-truckers.import' => 'Checked or imported a internal truckers file',
        'trucks.store' => 'Added a truck',
        'trucks.update' => 'Edited a truck',
        'trucks.destroy' => 'Deleted a truck',
        'trucks.import' => 'Checked or imported a trucks file',
        'my-drivers.store' => 'Added a driver of their company',
        'my-drivers.update' => 'Edited a driver of their company',
        'my-drivers.destroy' => 'Removed a driver of their company',
        'my-drivers.link.store' => 'Made the driver login link of their company',
        'my-drivers.link.destroy' => 'Turned off the driver login link of their company',
        'my-drivers.sign-out' => 'Signed every driver of their company out',
        'my-drivers.pin.update' => 'Set the PIN of a driver',
        'my-drivers.pin.generate' => 'Made a PIN for every driver of their company that had none',
        'my-drivers.pin.reveal' => 'Looked at the PIN of a driver',
        'my-drivers.pin.destroy' => 'Turned off the sign in of a driver',
        'my-drivers.pin.unlock' => 'Unlocked the sign in of a driver',
        'drivers.store' => 'Added a driver',
        'drivers.update' => 'Edited a driver',
        'drivers.destroy' => 'Deleted a driver',
        'drivers.import' => 'Checked or imported a drivers file',
        'stores.store' => 'Added a store',
        'stores.update' => 'Edited a store',
        'stores.destroy' => 'Deleted a store',
        'stores.sync' => 'Synced the stores with the customer list',
        'rates.store' => 'Added a rate',
        'rates.update' => 'Edited a rate',
        'rates.destroy' => 'Deleted a rate',
        'rates.import' => 'Checked or imported a rates file',
        'truck-types.store' => 'Added a truck type',
        'truck-types.update' => 'Edited a truck type',
        'truck-types.destroy' => 'Deleted a truck type',
        'gl-accounts.store' => 'Added a GL account',
        'gl-accounts.update' => 'Edited a GL account',
        'gl-accounts.destroy' => 'Deleted a GL account',
        'salary-rates.store' => 'Added a salary rate',
        'salary-rates.update' => 'Edited a salary rate',
        'salary-rates.destroy' => 'Deleted a salary rate',
        'salary-rates.import' => 'Checked or imported a salary matrix file',
        'trips.pay' => 'Changed the driver and crew pay of a trip',
        'depots.store' => 'Added a depot',
        'depots.update' => 'Edited a depot',
        'depots.destroy' => 'Deleted a depot',
        'tax-codes.store' => 'Added a tax code',
        'tax-codes.update' => 'Edited a tax code',
        'tax-codes.destroy' => 'Deleted a tax code',
        'stop-file-types.store' => 'Added a stop file type',
        'stop-file-types.update' => 'Edited a stop file type',
        'stop-file-types.destroy' => 'Removed a stop file type',
        'users.store' => 'Created a user',
        'users.invite' => 'Invited people by email',
        'invitations.resend' => 'Resent an invite',
        'invitations.destroy' => 'Cancelled an invite',
        'users.update' => 'Edited a user',
        'users.destroy' => 'Deleted a user',
        'roles.store' => 'Created a role',
        'roles.update' => 'Edited a role',
        'roles.destroy' => 'Deleted a role',
        'notifications.read-all' => 'Marked every notification as read',
        'settings.update' => 'Changed the system configuration',
        'profile.update' => 'Updated their profile',
        'profile.destroy' => 'Deleted their own account',
        'profile.complete.store' => 'Completed their profile',
        'password.update' => 'Changed their password',
        'verification.send' => 'Asked for a new verification email',
    ],
];
