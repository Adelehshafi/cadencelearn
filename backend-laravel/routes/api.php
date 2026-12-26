<?php

use App\Http\Controllers\Api\AssistantController;
use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\ClassroomController;
use App\Http\Controllers\Api\CourseFileController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\SessionController;
use App\Http\Controllers\Api\WalletController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('session', [SessionController::class, 'store'])->middleware('throttle:login');

    // Called by other servers. Their signature is the login.
    Route::middleware('throttle:webhooks')->group(function (): void {
        Route::post('webhooks/payments', [WalletController::class, 'webhook'])->name('webhooks.payments');
        Route::post('webhooks/recording-ready', [ClassroomController::class, 'recordingReady'])->name('webhooks.recording-ready');
    });
    Route::get('payments/callback', [WalletController::class, 'callback'])->middleware('throttle:write')->name('payments.callback');

    Route::middleware(['auth:sanctum', 'throttle:read'])->group(function (): void {
        Route::delete('session', [SessionController::class, 'destroy']);

        Route::get('instructors/{instructor}/availability', [AvailabilityController::class, 'index']);
        Route::get('bookings', [BookingController::class, 'index']);
        Route::get('bookings/{booking}', [BookingController::class, 'show']);
        Route::get('bookings/{booking}/recording', [ClassroomController::class, 'recording']);
        Route::get('wallet', [WalletController::class, 'show']);
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::get('courses/{course}/files', [CourseFileController::class, 'index']);
        Route::get('files/{file}/progress', [CourseFileController::class, 'progress']);
        Route::get('files/{file}/download', [CourseFileController::class, 'download'])->middleware('signed')->name('files.download');

        Route::middleware('throttle:write')->group(function (): void {
            Route::post('availability', [AvailabilityController::class, 'store']);
            Route::delete('availability/{slot}', [AvailabilityController::class, 'destroy']);
            Route::post('bookings', [BookingController::class, 'store']);
            Route::patch('bookings/{booking}', [BookingController::class, 'reschedule']);
            Route::delete('bookings/{booking}', [BookingController::class, 'destroy']);
            Route::post('bookings/{booking}/join', [ClassroomController::class, 'join']);
            Route::post('wallet/top-ups', [WalletController::class, 'topUp']);
            Route::post('notifications/{notification}/retry', [NotificationController::class, 'retry']);
            Route::post('courses/{course}/files', [CourseFileController::class, 'begin']);
            Route::post('files/{file}/complete', [CourseFileController::class, 'complete']);
            Route::post('files/{file}/link', [CourseFileController::class, 'link']);
            Route::delete('files/{file}', [CourseFileController::class, 'destroy']);
            Route::get('lessons/{lesson}/summary', [AssistantController::class, 'summary']);
            Route::get('lessons/{lesson}/quiz', [AssistantController::class, 'quiz']);
            Route::post('courses/{course}/questions', [AssistantController::class, 'ask']);
        });

        Route::post('files/{file}/chunks/{index}', [CourseFileController::class, 'chunk'])->whereNumber('index')->middleware('throttle:chunks');
    });
});
