<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\MfaController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\Property\PropertyPortalGuestLoginController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:10,1');

    Route::get('property/tenant/login', [PropertyPortalGuestLoginController::class, 'createTenant'])
        ->name('property.tenant.login');
    Route::post('property/tenant/login', [PropertyPortalGuestLoginController::class, 'storeTenant'])->middleware('throttle:10,1')
        ->name('property.tenant.login.store');
    Route::get('property/landlord/login', [PropertyPortalGuestLoginController::class, 'createLandlord'])
        ->name('property.landlord.login');
    Route::post('property/landlord/login', [PropertyPortalGuestLoginController::class, 'storeLandlord'])->middleware('throttle:10,1')
        ->name('property.landlord.login.store');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:5,1')
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:5,1')
        ->name('password.store');
});

Route::get('mfa/challenge', [MfaController::class, 'challenge'])->middleware('throttle:30,1')->name('security.mfa.challenge');
Route::post('mfa/challenge', [MfaController::class, 'verifyChallenge'])->middleware('throttle:5,1')->name('security.mfa.challenge.verify');

Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::get('security/mfa/setup', [MfaController::class, 'setup'])->name('security.mfa.setup');
    Route::post('security/mfa/enable', [MfaController::class, 'enable'])->middleware('throttle:5,1')->name('security.mfa.enable');
    Route::get('security/mfa/reauthenticate', [MfaController::class, 'reauthenticate'])->name('security.mfa.reauthenticate');
    Route::post('security/mfa/reauthenticate', [MfaController::class, 'verifyReauthentication'])->middleware('throttle:5,1')->name('security.mfa.reauthenticate.verify');
    Route::get('security/mfa/recovery-codes', [MfaController::class, 'recovery'])->name('security.mfa.recovery');
    Route::post('security/mfa/finish-setup', [MfaController::class, 'finishSetup'])->name('security.mfa.finish-setup');
    Route::post('security/mfa/recovery-codes', [MfaController::class, 'regenerateRecovery'])->middleware('throttle:5,1')->name('security.mfa.recovery.regenerate');
    Route::delete('security/mfa', [MfaController::class, 'disable'])->middleware('throttle:5,1')->name('security.mfa.disable');

    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])->middleware('throttle:5,1');

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
