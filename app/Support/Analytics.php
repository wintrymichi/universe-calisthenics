<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Google Analytics sul sito pubblico. L'ID di misurazione (G-…) si scrive nel pannello, in
 * "Contatti e impostazioni"; se è vuoto o non ha la forma giusta il sito non carica nulla.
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

    /**
     * L'ID scritto nelle impostazioni, in maiuscolo e senza spazi, oppure null se manca o non è valido.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function id(array $settings): ?string
    {
        $id = strtoupper(trim((string) ($settings['google_analytics'] ?? '')));

        return preg_match('/^G-[A-Z0-9]{4,20}$/', $id) === 1 ? $id : null;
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
