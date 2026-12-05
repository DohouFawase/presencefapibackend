<?php

use App\Http\Controllers\V1\AccountController;
use App\Http\Controllers\V1\Auth\AuthController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-reset-request')->name('password.request');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset-request')->name('password.reset');

// Lien cliqué depuis l'e-mail de vérification — signé, pas besoin d'être authentifié
Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->middleware('signed')
    ->name('verification.verify');

Route::middleware(['auth:api', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/refresh', [AuthController::class, 'refresh']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::patch('/v1/account/password', [AccountController::class, 'updatePassword']);
    Route::patch('/v1/account/profile', [AccountController::class, 'updateProfile']);
    Route::post('/v1/account/profile', [AccountController::class, 'updateProfile']);
    Route::get('/v1/account/notification-preferences', [AccountController::class, 'notificationPreferences']);
    Route::put('/v1/account/notification-preferences', [AccountController::class, 'updateNotificationPreferences']);

    // Renvoyer l'email de vérification
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])
        ->middleware('throttle:6,1')
        ->name('verification.send');
});
