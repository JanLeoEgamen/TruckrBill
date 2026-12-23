<?php

use App\Http\Controllers\ActionStickerController;
use App\Http\Controllers\ActiveCompanyController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BillController;
use App\Http\Controllers\CrewPayController;
use App\Http\Controllers\Masterlists\MasterlistController;
use App\Http\Controllers\Masterlists\MasterlistImportController;
use App\Http\Controllers\Masterlists\StoreSyncController;
use App\Http\Controllers\Masterlists\TruckerAccountController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\TripController;
use App\Http\Controllers\TripTrackingController;
use App\Support\BillFlow;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DriverAccessController;
use App\Http\Controllers\DriverPassController;
use App\Http\Controllers\BillingAdjustmentController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\MyDriverController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StopDocumentController;
use App\Http\Controllers\StopFileTypeController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\TaxCodeController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

// The public landing page.
Route::get('/', WelcomeController::class)->name('welcome');

// Installing the app on a phone or desktop: the manifest and the page shown with no network (public/sw.js
// is the service worker, a plain file at the root so that it can control the whole site).
Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/offline', [PwaController::class, 'offline'])->name('pwa.offline');

// The help and support page: public (visitors who cannot sign in need it too); its text and
// contact details are settings.
Route::get('/support', SupportController::class)->name('support');

// The legal pages: public (the sign in / sign up pages link to them); their text is a setting.
Route::get('/privacy-policy', [LegalPageController::class, 'show'])->defaults('page', 'privacy-policy')->name('privacy-policy');
Route::get('/terms-of-service', [LegalPageController::class, 'show'])->defaults('page', 'terms-of-service')->name('terms-of-service');

