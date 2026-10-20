<?php

/*
 * Backup del database e dei file caricati (spatie/laravel-backup). Il codice non serve:
 * è nel repository. Comandi pianificati in routes/console.php, guida in docs/backup.md.
 *
 * Le schede, le foto e i dati dei clienti sono dati personali: l'archivio è cifrato
 * (AES-256) con BACKUP_ARCHIVE_PASSWORD e le copie vecchie si cancellano da sole.
 */

$notifyTo = env('BACKUP_NOTIFICATION_EMAIL');
$channels = $notifyTo ? ['mail'] : [];

return [

    'backup' => [
        'name' => 'universe-calisthenics',

        'source' => [
            'files' => [
                'include' => [
                    storage_path('app/private'),
                    public_path('media'),
                ],
                'exclude' => [],
                'follow_links' => false,
                'ignore_unreadable_directories' => false,
                'relative_path' => base_path(),
            ],

            'databases' => [
                env('DB_CONNECTION', 'mysql'),
            ],
        ],

        'database_dump_compressor' => Spatie\DbDumper\Compressors\GzipCompressor::class,
        'database_dump_file_timestamp_format' => null,
        'database_dump_filename_base' => 'database',
        'database_dump_file_extension' => '',

        'destination' => [
            'compression_method' => ZipArchive::CM_DEFAULT,
            'compression_level' => 9,
            'filename_prefix' => '',

            // Dischi definiti in config/filesystems.php. Per una copia fuori dal server
            // aggiungi un disco remoto e mettilo qui (vedi docs/backup.md).
            'disks' => array_values(array_filter(explode(',', (string) env('BACKUP_DISKS', 'backups')))),

            'continue_on_failure' => false,
        ],

        'temporary_directory' => storage_path('app/backup-temp'),

        'password' => env('BACKUP_ARCHIVE_PASSWORD'),
        'encryption' => 'default',

        'tries' => 1,
        'retry_delay' => 0,
    ],

    // Arriva un'email solo quando qualcosa non va.
    'notifications' => [
        'notifications' => [
            Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification::class => $channels,
            Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification::class => $channels,
            Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification::class => $channels,
            Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification::class => [],
            Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification::class => [],
            Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification::class => [],
        ],

        'notifiable' => Spatie\Backup\Notifications\Notifiable::class,

        // Indirizzi segnaposto solo per superare la validazione del pacchetto quando le email
        // sono spente o il mittente manca (uc:controlla segnala comunque MAIL_FROM_ADDRESS vuoto).
        'mail' => [
            'to' => $notifyTo ?: 'backup@example.invalid',
            'from' => [
                'address' => env('MAIL_FROM_ADDRESS') ?: 'backup@example.invalid',
                'name' => env('MAIL_FROM_NAME', 'Universe Calisthenics'),
            ],
        ],

        'slack' => ['webhook_url' => '', 'channel' => null, 'username' => null, 'icon' => null],
        'discord' => ['webhook_url' => '', 'username' => '', 'avatar_url' => ''],
    ],

    // Un backup più vecchio di due giorni, o troppo grande, fa partire l'avviso.
    'monitor_backups' => [
        [
            'name' => 'universe-calisthenics',
            'disks' => array_values(array_filter(explode(',', (string) env('BACKUP_DISKS', 'backups')))),
            'health_checks' => [
                Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays::class => 2,
                Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes::class => 5000,
            ],
        ],
    ],

    // Conservazione: tutti i backup per 7 giorni, poi uno al giorno per 30 giorni,
    // uno alla settimana per 8 settimane e uno al mese per 3 mesi. Niente oltre: i dati di un
    // cliente cancellato spariscono anche dai backup entro circa 6 mesi (come dice l'informativa).
    'cleanup' => [
        'strategy' => Spatie\Backup\Tasks\Cleanup\Strategies\DefaultStrategy::class,

        'default_strategy' => [
            'keep_all_backups_for_days' => 7,
            'keep_daily_backups_for_days' => 30,
            'keep_weekly_backups_for_weeks' => 8,
            'keep_monthly_backups_for_months' => 3,
            'keep_yearly_backups_for_years' => 0,
            'delete_oldest_backups_when_using_more_megabytes_than' => 5000,
        ],

        'tries' => 1,
        'retry_delay' => 0,
    ],

];
