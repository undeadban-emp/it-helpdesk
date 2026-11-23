<?php

use App\Http\Controllers\Admin\AppReleaseController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PersonnelRequestActionController;
use App\Http\Controllers\PersonnelRequestController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TechnicianController;
use App\Http\Controllers\TicketBoardController;
use App\Http\Controllers\TicketActionController;
use App\Http\Controllers\TicketAssignmentController;
use App\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('notifications/feed', [NotificationController::class, 'feed'])->name('notifications.feed');
    Route::get('notifications/{id}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');

    Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('tickets/create', [TicketController::class, 'create'])->name('tickets.create');
    Route::post('tickets', [TicketController::class, 'store'])->name('tickets.store');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
    Route::get('tickets/{ticket}/attachments/{attachment}', [TicketController::class, 'attachment'])
        ->name('tickets.attachments.show');

    Route::post('tickets/{ticket}/comments', [TicketActionController::class, 'comment'])->name('tickets.comment');
    Route::patch('tickets/{ticket}/status', [TicketActionController::class, 'status'])->name('tickets.status');
    Route::post('tickets/{ticket}/item-arrived', [TicketActionController::class, 'itemArrived'])->name('tickets.item-arrived');
    Route::post('tickets/{ticket}/cancel', [TicketActionController::class, 'cancel'])->name('tickets.cancel');
    Route::post('tickets/{ticket}/backjob', [TicketActionController::class, 'backjob'])->name('tickets.backjob');

    // Phase 3 — assignment
    Route::post('tickets/{ticket}/accept', [TicketAssignmentController::class, 'accept'])->name('tickets.accept');
    Route::post('tickets/{ticket}/release', [TicketAssignmentController::class, 'release'])->name('tickets.release');
    Route::post('tickets/{ticket}/assign', [TicketAssignmentController::class, 'assign'])->name('tickets.assign');

    // Personnel requests (IT assistance for seminars, meetings, trainings...)
    Route::get('personnel-requests/calendar', [PersonnelRequestController::class, 'calendar'])
        ->middleware('can:staff')->name('personnel-requests.calendar');
    Route::get('personnel-requests', [PersonnelRequestController::class, 'index'])->name('personnel-requests.index');
    Route::get('personnel-requests/create', [PersonnelRequestController::class, 'create'])->name('personnel-requests.create');
    Route::post('personnel-requests', [PersonnelRequestController::class, 'store'])->name('personnel-requests.store');
    Route::get('personnel-requests/{personnelRequest}', [PersonnelRequestController::class, 'show'])->name('personnel-requests.show');
    Route::get('personnel-requests/{personnelRequest}/memo', [PersonnelRequestController::class, 'memo'])->name('personnel-requests.memo');
    foreach (['approve', 'decline', 'assign', 'complete', 'cancel', 'comment'] as $action) {
        Route::post("personnel-requests/{personnelRequest}/{$action}", [PersonnelRequestActionController::class, $action])
            ->name("personnel-requests.{$action}");
    }

    // My Jobs: technicians only (admins/dispatchers assign work from the Ticket Board).
    Route::middleware('can:technician')->prefix('tech')->name('tech.')->group(function () {
        Route::get('jobs', [TechnicianController::class, 'jobs'])->name('jobs');
    });

    Route::middleware('can:staff')->group(function () {
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');
    });

    Route::get('dispatch/board', TicketBoardController::class)->middleware('can:dispatch')->name('dispatch.board');
    Route::redirect('dispatch/map', '/dispatch/board');

    Route::middleware('can:manage-users')->prefix('admin')->name('admin.')->group(function () {
        Route::resource('users', UserController::class)->except('show');

        // Ticket categories, stored in the Accomplishment database (ITU-SERVER). Never deleted.
        Route::resource('categories', CategoryController::class)->only(['index', 'create', 'store', 'edit', 'update']);
        Route::patch('categories/{category}/show', [CategoryController::class, 'showIn'])->name('categories.show-in');

        // Read-only audit trail.
        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');


        Route::resource('app-releases', AppReleaseController::class)->only(['index', 'store', 'destroy']);
        Route::get('app-releases/{appRelease}/download', [AppReleaseController::class, 'download'])
            ->name('app-releases.download');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
