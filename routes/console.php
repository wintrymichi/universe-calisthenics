<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Operazioni automatiche. Sul server serve una riga nel cron che ogni minuto lanci:
 *   php artisan schedule:run
 * (vedi docs/installazione.md).
 */

// Backup cifrato di database, allegati e foto, poi pulizia delle copie vecchie (config/backup.php).
Schedule::command('backup:clean')->dailyAt('01:30')->onOneServer();
Schedule::command('backup:run')->dailyAt('02:00')->onOneServer();
Schedule::command('backup:monitor')->dailyAt('08:00');

// Link per la password scaduti e voci del registro oltre il periodo di conservazione.
Schedule::command('auth:clear-resets')->hourly();
Schedule::command('uc:pulisci-registro')->dailyAt('03:00');

// Email per la password in coda, dove PHP non può chiudere prima la risposta (mod_php, php-cgi: vedi
// App\Support\EarlyResponse). Un invio rimasto bloccato contiene l'indirizzo e si cancella dopo un giorno.
Schedule::command('queue:work database --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping(5);
Schedule::command('queue:prune-failed --hours=24')->dailyAt('03:15');
