<?php

use App\Http\Controllers\Api\AppVersionController;
use App\Http\Controllers\Api\Mobile\AuthController;
use App\Http\Controllers\Api\Mobile\HomeController;
use App\Http\Controllers\Api\Mobile\NotificationController;
use App\Http\Controllers\Api\Mobile\PersonnelRequestController;
use App\Http\Controllers\Api\Mobile\TechnicianController;
use App\Http\Controllers\Api\Mobile\TicketController;
use Illuminate\Support\Facades\Route;

// Public endpoints for the Android app's update check (no login).
Route::prefix('app')->name('api.app.')->middleware('throttle:60,1')->group(function () {
    Route::get('version', [AppVersionController::class, 'show'])->name('version');
    Route::get('download/{versionCode}', [AppVersionController::class, 'download'])
        ->whereNumber('versionCode')
        ->name('download');
});

// The Android app (office staff + IT). Bearer-token auth via Sanctum.
Route::prefix('mobile')->name('api.mobile.')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:20,1')->name('login');

    Route::middleware(['auth:sanctum', 'throttle:240,1'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('me', [AuthController::class, 'me'])->name('me');
        // Real-time alerts: authorise the app's private WebSocket channel with its bearer token.
        Route::post('broadcasting/auth', fn (\Illuminate\Http\Request $request) => \Illuminate\Support\Facades\Broadcast::auth($request))
            ->name('broadcasting.auth');
        Route::get('meta', [AuthController::class, 'meta'])->name('meta');
        Route::get('home', HomeController::class)->name('home');

        Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
        Route::post('tickets', [TicketController::class, 'store'])->name('tickets.store');
        Route::get('tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
        Route::get('tickets/{ticket}/attachments/{attachment}', [TicketController::class, 'attachment'])->name('tickets.attachment');
        Route::post('tickets/{ticket}/comments', [TicketController::class, 'comment'])->name('tickets.comment');
        Route::post('tickets/{ticket}/status', [TicketController::class, 'status'])->name('tickets.status');
        Route::post('tickets/{ticket}/item-arrived', [TicketController::class, 'itemArrived'])->name('tickets.item-arrived');
        Route::post('tickets/{ticket}/cancel', [TicketController::class, 'cancel'])->name('tickets.cancel');
        Route::post('tickets/{ticket}/backjob', [TicketController::class, 'backjob'])->name('tickets.backjob');
        Route::post('tickets/{ticket}/accept', [TicketController::class, 'accept'])->name('tickets.accept');
        Route::post('tickets/{ticket}/release', [TicketController::class, 'release'])->name('tickets.release');

        Route::get('tech/jobs', [TechnicianController::class, 'jobs'])->name('tech.jobs');

        Route::get('personnel-requests', [PersonnelRequestController::class, 'index'])->name('personnel.index');
        Route::get('personnel-requests/options', [PersonnelRequestController::class, 'options'])->name('personnel.options');
        Route::post('personnel-requests', [PersonnelRequestController::class, 'store'])->name('personnel.store');
        Route::get('personnel-requests/{personnelRequest}', [PersonnelRequestController::class, 'show'])->name('personnel.show');
        Route::get('personnel-requests/{personnelRequest}/memo', [PersonnelRequestController::class, 'memo'])->name('personnel.memo');
        foreach (['approve', 'decline', 'assign', 'complete', 'cancel', 'comment'] as $action) {
            Route::post("personnel-requests/{personnelRequest}/{$action}", [PersonnelRequestController::class, $action])
                ->name("personnel.{$action}");
        }

        Route::get('notifications',[NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('notifications/{id}/read', [NotificationController::class, 'read'])->name('notifications.read');
    });
});
