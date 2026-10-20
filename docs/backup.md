# Backup e ripristino

## Cosa c'è nel backup

Ogni archivio contiene:

- il database (`db-dumps/mysql-<nome del database>.sql.gz`): account, contenuti del sito, schede, registro attività;
- gli allegati delle schede (`storage/app/private`);
- le foto del sito (`public/media`).

Non contiene il file `.env` né il codice, che si riprende da GitHub. Le chiavi del `.env` vanno
conservate a parte: vedi sotto.

## Quando e per quanto tempo

Il cron (vedi [installazione.md](installazione.md)) fa il backup ogni notte alle 02:00 e alle 01:30
cancella quelli vecchi. Si tengono tutti i backup degli ultimi 7 giorni, poi uno al giorno per 30 giorni,
uno alla settimana per 8 settimane e uno al mese per 3 mesi: in tutto circa 6 mesi, ed è il tempo
indicato nell'informativa sulla privacy. Se lo spazio occupato supera 5 GB si cancellano prima i più vecchi.

Alle 08:00 un controllo verifica che l'ultimo backup abbia meno di 2 giorni. Se un backup fallisce o il
controllo non passa, parte un'email a `BACKUP_NOTIFICATION_EMAIL`.

Un backup si può fare anche a mano, per esempio prima di un aggiornamento: `php artisan backup:run`.

## Dove sono e come sono protetti

Gli archivi stanno nella cartella `BACKUP_LOCAL_PATH`, che deve essere fuori dalla cartella pubblica del
sito (`uc:controlla` lo verifica). Sono ZIP cifrati con AES-256 e la password `BACKUP_ARCHIVE_PASSWORD`:
chi li copia senza password non può aprirli.

## Le chiavi da tenere fuori dal server

Copia questi valori del `.env` in un gestore di password (per esempio Bitwarden o 1Password) della
palestra, non sullo stesso server e non per email:

- `BACKUP_ARCHIVE_PASSWORD`: senza, nessun backup si può aprire;
- `APP_KEY`: cifra sessioni, cookie e segreti della 2FA. Se va persa, dopo un ripristino ogni
  amministratore deve riattivare la 2FA con `php artisan uc:sblocca-admin`;
- i dati di accesso al database e al server di posta, per rimettere in piedi il sito più in fretta.

Se cambi `BACKUP_ARCHIVE_PASSWORD`, i backup già fatti restano cifrati con quella vecchia: tienila
finché non sono stati cancellati (circa 6 mesi).

## Copia fuori dal server (da configurare)

Oggi i backup restano sullo stesso server. Se il server si guasta o l'account dell'hosting viene
compromesso, si perdono anche i backup. Serve una seconda copia altrove; le strade possibili sono:

1. uno spazio S3 in Svizzera (per esempio Infomaniak Swiss Backup o Exoscale): si installa
   `league/flysystem-aws-s3-v3`, si aggiunge un disco `offsite` in `config/filesystems.php` e si mette
   `BACKUP_DISKS=backups,offsite` nel `.env`;
2. un server SFTP (anche un NAS): stesso procedimento con `league/flysystem-sftp-v3`;
3. il backup dell'hosting, se esiste, controllando ogni quanto lo fa e per quanto tempo lo tiene.

Gli archivi sono già cifrati, quindi possono stare anche su uno spazio esterno.

## Ripristino

1. Prendi l'archivio da `BACKUP_LOCAL_PATH/universe-calisthenics/` (il nome è data e ora, per esempio
   `2026-11-02-02-00-04.zip`) o dalla copia esterna.
2. Aprilo con la password `BACKUP_ARCHIVE_PASSWORD`: su Windows con 7-Zip, su macOS con Keka (Archive
   Utility di macOS non apre gli ZIP cifrati AES), su Linux con `7z x archivio.zip`.
3. Sul server metti il sito in manutenzione: `php artisan down`.
4. Importa il database:

   ```sh
   gunzip -c db-dumps/mysql-universe_calisthenics.sql.gz | mysql -u UTENTE -p NOME_DATABASE
   ```

5. Rimetti i file:

   ```sh
   rsync -a storage/app/private/ /percorso/universe-calisthenics/storage/app/private/
   rsync -a public/media/ /percorso/universe-calisthenics/public/media/
   ```

6. Controlla che nel `.env` ci sia la stessa `APP_KEY` di quando è stato fatto il backup.
7. `php artisan config:cache`, poi `php artisan up`, e prova ad accedere al pannello e all'area clienti.

Dopo la messa online conviene provare il ripristino almeno una volta su un database di prova.
