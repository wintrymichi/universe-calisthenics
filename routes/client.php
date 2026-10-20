<?php

use App\Http\Controllers\Client\DataExportController;
use App\Http\Controllers\Client\WorkoutPlanController;
use Illuminate\Support\Facades\Route;

/*
| Area clienti: ogni cliente vede solo le proprie schede pubblicate. La proprietà si verifica
| nei controller cercando la scheda tra quelle dell'utente collegato, mai per ID libero.
*/

Route::middleware(['auth', 'role:client', 'password.changed', 'no-store'])
    ->prefix('area-clienti')
    ->name('client.')
    ->group(function () {
        Route::get('/', [WorkoutPlanController::class, 'index'])->name('plans.index');
        Route::get('/schede/{plan}', [WorkoutPlanController::class, 'show'])->name('plans.show');
        Route::get('/schede/{plan}/allegati/{file}', [WorkoutPlanController::class, 'download'])->name('plans.files.show');
        Route::get('/i-miei-dati', DataExportController::class)
            ->middleware('throttle:sensitive')
            ->name('export');
    });
