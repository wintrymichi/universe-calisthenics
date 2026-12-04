// Avvio di Google Analytics (gtag.js). L'ID arriva dal meta "uc-analytics" scritto dal layout del sito:
// qui niente valori fissi, così lo si cambia dal pannello. Equivale allo snippet ufficiale di Google,
// che non si può scrivere dentro la pagina per via della CSP.
const id = document.querySelector('meta[name="uc-analytics"]')?.content;

if (id) {
    window.dataLayer = window.dataLayer || [];
    window.gtag = function gtag() {
        // gtag.js si aspetta l'oggetto arguments, non un array.
        // eslint-disable-next-line prefer-rest-params
        window.dataLayer.push(arguments);
    };
    window.gtag('js', new Date());
    window.gtag('config', id);
}