// A trip followed by its tracking link: public, the random token is what lets someone in.
Route::get('/track/{token}', [TripTrackingController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1,trip-track')->name('track.show');

// The driver pass: a trucking company's login link, and a driver's own trips. Public on purpose (a driver
// has no account): the link and the PIN are the key. Wrong PINs lock one driver (DriverPass::check) and
// the sign in is also limited per phone.
Route::get('/driver-login/{token}', [DriverPassController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1,driver-page')->name('driver.login');
Route::post('/driver-login/{token}', [DriverPassController::class, 'signIn'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,5,driver-pin')->name('driver.sign-in');
Route::get('/driver', [DriverPassController::class, 'trips'])->middleware('throttle:60,1,driver-page')->name('driver.trips');
// The live position of the truck and "I arrived": the driver's phone, by the same cookie. Both refuse unless System Configuration -> Maps allows them.
Route::post('/driver/trips/{id}/position', [DriverPassController::class, 'position'])->whereNumber('id')->middleware('throttle:60,1,driver-live')->name('driver.position');
Route::post('/driver/trips/{id}/started', [DriverPassController::class, 'startTrip'])->whereNumber('id')->middleware('throttle:30,1,driver-live')->name('driver.started');
Route::post('/driver/stops/{id}/arrived', [DriverPassController::class, 'arrive'])->whereNumber('id')->middleware('throttle:30,1,driver-live')->name('driver.arrived');
Route::post('/driver/sign-out', [DriverPassController::class, 'signOut'])->middleware('throttle:20,1,driver-page')->name('driver.sign-out');

Route::get('/dashboard', DashboardController::class)
    ->middleware(['auth', 'profile.complete', 'verified'])->name('dashboard');
// The delivery calendar alone (its month arrows load it in the background): the card's own permission.
Route::get('/dashboard/calendar', [DashboardController::class, 'calendar'])
    ->middleware(['auth', 'profile.complete'])->name('dashboard.calendar');

// `profile.complete`: a user who signed up with Google is held on /complete-profile first.
Route::middleware(['auth', 'profile.complete'])->group(function () {
    // An account of several companies picks the one it works in (any signed-in account; only its own companies are accepted).
    Route::post('/account/company', [ActiveCompanyController::class, 'update'])->name('company.switch');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // The page behind a sidebar group's title (operations, master-data, access): cards for the pages of
    // the group this person may open. No permission of its own; a group with nothing for them is a 404.
    Route::get('/overview/{group}', [OverviewController::class, 'show'])
        ->where('group', '[a-z-]+')->name('overview.show');

    // The signed-in user's own notifications. No permission (like the profile): every
    // query is scoped to the user. The feed is what the bell polls.
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/feed', [NotificationController::class, 'feed'])->name('notifications.feed');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{id}/open', [NotificationController::class, 'open'])
        ->whereNumber('id')->name('notifications.open');

    // The floating stickers (what this person has to act on now, JSON): view work-queue, like the dashboard card.
    Route::get('/action-stickers', [ActionStickerController::class, 'index'])->name('action-stickers.index');

    // System configuration (branding, theme, notifications, legal and support pages): view settings / edit settings.
    Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
    Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');

    // Roles: permissions (view roles, create roles, ...) are checked in the controller.
    Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
    Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
    Route::get('/roles/{id}/edit', [RoleController::class, 'edit'])
        ->whereNumber('id')->name('roles.edit');
    Route::put('/roles/{id}', [RoleController::class, 'update'])
        ->whereNumber('id')->name('roles.update');
    Route::delete('/roles/{id}', [RoleController::class, 'destroy'])
        ->whereNumber('id')->name('roles.destroy');

    // Audit trail: read only (no route changes or deletes an entry). Permission: view audit-logs.
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('/audit-logs/export', [AuditLogController::class, 'export'])->name('audit-logs.export');
    Route::get('/audit-logs/{id}', [AuditLogController::class, 'show'])
        ->whereNumber('id')->name('audit-logs.show');

    // Stores follow the company customer list. Permission: edit masterlists.
    Route::post('/stores/sync', StoreSyncController::class)->name('stores.sync');

    // Master data: one controller for all six lists (config/masterlists.php). view / edit masterlists.
    foreach (config('masterlists.types') as $type => $definition) {
        Route::get("/{$type}", [MasterlistController::class, 'index'])->defaults('type', $type)->name("{$type}.index");
        Route::post("/{$type}", [MasterlistController::class, 'store'])->defaults('type', $type)->name("{$type}.store");
        Route::get("/{$type}/{id}/edit", [MasterlistController::class, 'edit'])->defaults('type', $type)->whereNumber('id')->name("{$type}.edit");
        Route::put("/{$type}/{id}", [MasterlistController::class, 'update'])->defaults('type', $type)->whereNumber('id')->name("{$type}.update");
        Route::delete("/{$type}/{id}", [MasterlistController::class, 'destroy'])->defaults('type', $type)->whereNumber('id')->name("{$type}.destroy");

        if ($definition['history'] ?? false) {
            Route::get("/{$type}/{id}/history", [MasterlistController::class, 'history'])->defaults('type', $type)->whereNumber('id')->name("{$type}.history");
        }

        // From an Excel file: the template to fill in, and the upload.
        if (isset($definition['import'])) {
            Route::get("/{$type}/import/template", [MasterlistImportController::class, 'template'])->defaults('type', $type)->name("{$type}.import.template");
            Route::post("/{$type}/import", [MasterlistImportController::class, 'import'])->defaults('type', $type)->name("{$type}.import");
        }
    }

    // Tax codes: a list of its own under the System Configuration permissions (view / edit settings).
    Route::get('/tax-codes', [TaxCodeController::class, 'index'])->defaults('type', 'tax-codes')->name('tax-codes.index');
    Route::post('/tax-codes', [TaxCodeController::class, 'store'])->defaults('type', 'tax-codes')->name('tax-codes.store');
    Route::get('/tax-codes/{id}/edit', [TaxCodeController::class, 'edit'])->defaults('type', 'tax-codes')->whereNumber('id')->name('tax-codes.edit');
    Route::put('/tax-codes/{id}', [TaxCodeController::class, 'update'])->defaults('type', 'tax-codes')->whereNumber('id')->name('tax-codes.update');
    Route::delete('/tax-codes/{id}', [TaxCodeController::class, 'destroy'])->defaults('type', 'tax-codes')->whereNumber('id')->name('tax-codes.destroy');

    // Stop files: the files a stop carries, by the sale type of its store (System Configuration permissions).
    Route::get('/stop-file-types', [StopFileTypeController::class, 'index'])->name('stop-file-types.index');
    Route::post('/stop-file-types', [StopFileTypeController::class, 'store'])->name('stop-file-types.store');
    Route::put('/stop-file-types/{id}', [StopFileTypeController::class, 'update'])->whereNumber('id')->name('stop-file-types.update');
    Route::delete('/stop-file-types/{id}', [StopFileTypeController::class, 'destroy'])->whereNumber('id')->name('stop-file-types.destroy');
    Route::get('/stop-file-types/{id}/example', [StopFileTypeController::class, 'example'])->whereNumber('id')->name('stop-file-types.example');

    // Which accounts sign in for a trucking company. Permission: edit users.
    Route::get('/truckers/{id}/accounts', [TruckerAccountController::class, 'index'])->whereNumber('id')->name('truckers.accounts');
    Route::post('/truckers/{id}/accounts', [TruckerAccountController::class, 'store'])->whereNumber('id')->name('truckers.accounts.store');
    Route::post('/truckers/{id}/accounts/invite', [TruckerAccountController::class, 'invite'])->whereNumber('id')->name('truckers.accounts.invite');
    Route::get('/truckers/{id}/accounts/invites', [TruckerAccountController::class, 'invites'])->whereNumber('id')->name('truckers.accounts.invites');
    Route::post('/truckers/{id}/accounts/invite-link', [TruckerAccountController::class, 'inviteLink'])
        ->whereNumber('id')->middleware('throttle:12,1,invite-link')->name('truckers.accounts.invite-link');
    Route::delete('/truckers/{id}/accounts/{user}', [TruckerAccountController::class, 'destroy'])->whereNumber(['id', 'user'])->name('truckers.accounts.destroy');

    // Upload the delivery schedule. Permission: upload trips.
    Route::get('/schedule', [ScheduleController::class, 'create'])->name('schedule.create');
    Route::get('/schedule/template', [ScheduleController::class, 'template'])->name('schedule.template');
    Route::post('/schedule/preview', [ScheduleController::class, 'preview'])->name('schedule.preview');
    Route::post('/schedule', [ScheduleController::class, 'store'])->name('schedule.store');
    Route::post('/schedule/rows', [ScheduleController::class, 'updateRows'])->name('schedule.rows.update');
    // Drafts: a checked file kept for later. Each person only sees their own.
    Route::post('/schedule/drafts', [ScheduleController::class, 'saveDraft'])->name('schedule.drafts.store');
    Route::get('/schedule/drafts/{id}', [ScheduleController::class, 'openDraft'])->whereNumber('id')->name('schedule.drafts.open');
    Route::delete('/schedule/drafts/{id}', [ScheduleController::class, 'destroyDraft'])->whereNumber('id')->name('schedule.drafts.destroy');
    // The same permission adds a single trip by hand.
    Route::get('/trips/new', [ScheduleController::class, 'createTrip'])->name('trips.create');
    Route::get('/trips/new/stores', [ScheduleController::class, 'stores'])->name('trips.stores');
    Route::post('/trips', [ScheduleController::class, 'storeTrip'])->name('trips.store');

    // Trips: permissions are checked in the controller; a trucker account only reaches its own.
    Route::get('/trips', [TripController::class, 'index'])->name('trips.index');
    Route::get('/trips/unassigned', [TripController::class, 'unassigned'])->name('trips.unassigned');
    Route::post('/stops/assign', [TripController::class, 'assignMany'])->name('stops.assign-many');
    Route::post('/stops/dispose', [TripController::class, 'dispose'])->name('stops.dispose');
    Route::post('/stops/undispose', [TripController::class, 'undispose'])->name('stops.undispose');
    Route::post('/stops/{id}/assign', [TripController::class, 'assign'])->whereNumber('id')->name('stops.assign');
    Route::post('/trips/confirm', [TripController::class, 'confirmMany'])->name('trips.confirm-many');
    Route::prefix('/trips/{id}')->whereNumber('id')->name('trips.')->group(function () {
        Route::get('/', [TripController::class, 'show'])->name('show');
        Route::get('/signature', [TripController::class, 'signature'])->name('signature');
        // Where the truck is now and the route it drove: the trip page's map polls it while the trip is on the road.
        Route::get('/position', [TripController::class, 'position'])->name('position');
        Route::post('/confirm', [TripController::class, 'confirm'])->name('confirm');
        Route::post('/decline', [TripController::class, 'decline'])->name('decline');
        Route::post('/ask-rate', [TripController::class, 'askRate'])->name('ask-rate');
        Route::post('/rate', [TripController::class, 'rate'])->name('rate');
        Route::post('/driver', [TripController::class, 'driver'])->name('driver');
        Route::post('/reassign', [TripController::class, 'reassign'])->name('reassign');
        Route::post('/cancel', [TripController::class, 'cancel'])->name('cancel');
        Route::post('/archive', [TripController::class, 'archive'])->name('archive');
        Route::post('/unarchive', [TripController::class, 'unarchive'])->name('unarchive');
        Route::get('/stops/find', [TripController::class, 'findStore'])->name('stops.find');
        Route::post('/stops', [TripController::class, 'addStop'])->name('stops.store');
        Route::delete('/stops/{stop}', [TripController::class, 'removeStop'])->whereNumber('stop')->name('stops.destroy');
        Route::prefix('/stops/{stop}/documents')->whereNumber('stop')->name('stops.documents.')->group(function () {
            Route::get('/', [StopDocumentController::class, 'index'])->name('index');
            Route::post('/', [StopDocumentController::class, 'store'])->name('store');
            Route::get('/{document}', [StopDocumentController::class, 'show'])->whereNumber('document')->name('show');
            Route::delete('/{document}', [StopDocumentController::class, 'destroy'])->whereNumber('document')->name('destroy');
        });
        Route::post('/dispatch', [TripController::class, 'dispatchTrip'])->name('dispatch');
        Route::post('/results', [TripController::class, 'results'])->name('results');
        Route::post('/close', [TripController::class, 'close'])->name('close');
        Route::post('/pay', [TripController::class, 'pay'])->name('pay');
        Route::post('/share', [TripTrackingController::class, 'store'])->name('share.store');
        Route::delete('/share', [TripTrackingController::class, 'destroy'])->name('share.destroy');
        Route::post('/incidents', [IncidentController::class, 'store'])->name('incidents.store');
    });

    // Billing adjustment requests: a trucker asks, Approver 01 reviews, Approver 02 sets the final amount (people of the approval matrix).
    Route::get('/adjustments', [BillingAdjustmentController::class, 'index'])->name('adjustments.index');
    Route::get('/adjustments/create', [BillingAdjustmentController::class, 'create'])->name('adjustments.create');
    Route::post('/adjustments', [BillingAdjustmentController::class, 'store'])->name('adjustments.store');
    Route::prefix('/adjustments/{id}')->whereNumber('id')->name('adjustments.')->group(function () {
        Route::get('/', [BillingAdjustmentController::class, 'show'])->name('show');
        Route::post('/first', [BillingAdjustmentController::class, 'first'])->name('first');
        Route::post('/final', [BillingAdjustmentController::class, 'final'])->name('final');
    });

    // Incidents on trips (filed by the depot from the trip page above, approved by the depot head first). A trucker account only reaches its own.
    Route::get('/incidents', [IncidentController::class, 'index'])->name('incidents.index');
    Route::prefix('/incidents/{id}')->whereNumber('id')->name('incidents.')->group(function () {
        Route::get('/', [IncidentController::class, 'show'])->name('show');
        Route::get('/photos/{file}', [IncidentController::class, 'photo'])->whereNumber('file')->name('photo');
        Route::post('/approve', [IncidentController::class, 'approve'])->name('approve');
        Route::post('/reject', [IncidentController::class, 'reject'])->name('reject');
        Route::post('/resolve', [IncidentController::class, 'resolve'])->name('resolve');
        Route::post('/reopen', [IncidentController::class, 'reopen'])->name('reopen');
        Route::post('/charges', [IncidentController::class, 'addCharge'])->name('charges.store');
        Route::post('/contest', [IncidentController::class, 'contest'])->name('contest');
        Route::post('/validate', [IncidentController::class, 'validateReport'])->name('validate');
        Route::post('/files', [IncidentController::class, 'attachFiles'])->name('files.store');
        Route::get('/files/{file}', [IncidentController::class, 'file'])->whereNumber('file')->name('files.show');
        Route::get('/contest/photos/{file}', [IncidentController::class, 'contestPhoto'])->whereNumber('file')->name('contest.photo');
        Route::delete('/charges/{charge}', [IncidentController::class, 'removeCharge'])->whereNumber('charge')->name('charges.destroy');
    });

    // The approval matrix: who gives each approval. `level` is a key of App\Support\Approvals::LEVELS, not an id.
    // Permission: manage approvals.
    Route::get('/approvals', [ApprovalController::class, 'index'])->name('approvals.index');
    Route::put('/approvals/{level}', [ApprovalController::class, 'update'])->where('level', '[a-z_]+')->name('approvals.update');

    // Messages to everyone or to roles. Permission: send announcements.
    Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
    Route::delete('/announcements/{id}', [AnnouncementController::class, 'destroy'])->whereNumber('id')->name('announcements.destroy');

    // A trucker's own drivers and helpers. Permission: manage drivers; only the account's company.
    Route::get('/my-drivers', [MyDriverController::class, 'index'])->name('my-drivers.index');
    Route::post('/my-drivers', [MyDriverController::class, 'store'])->name('my-drivers.store');
    Route::put('/my-drivers/{id}', [MyDriverController::class, 'update'])->whereNumber('id')->name('my-drivers.update');
    Route::delete('/my-drivers/{id}', [MyDriverController::class, 'destroy'])->whereNumber('id')->name('my-drivers.destroy');

    // The driver pass of that company: its one login link and each driver's PIN. Permission: manage drivers.
    Route::post('/my-drivers/link', [DriverAccessController::class, 'storeLink'])->name('my-drivers.link.store');
    Route::delete('/my-drivers/link', [DriverAccessController::class, 'destroyLink'])->name('my-drivers.link.destroy');
    Route::post('/my-drivers/sign-out', [DriverAccessController::class, 'signOutAll'])->name('my-drivers.sign-out');
    Route::put('/my-drivers/{id}/pin', [DriverAccessController::class, 'setPin'])->whereNumber('id')->name('my-drivers.pin.update');
    Route::post('/my-drivers/pins/generate', [DriverAccessController::class, 'generateAll'])->name('my-drivers.pin.generate');
    Route::post('/my-drivers/{id}/pin/reveal', [DriverAccessController::class, 'revealPin'])->whereNumber('id')->name('my-drivers.pin.reveal');
    Route::delete('/my-drivers/{id}/pin', [DriverAccessController::class, 'turnOff'])->whereNumber('id')->name('my-drivers.pin.destroy');
    Route::post('/my-drivers/{id}/unlock', [DriverAccessController::class, 'unlock'])->whereNumber('id')->name('my-drivers.pin.unlock');

    // Weekly pay of our own drivers and helpers. Permission: view crew-pay.
    Route::get('/crew-pay', [CrewPayController::class, 'index'])->name('crew-pay.index');
    Route::get('/crew-pay/download', [CrewPayController::class, 'download'])->name('crew-pay.download');

    // Bills. The buttons of a bill are one route per step of App\Support\BillFlow.
    Route::get('/bills', [BillController::class, 'index'])->name('bills.index');
    Route::post('/bills/generate', [BillController::class, 'generate'])->name('bills.generate');
    Route::get('/bills/bos-export', [BillController::class, 'bosExport'])->name('bills.bos-export');
    Route::get('/bills/rfp', [BillController::class, 'rfp'])->name('bills.rfp');
    Route::post('/bills/rfp', [BillController::class, 'saveRfp'])->name('bills.rfp.store');
    Route::prefix('/bills/{id}')->whereNumber('id')->name('bills.')->group(function () {
        Route::get('/', [BillController::class, 'show'])->name('show');
        Route::get('/print', [BillController::class, 'printStatement'])->name('print');
        Route::get('/pdf', [BillController::class, 'pdf'])->name('pdf');
        Route::get('/excel', [BillController::class, 'excel'])->name('excel');
        Route::get('/invoice-file/{file?}', [BillController::class, 'invoice'])->whereNumber('file')->name('invoice-file');
        Route::get('/documents/{document}', [BillController::class, 'document'])->whereNumber('document')->name('documents.show');
        Route::post('/trips/{trip}/rate', [BillController::class, 'tripRate'])->whereNumber('trip')->name('trips.rate');
        Route::delete('/trips/{trip}', [BillController::class, 'removeTrip'])->whereNumber('trip')->name('trips.destroy');
        Route::post('/adjustment', [BillController::class, 'adjustment'])->name('adjustment');
        Route::post('/charges', [BillController::class, 'addCharge'])->name('charges.store');
        Route::delete('/charges/{charge}', [BillController::class, 'removeCharge'])->whereNumber('charge')->name('charges.destroy');

        foreach (array_keys(BillFlow::STEPS) as $step) {
            Route::post("/{$step}", [BillController::class, 'step'])->defaults('step', $step)->name($step);
        }
    });

    // Users
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    // Email people a link to sign up (no account or role is created).
    Route::post('/users/invite', [UserController::class, 'invite'])->middleware('throttle:6,1')->name('users.invite');
    // Pending invites (the list under the invite form). Resend has its own throttle counter.
    Route::get('/invitations', [InvitationController::class, 'index'])->name('invitations.index');
    Route::post('/invitations/{id}/resend', [InvitationController::class, 'resend'])
        ->whereNumber('id')->middleware('throttle:20,1,invite-resend')->name('invitations.resend');
    Route::delete('/invitations/{id}', [InvitationController::class, 'destroy'])
        ->whereNumber('id')->name('invitations.destroy');
    Route::get('/users/{id}/edit', [UserController::class, 'edit'])
        ->whereNumber('id')->name('users.edit');
    Route::put('/users/{id}', [UserController::class, 'update'])
        ->whereNumber('id')->name('users.update');
    Route::delete('/users/{id}', [UserController::class, 'destroy'])
        ->whereNumber('id')->name('users.destroy');
});

require __DIR__.'/auth.php';
