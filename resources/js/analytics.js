// Avvio di Google Analytics (gtag.js) o di Google Tag Manager (gtm.js). L'ID arriva dal meta "uc-analytics"
// scritto dal layout del sito, che carica anche lo script di Google: qui niente valori fissi, così lo si
// cambia dal pannello. Equivale agli snippet ufficiali di Google, che non si possono scrivere dentro la
// pagina per via della CSP.
const id = document.querySelector('meta[name="uc-analytics"]')?.content;

if (id) {
    window.dataLayer = window.dataLayer || [];

    if (id.startsWith('GTM-')) {
        window.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
    } else {
        window.gtag = function gtag() {
            // gtag.js si aspetta l'oggetto arguments, non un array.
            // eslint-disable-next-line prefer-rest-params
            window.dataLayer.push(arguments);
        };
        window.gtag('js', new Date());
        window.gtag('config', id);
    }
}
