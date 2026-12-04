<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Operazioni automatiche. Sul server serve una riga nel cron che ogni minuto lanci:
 *   php artisan schedule:run
 * (vedi docs/installazione.md).
 */

// Segnale che il cron gira: uc:controlla e scripts/hosting/pubblica.sh guardano l'ora di questo file.
// Anche con il sito chiuso per manutenzione, che altrimenti ferma le operazioni automatiche.
Schedule::call(fn () => touch(storage_path('framework/schedule-ultimo-giro')))
    ->name('uc:segnale-cron')->everyFiveMinutes()->evenInMaintenanceMode();

// Backup cifrato di database, allegati e foto, poi pulizia delle copie vecchie (config/backup.php).
// Anche con il sito chiuso per manutenzione: prima dell'apertura si caricano foto e testi.
Schedule::command('backup:clean')->dailyAt('01:30')->onOneServer()->evenInMaintenanceMode();
Schedule::command('backup:run')->dailyAt('02:00')->onOneServer()->evenInMaintenanceMode();
Schedule::command('backup:monitor')->dailyAt('08:00');

// Link per la password scaduti, voci del registro e messaggi del sito oltre il periodo di conservazione.
Schedule::command('auth:clear-resets')->hourly();
Schedule::command('uc:pulisci-registro')->dailyAt('03:00');
Schedule::command('uc:pulisci-messaggi')->dailyAt('03:05');

// Email in coda (link per la password, avvisi dei messaggi dal sito), dove PHP non può chiudere prima la
// risposta (mod_php, php-cgi: vedi App\Support\EarlyResponse). Un invio rimasto bloccato contiene
// l'indirizzo e si cancella dopo un giorno.
Schedule::command('queue:work database --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping(5);
Schedule::command('queue:prune-failed --hours=24')->dailyAt('03:15');
