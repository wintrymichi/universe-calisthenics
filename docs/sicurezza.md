# Sicurezza: cosa è stato fatto e come

Verifica punto per punto della lista dei requisiti. Per ogni punto: cosa fa il sito, dove si trova nel
codice e quale test lo controlla (`php artisan test`). In fondo, le eccezioni e quello che resta da fare
sul server.

## Autenticazione

| Requisito | Come è fatto |
| --- | --- |
| Hash robusto, mai in chiaro né nei log | Argon2id (64 MB, 4 iterazioni; `config/hashing.php`, `.env`). Le password non finiscono mai nei log, nel registro attività o nella sessione dopo un errore (`bootstrap/app.php`, `dontFlash`). Test: `AuthenticationTest`, `ClientManagementTest`. |
| Policy minima | Almeno 12 caratteri, al massimo 128; in produzione si rifiutano le password comparse in violazioni note, inviando al servizio solo i primi 5 caratteri dell'hash SHA-1 (`app/Support/PasswordRules.php`). Test: `PasswordTest`. |
| Limite ai tentativi per IP e per account | Per account e IP: 5 al minuto. Per account da qualunque IP: 10 ogni 15 minuti. Per IP su qualunque account: 60 all'ora. Il browser in cui l'account ha già fatto un accesso completo riceve un cookie «dispositivo» e ha un limite suo (5 al minuto, 20 all'ora): così chi prova password a caso su un'email non blocca il titolare dal suo solito browser (`app/Support/LoginThrottle.php`). Anche i codici 2FA e le richieste di reset hanno un limite. I blocchi finiscono nel registro attività. Vale solo l'email identica a quella registrata: MySQL e MariaDB troverebbero l'account anche con una variante accentata o con caratteri larghi (michéle@ per michele@), che così avrebbe un limite suo; una variante non apre l'account e non riceve il link (`User::findByEmail`). Test: `AuthenticationTest`, `TwoFactorTest`, `PasswordTest`, anche su MariaDB. |
| 2FA (TOTP) obbligatoria per gli amministratori | Laravel Fortify con conferma del primo codice e 8 codici di recupero monouso. Un amministratore senza 2FA attiva può solo attivarla: il resto del pannello è bloccato (`EnsureTwoFactorIsConfirmed`). Il segreto è cifrato nel database. Se un amministratore perde il telefono, un altro amministratore azzera 2FA e password dal pannello, oppure si usa `php artisan uc:sblocca-admin` sul server. Test: `TwoFactorTest`, `AdminManagementTest`, `ConsoleCommandsTest`. |
| Password temporanea da cambiare al primo accesso | Generata a caso per ogni account (16 caratteri, mai uguale tra due account), mostrata una sola volta a chi crea l'account, valida 7 giorni. Finché non viene cambiata si apre solo la pagina per cambiarla (`EnsurePasswordIsChanged`). Test: `PasswordTest`, `ClientManagementTest`. |
| Reset con link monouso e scadenza breve | Token monouso salvato come hash, valido 30 minuti, senza l'email nell'indirizzo. La risposta è la stessa e arriva nello stesso tempo che l'email sia registrata o no: il link si prepara e si spedisce dopo aver risposto, oppure dalla coda nel database dove PHP non può chiudere prima la risposta (`app/Http/Controllers/Auth/PasswordResetLinkController.php`, `app/Support/EarlyResponse.php`). In entrambi i casi la richiesta fa lo stesso lavoro per ogni indirizzo. Gli account disattivati non ricevono email. Dopo il reset le altre sessioni si chiudono. Test: `PasswordTest`. |

## Sessioni

| Requisito | Come è fatto |
| --- | --- |
| Cookie HttpOnly, Secure, SameSite=Strict | `config/session.php`; il contenuto della sessione è anche cifrato (`SESSION_ENCRYPT`). Non c'è il cookie `XSRF-TOKEN` (`VerifyCsrfToken`). Chi visita il sito pubblico senza accedere non riceve nessun cookie e non lascia una sessione nel database (`app/Http/Middleware/StartSession.php`). Test: `HttpSecurityTest`. |
| Scadenza per inattività | Amministratori: 30 minuti senza richieste (`IdleTimeout`, `SESSION_ADMIN_IDLE_MINUTES`). Mentre si scrive in un modulo il pannello avvisa il server al massimo ogni 5 minuti, così una modifica lunga non va persa; dopo 25 minuti senza attività compare un avviso. Clienti: 120 minuti (`SESSION_LIFETIME`). «Ricordami» è disattivato. Test: `ClientManagementTest`, `AuthenticationTest`. |
| Nuovo ID di sessione al login | Fortify rigenera l'ID dopo la password e dopo il codice 2FA. Test: `AuthenticationTest`. |
| Logout che invalida la sessione sul server | Solo con POST e token CSRF; la sessione viene cancellata dal database. Disattivare un account o cambiargli la password chiude subito le sue sessioni. Test: `AuthenticationTest`, `ClientManagementTest`, `AdminManagementTest`. |

## Autorizzazione

| Requisito | Come è fatto |
| --- | --- |
| Permessi controllati sul server a ogni richiesta | Ogni rotta del pannello passa da `auth` e `role:admin`, ogni rotta dell'area clienti da `auth` e `role:client` (`routes/admin.php`, `routes/client.php`, `EnsureRole`). Le azioni delicate chiedono di nuovo la password. Test: `AuthorizationTest` prova da cliente ogni rotta del pannello. |
| Niente IDOR | Il cliente cerca le schede solo tra le proprie pubblicate (`Client/WorkoutPlanController`): l'ID di un'altra scheda dà 404. Il PDF si apre solo se è quello della versione pubblicata di quella scheda. Nel pannello `{client}` è sempre un cliente, `{admin}` sempre un amministratore e la scheda deve appartenere al cliente dell'indirizzo. Test: `AuthorizationTest`. |
| Minimo privilegio, negazione di default | Senza ruolo giusto la risposta è 403; le bozze non sono mai visibili ai clienti; un amministratore non vede l'area clienti. Test: `AuthorizationTest`. |

## Input e contenuti

| Requisito | Come è fatto |
| --- | --- |
| Validazione sul server di tutti gli input | Ogni campo del pannello ha la sua regola, generata dalla stessa definizione del modulo (`app/Content/Field.php`, `FormSchema.php`): lunghezze, numeri, date, email, scelte ammesse. I link accettano solo `https`, `http`, `mailto`, `tel` e indirizzi interni (`app/Rules/SafeUrl.php`). Test: `ContentTest`, `SafeOutputTest`. |
| Query parametrizzate | Solo Eloquent e query builder con parametri; l'unica espressione SQL scritta a mano (la ricerca dei clienti) usa i parametri. |
| HTML dell'editor sanitizzato | symfony/html-sanitizer con elenco chiuso di tag (paragrafi, titoletti, grassetto, corsivo, elenchi, citazioni, link sicuri), sia al salvataggio sia alla visualizzazione (`app/Support/HtmlSanitizer.php`). Il testo semplice viene sempre fatto passare per l'escape. La CSP vieta gli script inline. Test: `ContentTest`, `SafeOutputTest`. |
| CSRF su ogni azione che modifica dati | Token su ogni modulo e ogni POST, PUT e DELETE; logout solo in POST; cookie SameSite=Strict. Con Laravel 13 (`PreventRequestForgery`) passa senza token anche una richiesta che il browser dichiara dallo stesso sito (`Sec-Fetch-Site: same-origin`, che un altro sito non può impostare). Test: `HttpSecurityTest`. Unica eccezione, il modulo di contatto del sito pubblico: chi lo usa non ha sessione né cookie, quindi un invio da un altro sito non può agire a nome di nessuno; si rifiutano comunque gli invii che il browser segnala come arrivati da un altro sito (`Sec-Fetch-Site`, `Origin`). |
| Spam dal modulo di contatto | Campo trappola nascosto, ora di apertura del modulo cifrata con la chiave del sito (`app/Support/FormTimer.php`: niente invii senza aver aperto la pagina o entro 3 secondi), limite per IP (3 l'ora, 10 al giorno) e per tutto il sito (200 al giorno), validazione sul server di ogni campo. Il testo dei messaggi si mostra sempre con l'escape e l'email di avviso è solo testo. Test: `ContactFormTest`. |

## Upload

| Requisito | Come è fatto |
| --- | --- |
| Whitelist di tipi e dimensioni | Foto del sito: JPG, PNG, WebP fino a 15 MB e 30 megapixel. Schede: un solo PDF per versione, fino a 15 MB (al massimo 60 PDF salvati per scheda, contando le versioni precedenti). |
| Controllo del contenuto reale | Firma del file e tipo letto dal server, non dall'estensione. Le foto vengono decodificate e ricodificate (spariscono EXIF e posizione GPS); i PDF delle schede devono iniziare con `%PDF-`, finire con `%%EOF` ed essere riconosciuti come PDF dal server (`ImageProcessor`, `PlanFileStorage`). Test: `UploadTest`. |
| Nomi decisi dal server | ID casuale; il nome originale serve solo da etichetta. |
| Fuori dalla web root, scaricabili solo da chi ne ha diritto | I PDF delle schede sono in `storage/app/private` e si leggono solo dai controller: il cliente proprietario (solo quello pubblicato) o un amministratore. Si accettano solo PDF veri (estensione, firma, tipo MIME, fine del file), senza JavaScript, azioni Launch o file incorporati. Quest'ultimo controllo cerca i nomi scritti in chiaro: un PDF con nomi in esadecimale o dentro oggetti compressi lo supera, quindi è una difesa in più, non una garanzia (a caricare sono solo gli allenatori, il visualizzatore non esegue script e il download è un attachment). PDF.js non decodifica le immagini JPEG 2000 (servirebbe WebAssembly nella CSP): in quel raro caso la foto resta vuota nella pagina e il cliente usa «Scarica il PDF». La risposta ha sempre `Content-Disposition: attachment`, `nosniff` e una CSP `sandbox`: il visualizzatore nella pagina (PDF.js, eval disattivato) la legge con fetch, il browser non la apre mai come documento. Le foto del sito sono pubbliche per natura e stanno in `public/media`, dove il server rifiuta qualunque file che non sia una foto WebP generata dal sito. Test: `AuthorizationTest`, `UploadTest`. |

## Trasporto e header

| Requisito | Come è fatto |
| --- | --- |
| Solo HTTPS con HSTS | Redirect a HTTPS in `public/.htaccess` (o nella configurazione nginx di [installazione.md](installazione.md)); HSTS di un anno con sottodomini in produzione. Per le prove in rete locale `ALLOW_HTTP_LAN=true` fa funzionare il sito in HTTP, ma con `APP_ENV=production` non ha effetto e `uc:controlla` lo segnala da correggere (`app/Support/HttpLan.php`, [installazione-automatica.md](installazione-automatica.md)). Test: `HttpLanTest`. |
| Content-Security-Policy restrittiva | Tutto da `'self'`, niente `unsafe-inline` né `unsafe-eval`, `object-src 'none'`, `base-uri` e `form-action 'self'`, `frame-ancestors 'none'` (`SecurityHeaders`). I caratteri tipografici sono sul server. Unica risorsa esterna: Google Analytics, solo sulle pagine del sito pubblico che caricano il tag (ID in «Contatti e impostazioni», mai nel pannello, nell'area clienti, in anteprima o per gli amministratori collegati); per quelle risposte la CSP ammette `www.googletagmanager.com` negli script e i domini di Google Analytics in `connect-src` e `img-src`. L'avvio è in `resources/js/analytics.js`, non inline. Test: `AnalyticsTest`. |
| X-Content-Type-Options, Referrer-Policy, clickjacking | `nosniff`, `strict-origin-when-cross-origin`, `X-Frame-Options: DENY`, Permissions-Policy e Cross-Origin-Opener-Policy su ogni pagina; gli stessi header sui file statici via `.htaccess`. Le pagine riservate hanno `Cache-Control: no-store`. Test: `HttpSecurityTest`. |

## Segreti e dipendenze

| Requisito | Come è fatto |
| --- | --- |
| Nessuna credenziale nel repository | Configurazione solo da `.env`, escluso da `.gitignore`; `.env.example` contiene solo nomi e commenti. Seeder e factory non contengono password fisse. |
| Segreti già committati | Il vecchio sito in `legacy/sito-attuale` contiene in chiaro la password dell'amministratore del vecchio pannello e la password iniziale uguale per tutti i clienti. Vanno considerate pubbliche: vedi [legacy/README.md](../legacy/README.md). Nessuna chiave di servizi esterni trovata. |
| Dipendenze aggiornate, audit, versioni bloccate | `composer.lock` e `package-lock.json` nel repository, versioni esatte in `package.json`. A ogni pull request e sul ramo principale la CI esegue `composer audit`, `npm audit` e i test, sia su SQLite sia su MariaDB 10.11; le azioni di GitHub sono fissate a un commit. Dependabot propone gli aggiornamenti ogni settimana, azioni comprese. Alla consegna: nessuna vulnerabilità nota. |

## Dati personali (LPD e GDPR)

Dettagli in [privacy.md](privacy.md). In breve: dei clienti si salvano solo nome, cognome, email e le
schede; il sito non dà cookie a chi lo visita e l'unico servizio esterno è Google Analytics, se attivo. Il cliente
scarica da solo i propri dati dall'area clienti; la cancellazione la fa un amministratore e toglie
account, schede, allegati, sessioni e il nome dal registro attività. L'informativa sulla privacy è
aggiornata, con alcuni dati da completare.

## Tracciabilità e recupero

| Requisito | Come è fatto |
| --- | --- |
| Log di accessi e azioni degli amministratori | Registro attività con chi, cosa, quando e IP: accessi riusciti, falliti e bloccati, uscite, sessioni scadute, 2FA, password e ogni modifica fatta dal pannello. Mai password, token, codici o il contenuto delle schede. Si consulta nel pannello («Registro attività») e si cancella dopo 12 mesi (`AUDIT_RETENTION_DAYS`). Test: `ClientManagementTest`, `AuthenticationTest`. |
| Backup regolari | Ogni notte database, allegati e foto in un archivio cifrato AES-256; tenuti circa 6 mesi; email se un backup fallisce o se l'ultimo ha più di 2 giorni. Dettagli in [backup.md](backup.md). |

## Errori

Messaggi generici («Credenziali non valide.», stessa risposta per il reset), pagine di errore in
italiano senza dettagli tecnici, `APP_DEBUG=false` in produzione (lo controlla `uc:controlla`), log
dal livello `warning`. Test: `AuthenticationTest`, `HttpSecurityTest`.

## Eccezioni e cose da fare sul server

1. **Primo accesso degli amministratori senza 2FA.** Chi riceve la password temporanea entra solo con
   quella, ma può soltanto cambiarla e poi attivare la 2FA: il pannello resta chiuso finché non lo fa.
2. **Copia dei backup fuori dal server.** Oggi i backup restano sullo stesso server, fuori dalla cartella
   pubblica. Una seconda copia altrove (SFTP o storage S3 svizzero) va decisa e configurata: vedi [backup.md](backup.md).
3. **Informativa sulla privacy.** Mancano titolare del trattamento, fornitori di hosting e di posta (e
   paese dei server), consenso per i dati sulla salute nelle schede, tempi di conservazione e data: sono
   segnati sul sito come «Da completare», elenco completo in [privacy.md](privacy.md).
4. **HSTS.** L'header include i sottodomini; prima di andare online tutti i sottodomini devono avere HTTPS.
   L'iscrizione alla lista «preload» dei browser non è stata chiesta.
5. **Argon2id.** Se l'hosting non lo supporta, `uc:controlla` lo segnala: in `.env` si mette
   `HASH_DRIVER=bcrypt` con `BCRYPT_ROUNDS=12` (o più). Le password già salvate con l'altro algoritmo
   non funzionano più e vanno reimpostate con il link o una password temporanea.
6. **Controllo delle password violate.** Usa il servizio Have I Been Pwned: se il server non lo raggiunge,
   la password viene accettata se rispetta le altre regole.
7. **Email per la password con mod_php o php-cgi.** Con PHP-FPM e LiteSpeed l'email parte dopo che la pagina
   è già arrivata al browser. Con `mod_php` o php-cgi PHP non può chiudere prima la risposta, e il tempo di
   attesa rivelerebbe se un indirizzo è registrato: lì l'app mette l'email in una coda nel database, che il
   cron svuota ogni minuto. Su questi hosting l'email arriva di solito entro un minuto, e senza cron non
   parte (vedi [installazione.md](installazione.md)).
8. **Cancellazione su richiesta.** Il cliente non cancella da solo il proprio account: lo chiede alla
   palestra e lo fa un amministratore (l'esportazione invece è autonoma).
9. **Vecchio sito.** Va spento e le sue credenziali vanno cambiate: vedi [legacy/README.md](../legacy/README.md).
