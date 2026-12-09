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
        // A module adds its records here: 'trips' => ['table' => 'trips', 'key' => 'trip_id', 'label' => ['reference'], 'hide' => []],
    ],

    /*
     * What each change is called in the log. A route that is not here is still logged, under
     * its headline ("Roles Store"); add a line to give it a proper sentence.
     */
    'actions' => [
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
