# Dati personali (LPD e GDPR)

## Quali dati, perché e per quanto

| Dati | Di chi | Perché | Dove | Per quanto |
| --- | --- | --- | --- | --- |
| Nome, cognome, email, password (solo l'hash), data dell'ultimo accesso | Clienti e amministratori | Dare accesso all'area clienti e al pannello | Database, tabella `users` | Finché l'account esiste |
| Segreto 2FA e codici di recupero (cifrati) | Amministratori | Verifica in due passaggi | Database | Finché la 2FA è attiva |
| Schede di allenamento, versioni precedenti e allegati | Clienti | Il servizio per cui il cliente si è iscritto | Database e `storage/app/private` | Finché il cliente esiste |
| Abbonamento (piano, tipo, date, numero di entrate) e giorno di ogni entrata usata, con chi l'ha registrata | Clienti | Sapere fino a quando vale l'abbonamento e quante entrate restano | Database, tabelle `memberships` e `membership_entries` | Finché il cliente esiste |
| Messaggi del modulo di contatto: nome, email, messaggio, e se indicati telefono e oggetto; chi li ha letti | Chi scrive alla palestra dal sito | Rispondere | Database, tabella `contact_messages`, e la casella email che riceve gli avvisi | 12 mesi nel pannello (`CONTACT_RETENTION_MONTHS`, comando `uc:pulisci-messaggi`); nella casella email lo decide la palestra |
| Contatori degli invii del modulo di contatto (impronta cifrata dell'IP, non l'IP) | Chi scrive dal sito | Fermare lo spam | Cache nel database | Al massimo un giorno |
| Registro attività: chi, cosa, quando, IP | Clienti e amministratori | Sicurezza e tracciabilità delle modifiche | Database, tabella `audit_logs` | 12 mesi (`AUDIT_RETENTION_DAYS`); senza nome e senza IP del cliente dopo la sua cancellazione |
| Sessione: IP, browser, contenuto cifrato | Chi apre accesso, area clienti o pannello | Restare collegati | Database, tabella `sessions` | Fino all'uscita o dopo 120 minuti di inattività (30 per gli amministratori) |
| Cookie di sessione | Come sopra | Restare collegati, proteggere i moduli | Browser | Fino alla chiusura della sessione |
| Cookie `uc_dispositivo`: un codice casuale e l'hash dell'email, cifrati | Chi ha fatto un accesso completo | Non bloccare il titolare quando altri provano password sul suo account | Browser | 180 giorni |
| Link per la password (solo l'hash) | Chi lo chiede | Reimpostare la password | Database | 30 minuti |
| Coda delle email, solo con `mod_php` o php-cgi | Chi chiede il link per la password | Spedire l'email dopo la risposta | Database, tabelle `jobs` e `failed_jobs` | Fino all'invio, di solito meno di un minuto; un invio bloccato al massimo un giorno |
| Contatori dei tentativi di accesso (email e IP) | Chi prova ad accedere | Bloccare chi prova password a caso | Cache nel database | Al massimo un'ora |
| Log degli errori | Nessuno in particolare; mai password | Correggere i guasti | `storage/logs` | 30 giorni (`LOG_DAILY_DAYS`) |
| Backup cifrati di tutto quanto sopra | Tutti | Recupero dopo un guasto | `BACKUP_LOCAL_PATH` | Circa 6 mesi (vedi [backup.md](backup.md)) |

Chi visita il sito pubblico senza accedere non riceve cookie dal sito e non lascia una sessione nel database,
nemmeno quando manda un messaggio con il modulo di contatto: il modulo non usa la sessione e con il
messaggio non si salva l'indirizzo IP.
Se in «Contatti e impostazioni» c'è l'ID di Google Analytics, le pagine pubbliche caricano Google
Analytics, che mette i suoi cookie (`_ga`) e manda i dati a Google (anche negli Stati Uniti): è
descritto nell'informativa, senza banner di consenso per scelta della palestra. Non ci sono pubblicità,
mappe incorporate o caratteri tipografici di servizi esterni. Il
server dell'hosting registra comunque IP e pagine richieste nei propri log: Hostpoint li tiene di regola
al massimo sei mesi, ed è scritto nell'informativa.

Il sito non chiede altri dati: niente telefono, data di nascita o indirizzo dei clienti.

## Le schede possono contenere dati sulla salute

Una nota come «dolore alla spalla destra» è un dato sulla salute, che la legge protegge di più. Chi
prepara le schede dovrebbe scrivere solo quello che serve all'allenamento. Se servono informazioni
sulla salute, la palestra deve avere il consenso del cliente.

## Esportazione dei dati

- Il cliente, dall'area clienti, usa «Scarica i miei dati»: riceve uno ZIP con `dati.json` (account,
  abbonamenti con i giorni delle entrate e schede pubblicate) e gli allegati.
- Un amministratore può fare lo stesso dalla scheda del cliente con «Scarica i suoi dati», per esempio
  se il cliente lo chiede per email.
- Le bozze non ancora pubblicate e il registro attività non sono nell'esportazione; se il cliente li
  chiede, un amministratore li vede nel pannello.

## Cancellazione

1. Nel pannello: «Clienti e schede», il cliente, «Elimina il cliente…».
2. Servono la propria password e l'email del cliente scritta per esteso.
3. Si cancellano subito account, abbonamenti con le entrate, schede, versioni, allegati, sessioni e link per la password. Nel
   registro attività gli eventi restano (chi ha fatto cosa e quando), ma senza il nome del cliente, senza
   i titoli delle sue schede e senza i suoi IP.
4. I dati restano solo nei backup cifrati, che si cancellano da soli entro circa 6 mesi.

Disattivare un cliente invece blocca l'accesso e chiude le sessioni, ma tiene i dati: serve per una
pausa o per la fine dell'abbonamento. Per quanto tempo tenere gli account disattivati lo decide la
palestra e va scritto nell'informativa.

## L'informativa sulla privacy

La pagina `/privacy` si modifica dal pannello («Pagine», «Privacy»). Il link è nel piè di pagina del
sito, dell'area clienti e delle pagine di accesso. Il testo fa riferimento alla LPD svizzera (e al GDPR
per chi abita nell'UE) e segue la tabella qui sopra: se cambia cosa salva il sito, va aggiornato anche
il testo. Non è una consulenza legale: prima di andare online è meglio farlo rileggere a un esperto.

Dati completati (dicembre 2026), confermati dalla palestra dove indicato:

- titolare: Universe Calisthenics Sagl, IDI CHE-410.565.116, sede legale Via al Fiume 4, 6962 Viganello,
  dal registro di commercio ([Zefix](https://www.zefix.ch)), confermato; la palestra è in Via Carzo 20, Paradiso;
- hosting, backup e invio delle email: Hostpoint AG, server in Svizzera, confermato;
- log del server: Hostpoint li tiene di regola al massimo sei mesi (FAQ GDPR di Hostpoint);
- casella che riceve email e avvisi: Gmail di Google, confermato;
- Stati Uniti (Google Analytics, Gmail): Google LLC certificata secondo il Data Privacy Framework
  Svizzera-USA e UE-USA;
- nessun consulente per la protezione dei dati né rappresentante nell'UE;
- consenso per le indicazioni sulla salute: dato a voce (difficile da dimostrare: meglio una firma o
  un'email, per esempio nel modulo d'iscrizione);
- email e messaggi nella casella della palestra e sui social: senza scadenza fissa, cancellati su
  richiesta (LPD e GDPR chiedono di non tenere i dati più del necessario: meglio fissare un termine);
- account: cancellati a mano un anno dopo la fine dell'abbonamento (il sito non lo fa da solo);
- data: dicembre 2026.

Nell'informativa non ci sono più segnaposto. Se cambia cosa salva il sito o uno dei dati qui sopra, va
aggiornato anche il testo.

Su un sito già installato l'aggiornamento sostituisce il testo dell'informativa solo se nessuno l'ha
ancora modificato dal pannello (migrazioni `2026_10_23_000200_update_privacy_page` e, per il modulo di
contatto, `2026_11_04_000200_add_contact_form_to_site`, per Google Analytics
`2026_12_04_000200_add_google_analytics_to_privacy` e per i dati completati
`2026_12_04_000500_complete_privacy_notice`; poi `2026_12_04_000600_remove_to_verify_marks` toglie da
tutti i contenuti i segnaposto rimasti e le spunte «da verificare»); la versione precedente resta tra le versioni
della pagina. Se il testo era già stato modificato, le parti nuove vanno copiate a mano: il testo nuovo è in
`database/seeders/ContentSeeder.php` (costanti `PRIVACY_*_CHANGES`, testo di prima => testo nuovo).

## Cosa resta da fare alla palestra

- Firmare con l'hosting e con il servizio di posta il contratto per il trattamento dei dati (DPA),
  preferendo server in Svizzera o nell'Unione europea.
- Cancellare dal pannello gli account un anno dopo la fine dell'abbonamento, come dice l'informativa.
- In caso di violazione dei dati che possa causare danni ai clienti, avvisare l'Incaricato federale
  della protezione dei dati e della trasparenza (IFPDT) il prima possibile. Il registro attività aiuta a
  ricostruire cosa è successo.
