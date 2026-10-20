<?php

use App\Http\Controllers\Account\PasswordController;
use App\Http\Controllers\Account\TwoFactorController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\ConfirmablePasswordController;
use Laravel\Fortify\Http\Controllers\NewPasswordController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;

/*
| Accesso, uscita, reset della password e 2FA. I controller sono quelli di Laravel Fortify,
| con indirizzi in italiano, tranne la richiesta del link per la password (Auth\PasswordResetLinkController).
| Non esiste una pagina di registrazione: gli account li crea la palestra.
*/

Route::middleware(['guest', 'no-store'])->group(function () {
    Route::get('/accedi', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/accedi', [AuthenticatedSessionController::class, 'store'])
        ->middleware(['throttle:login', 'no-remember'])
        ->name('login.store');

    Route::get('/accedi/codice', [TwoFactorAuthenticatedSessionController::class, 'create'])->name('two-factor.login');
    Route::post('/accedi/codice', [TwoFactorAuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:two-factor')
        ->name('two-factor.login.store');

    Route::get('/password/dimenticata', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/password/dimenticata', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:password-reset')
        ->name('password.email');

    Route::get('/password/reimposta/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/password/reimposta', [NewPasswordController::class, 'store'])
        ->middleware('throttle:password-reset')
        ->name('password.update');
});

Route::post('/esci', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'no-store'])->prefix('account')->group(function () {
    // Cambio password: obbligatorio al primo accesso con la password temporanea.
    Route::get('/password', [PasswordController::class, 'edit'])->name('password.change');
    Route::put('/password', [PasswordController::class, 'update'])
        ->middleware('throttle:sensitive')
        ->name('password.change.update');

    Route::get('/conferma-password', [ConfirmablePasswordController::class, 'show'])->name('password.confirm');
    Route::post('/conferma-password', [ConfirmablePasswordController::class, 'store'])
        ->middleware('throttle:sensitive')
        ->name('password.confirm.store');

    // 2FA: obbligatoria per gli amministratori.
    Route::middleware(['role:admin', 'password.changed'])->group(function () {
        Route::get('/2fa', [TwoFactorController::class, 'show'])->name('two-factor.setup');
        Route::post('/2fa', [TwoFactorController::class, 'enable'])
            ->middleware('throttle:sensitive')
            ->name('two-factor.enable');
        Route::post('/2fa/conferma', [TwoFactorController::class, 'confirm'])
            ->middleware('throttle:sensitive')
            ->name('two-factor.confirm');
        Route::post('/2fa/codici', [TwoFactorController::class, 'regenerateRecoveryCodes'])
            ->middleware(['password.confirm', 'throttle:sensitive'])
            ->name('two-factor.recovery-codes');
    });
});
