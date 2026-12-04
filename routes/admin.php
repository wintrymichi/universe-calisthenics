<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\ClientController;
use App\Http\Controllers\Admin\CollectionController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\KeepAliveController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\MembershipController;
use App\Http\Controllers\Admin\MembershipEntryReportController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\PreviewController;
use App\Http\Controllers\Admin\PublishController;
use App\Http\Controllers\Admin\SectionController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\WorkoutPlanController;
use App\Http\Controllers\Admin\WorkoutPlanFileController;
use Illuminate\Support\Facades\Route;

/*
| Pannello di gestione. Ogni rotta richiede: accesso, ruolo amministratore, password definitiva
| e 2FA attiva. I permessi si controllano qui, sul server, a ogni richiesta.
*/

Route::middleware(['auth', 'role:admin', 'password.changed', 'two-factor.required', 'no-store'])
    ->prefix('gestione')
    ->name('admin.')
    ->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::post('/sessione', KeepAliveController::class)->name('session.keep-alive');

        Route::post('/anteprima', [PreviewController::class, 'start'])->name('preview.start');
        Route::post('/anteprima/esci', [PreviewController::class, 'stop'])->name('preview.stop');

        // Pagine e sezioni
        Route::get('/pagine', [PageController::class, 'index'])->name('pages.index');
        Route::get('/pagine/nuova', [PageController::class, 'create'])->name('pages.create');
        Route::post('/pagine', [PageController::class, 'store'])->name('pages.store');
        Route::get('/pagine/{slug}', [PageController::class, 'edit'])->name('pages.edit');
        Route::put('/pagine/{slug}', [PageController::class, 'update'])->name('pages.update');
        Route::post('/pagine/{slug}/togli', [PageController::class, 'unpublish'])->name('pages.unpublish');
        Route::delete('/pagine/{slug}', [PageController::class, 'destroy'])
            ->middleware('password.confirm')
            ->name('pages.destroy');

        Route::post('/pagine/{slug}/sezioni', [SectionController::class, 'store'])->name('sections.store');
        Route::get('/pagine/{slug}/sezioni/{section}', [SectionController::class, 'edit'])->name('sections.edit');
        Route::put('/pagine/{slug}/sezioni/{section}', [SectionController::class, 'update'])
            ->middleware('throttle:uploads')
            ->name('sections.update');
        Route::post('/pagine/{slug}/sezioni/{section}/sposta', [SectionController::class, 'move'])->name('sections.move');
        Route::delete('/pagine/{slug}/sezioni/{section}', [SectionController::class, 'destroy'])->name('sections.destroy');

        // Elenchi: abbonamenti, orari, allenatori
        Route::get('/elenchi/{collection}', [CollectionController::class, 'index'])->name('collections.index');
        Route::put('/elenchi/{collection}', [CollectionController::class, 'updateDocument'])->name('collections.document');
        Route::get('/elenchi/{collection}/nuovo', [CollectionController::class, 'create'])->name('collections.create');
        Route::post('/elenchi/{collection}', [CollectionController::class, 'store'])
            ->middleware('throttle:uploads')
            ->name('collections.store');
        Route::get('/elenchi/{collection}/{item}', [CollectionController::class, 'edit'])->name('collections.edit');
        Route::put('/elenchi/{collection}/{item}', [CollectionController::class, 'update'])
            ->middleware('throttle:uploads')
            ->name('collections.update');
        Route::post('/elenchi/{collection}/{item}/sposta', [CollectionController::class, 'move'])->name('collections.move');
        Route::delete('/elenchi/{collection}/{item}', [CollectionController::class, 'destroy'])->name('collections.destroy');

        // Contatti e impostazioni
        Route::get('/contatti', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/contatti', [SettingsController::class, 'update'])->name('settings.update');

        // Pubblicazione e versioni, per qualsiasi contenuto
        Route::post('/contenuti/{entry}/pubblica', [PublishController::class, 'publish'])->name('content.publish');
        Route::post('/contenuti/{entry}/scarta', [PublishController::class, 'discard'])->name('content.discard');
        Route::get('/contenuti/{entry}/versioni', [PublishController::class, 'revisions'])->name('content.revisions');
        Route::post('/contenuti/{entry}/versioni/{revision}', [PublishController::class, 'restore'])
            ->scopeBindings()
            ->name('content.restore');

        // Immagini
        Route::get('/immagini', [MediaController::class, 'index'])->name('media.index');
        Route::post('/immagini', [MediaController::class, 'store'])
            ->middleware('throttle:uploads')
            ->name('media.store');
        Route::get('/immagini/elimina-tutte', [MediaController::class, 'confirmDestroyAll'])
            ->middleware('password.confirm')
            ->name('media.delete-all');
        Route::delete('/immagini', [MediaController::class, 'destroyAll'])
            ->middleware(['password.confirm', 'throttle:sensitive'])
            ->name('media.destroy-all');
        Route::get('/immagini/{media}', [MediaController::class, 'edit'])->name('media.edit');
        Route::put('/immagini/{media}', [MediaController::class, 'update'])->name('media.update');
        Route::post('/immagini/{media}/file', [MediaController::class, 'replace'])
            ->middleware('throttle:uploads')
            ->name('media.replace');
        Route::delete('/immagini/{media}', [MediaController::class, 'destroy'])->name('media.destroy');

        // Clienti
        Route::get('/clienti', [ClientController::class, 'index'])->name('clients.index');
        Route::get('/clienti/nuovo', [ClientController::class, 'create'])->name('clients.create');
        Route::post('/clienti', [ClientController::class, 'store'])
            ->middleware('throttle:sensitive')
            ->name('clients.store');
        Route::get('/clienti/{client}', [ClientController::class, 'show'])->name('clients.show');
        Route::get('/clienti/{client}/modifica', [ClientController::class, 'edit'])->name('clients.edit');
        Route::put('/clienti/{client}', [ClientController::class, 'update'])->name('clients.update');
        Route::post('/clienti/{client}/password', [ClientController::class, 'resetPassword'])
            ->middleware('throttle:sensitive')
            ->name('clients.password');
        Route::post('/clienti/{client}/link', [ClientController::class, 'sendResetLink'])
            ->middleware('throttle:sensitive')
            ->name('clients.link');
        Route::post('/clienti/{client}/stato', [ClientController::class, 'toggleActive'])->name('clients.status');
        Route::get('/clienti/{client}/esporta', [ClientController::class, 'export'])
            ->middleware('throttle:sensitive')
            ->name('clients.export');
        Route::get('/clienti/{client}/elimina', [ClientController::class, 'confirmDelete'])
            ->middleware('password.confirm')
            ->name('clients.delete');
        Route::delete('/clienti/{client}', [ClientController::class, 'destroy'])
            ->middleware(['password.confirm', 'throttle:sensitive'])
            ->name('clients.destroy');

        // Schede dei clienti
        Route::get('/clienti/{client}/schede/nuova', [WorkoutPlanController::class, 'create'])->name('plans.create');
        Route::post('/clienti/{client}/schede', [WorkoutPlanController::class, 'store'])
            ->middleware('throttle:uploads')
            ->name('plans.store');

        Route::scopeBindings()->group(function () {
            Route::get('/clienti/{client}/schede/{workoutPlan}', [WorkoutPlanController::class, 'edit'])->name('plans.edit');
            Route::put('/clienti/{client}/schede/{workoutPlan}', [WorkoutPlanController::class, 'update'])
                ->middleware('throttle:uploads')
                ->name('plans.update');
            Route::get('/clienti/{client}/schede/{workoutPlan}/anteprima', [WorkoutPlanController::class, 'preview'])->name('plans.preview');
            Route::post('/clienti/{client}/schede/{workoutPlan}/pubblica', [WorkoutPlanController::class, 'publish'])->name('plans.publish');
            Route::post('/clienti/{client}/schede/{workoutPlan}/scarta', [WorkoutPlanController::class, 'discard'])->name('plans.discard');
            Route::get('/clienti/{client}/schede/{workoutPlan}/versioni', [WorkoutPlanController::class, 'revisions'])->name('plans.revisions');
            Route::post('/clienti/{client}/schede/{workoutPlan}/versioni/{revision}', [WorkoutPlanController::class, 'restore'])->name('plans.restore');
            Route::delete('/clienti/{client}/schede/{workoutPlan}', [WorkoutPlanController::class, 'destroy'])->name('plans.destroy');
            Route::get('/clienti/{client}/schede/{workoutPlan}/allegati/{file}', [WorkoutPlanFileController::class, 'show'])->name('plans.files.show');
        });

        // Abbonamenti dei clienti e entrate
        Route::get('/entrate', [MembershipEntryReportController::class, 'index'])->name('entries.index');
        Route::get('/entrate/csv', [MembershipEntryReportController::class, 'csv'])->name('entries.csv');
        Route::get('/clienti/{client}/abbonamenti/nuovo', [MembershipController::class, 'create'])->name('memberships.create');
        Route::post('/clienti/{client}/abbonamenti', [MembershipController::class, 'store'])->name('memberships.store');

        Route::scopeBindings()->group(function () {
            Route::get('/clienti/{client}/abbonamenti/{membership}', [MembershipController::class, 'edit'])->name('memberships.edit');
            Route::put('/clienti/{client}/abbonamenti/{membership}', [MembershipController::class, 'update'])->name('memberships.update');
            Route::delete('/clienti/{client}/abbonamenti/{membership}', [MembershipController::class, 'destroy'])->name('memberships.destroy');
            Route::post('/clienti/{client}/abbonamenti/{membership}/entrate', [MembershipController::class, 'storeEntry'])->name('memberships.entries.store');
        });
        // Fuori da scopeBindings ({entry} è già il nome di un contenuto): la proprietà si verifica nel controller.
        Route::delete('/clienti/{client}/abbonamenti/{membership}/entrate/{membershipEntry}', [MembershipController::class, 'destroyEntry'])->name('memberships.entries.destroy');

        // Messaggi dal modulo di contatto del sito
        Route::get('/messaggi', [ContactMessageController::class, 'index'])->name('messages.index');
        Route::get('/messaggi/{message}', [ContactMessageController::class, 'show'])->name('messages.show');
        Route::post('/messaggi/{message}/da-leggere', [ContactMessageController::class, 'markUnread'])->name('messages.unread');
        Route::delete('/messaggi/{message}', [ContactMessageController::class, 'destroy'])->name('messages.destroy');

        // Amministratori
        Route::get('/amministratori', [AdminController::class, 'index'])->name('admins.index');
        Route::get('/amministratori/nuovo', [AdminController::class, 'create'])
            ->middleware('password.confirm')
            ->name('admins.create');
        Route::post('/amministratori', [AdminController::class, 'store'])
            ->middleware(['password.confirm', 'throttle:sensitive'])
            ->name('admins.store');
        Route::post('/amministratori/{admin}/stato', [AdminController::class, 'toggleActive'])
            ->middleware('password.confirm')
            ->name('admins.status');
        Route::post('/amministratori/{admin}/password', [AdminController::class, 'resetPassword'])
            ->middleware(['password.confirm', 'throttle:sensitive'])
            ->name('admins.password');
        Route::post('/amministratori/{admin}/2fa', [AdminController::class, 'resetTwoFactor'])
            ->middleware(['password.confirm', 'throttle:sensitive'])
            ->name('admins.two-factor');

        // Registro delle attività
        Route::get('/registro', AuditLogController::class)->name('audit.index');
    });
