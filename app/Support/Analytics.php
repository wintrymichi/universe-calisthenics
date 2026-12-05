<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Google Analytics sul sito pubblico. L'ID (G-… di Google Analytics 4 oppure GTM-… di Google Tag
 * Manager) si scrive nel pannello, in "Contatti e impostazioni"; se è vuoto il sito non carica nulla.
 *
 * Il tag si carica solo con il layout del sito pubblico (non nel pannello, nell'area clienti o
 * nelle pagine di accesso), mai in anteprima e mai per gli amministratori collegati, così le loro
 * visite non contano. Lo script di avvio sta in resources/js/analytics.js: la CSP non ammette script
 * scritti dentro la pagina. SecurityHeaders apre a Google solo le risposte che caricano il tag.
 */
class Analytics
{
    private const ATTRIBUTE = 'uc.analytics';

    /** Domini che il tag usa per lo script e per inviare le visite (Google Analytics 4). */
    public const SCRIPT_SOURCES = ['https://www.googletagmanager.com'];

    public const CONNECT_SOURCES = [
        'https://*.google-analytics.com',
        'https://*.analytics.google.com',
        'https://*.googletagmanager.com',
    ];

    public const IMAGE_SOURCES = [
        'https://*.google-analytics.com',
        'https://*.googletagmanager.com',
    ];

    /** ID di Google Analytics 4 (G-…) o di Google Tag Manager (GTM-…). */
    public const PATTERN = '/^(?:G|GTM)-[A-Z0-9]{4,20}$/';

    /**
     * L'ID scritto nelle impostazioni, in maiuscolo e senza spazi, oppure null se manca o non è valido.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function id(array $settings): ?string
    {
        $id = strtoupper(trim((string) ($settings['google_analytics'] ?? '')));

        return preg_match(self::PATTERN, $id) === 1 ? $id : null;
    }

    /** Un contenitore di Google Tag Manager invece di un ID di Google Analytics. */
    public static function isTagManager(string $id): bool
    {
        return str_starts_with($id, 'GTM-');
    }

    /** Lo script di Google da caricare per l'ID: gtm.js per Tag Manager, gtag.js per Analytics. */
    public static function scriptUrl(string $id): string
    {
        return self::isTagManager($id)
            ? 'https://www.googletagmanager.com/gtm.js?id='.rawurlencode($id)
            : 'https://www.googletagmanager.com/gtag/js?id='.rawurlencode($id);
    }

    /**
     * Ricava l'ID da quello che si incolla nel pannello: l'ID da solo, ma anche lo snippet intero
     * di Google. Se non trova un ID restituisce il testo com'era (la validazione lo segnalerà).
     */
    public static function extractId(string $input): string
    {
        $input = trim($input);
        if (preg_match('/\b((?:GTM|G)-[A-Z0-9]{4,20})\b/i', $input, $match) === 1 && strlen($input) > strlen($match[1])) {
            return strtoupper($match[1]);
        }

        return strtoupper($input);
    }

    /**
     * Segna la risposta in preparazione come una che carica il tag (letto da SecurityHeaders).
     */
    public static function markUsed(Request $request): void
    {
        $request->attributes->set(self::ATTRIBUTE, true);
    }

    public static function used(Request $request): bool
    {
        return (bool) $request->attributes->get(self::ATTRIBUTE, false);
    }
}
