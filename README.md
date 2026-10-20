# Universe Calisthenics

Copia del sito pubblico https://universecalisthenics.ch/ (scaricata il 20.10.2026).

## Cosa contiene `site/`

Il sito è un'app React compilata con Vite (single-page app). Tutte le pagine
(`/`, `/about`, `/services`, `/contact`, `/client-area`, `/admin`) sono servite
dallo stesso `index.html`; il contenuto delle pagine sta nel bundle JavaScript.

| File | Origine |
| --- | --- |
| `site/index.html` | scaricato dal sito |
| `site/assets/index-wPbx4vba.js` | scaricato (bundle minificato con tutto il codice e i testi) |
| `site/assets/index-B3Q94Cea.css` | scaricato (Tailwind compilato) |
| `site/assets/universecalisthenics_nobg-CLEERwRm.svg` | scaricato (logo / favicon) |
| `site/vite.svg` | scaricato (icona di default di Vite) |
| `site/.htaccess` | **ricostruito**: regola di fallback SPA per Apache |

`www.universecalisthenics.ch` serve gli stessi file.

## Cosa non è recuperabile dal sito pubblico

- **Il codice sorgente React** (file `.jsx`/`.tsx`, `package.json`, config di Vite):
  il server pubblica solo la build minificata e nessuna source map.
- **Il backend PHP** in `/api/` (`client_auth.php`, `clients.php`, `courses.php`,
  `subscriptions.php`, `payments.php`, `send_contact.php`, ...) e il database:
  il server esegue i PHP e restituisce solo il risultato.

Il bundle chiama ancora `https://www.universecalisthenics.ch/api`, quindi la copia
funziona usando il backend del sito live.

## Provarlo in locale

```sh
cd site && python3 -m http.server 8000
```

Poi apri http://localhost:8000/. La navigazione interna funziona; ricaricare
direttamente una sottopagina richiede il fallback dell'`.htaccess` (Apache).
