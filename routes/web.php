<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

// The public landing page.
Route::get('/', WelcomeController::class)->name('welcome');

// The help and support page: public (visitors who cannot sign in need it too); its text and
// contact details are settings.
Route::get('/support', SupportController::class)->name('support');

// The legal pages: public (the sign in / sign up pages link to them); their text is a setting.
Route::get('/privacy-policy', [LegalPageController::class, 'show'])->defaults('page', 'privacy-policy')->name('privacy-policy');
Route::get('/terms-of-service', [LegalPageController::class, 'show'])->defaults('page', 'terms-of-service')->name('terms-of-service');

Route::get('/dashboard', DashboardController::class)
    ->middleware(['auth', 'profile.complete', 'verified'])->name('dashboard');

// `profile.complete`: a user who signed up with Google is held on /complete-profile first.
Route::middleware(['auth', 'profile.complete'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    // The Profile card's "synced with Google Chat" indicator: one Google lookup, asked after the page loads.
    Route::get('/profile/google-chat/status', [ProfileController::class, 'googleChatStatus'])
        ->middleware('throttle:20,1')->name('profile.google-chat.status');

    // The signed-in user's own notifications. No permission (like the profile): every
    // query is scoped to the user. The feed is what the bell polls.
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/feed', [NotificationController::class, 'feed'])->name('notifications.feed');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{id}/open', [NotificationController::class, 'open'])
        ->whereNumber('id')->name('notifications.open');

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
