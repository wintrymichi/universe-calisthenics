# Vecchio sito

`sito-attuale/` è la copia del sito https://universecalisthenics.ch/ com'era il 20 ottobre 2026: la
build compilata di un'app React (un solo file JavaScript, senza codice sorgente) che usava un backend PHP
in `/api/` sul server attuale. Il backend e il database non sono in questo repository.

Serve solo come riferimento per i contenuti (prezzi, orari, testi) già ricopiati nel nuovo sito con
l'avviso «da verificare». Non va pubblicato: il nuovo sito non lo usa e la cartella `legacy/` resta
fuori dalla cartella pubblica.

## Credenziali da cambiare

Il file `sito-attuale/assets/index-wPbx4vba.js` contiene in chiaro:

- l'email e la password dell'amministratore del vecchio pannello;
- la password iniziale data a tutti i clienti, uguale per tutti.

Il file è pubblico da quando il vecchio sito è online, quindi queste password vanno considerate note a
chiunque. Prima e durante il passaggio al nuovo sito:

1. cambia la password del vecchio amministratore, e anche ovunque sia stata riusata (pannello
   dell'hosting, email, database, social);
2. spegni il vecchio backend (`/api/` sul server attuale): oggi risponde anche senza accesso, per
   esempio con l'elenco degli abbonamenti, e permette di reimpostare la password dei clienti;
3. dopo averne tenuto una copia, cancella i file e il database del vecchio backend;
4. nel nuovo sito ogni cliente riceve una password temporanea personale: la vecchia password comune non
   funziona e non va più usata.
