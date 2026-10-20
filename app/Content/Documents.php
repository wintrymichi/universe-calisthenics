<?php

namespace App\Content;

/**
 * I documenti di dati modificabili dal pannello (le pagine sono a parte: "page:{slug}").
 */
final class Documents
{
    public const PLANS = 'data:plans';

    public const SCHEDULE = 'data:schedule';

    public const TRAINERS = 'data:trainers';

    public const SETTINGS = 'data:settings';

    /**
     * Documenti fatti di un elenco di voci, con l'indirizzo usato nel pannello.
     *
     * @return array<string, array{key: string, label: string, item: string, new: string, intro: string}>
     */
    public static function collections(): array
    {
        return [
            'abbonamenti' => [
                'key' => self::PLANS,
                'label' => 'Abbonamenti e prezzi',
                'item' => 'abbonamento',
                'new' => 'Nuovo abbonamento',
                'intro' => 'I piani che compaiono nelle sezioni "Abbonamenti" delle pagine.',
            ],
            'orari' => [
                'key' => self::SCHEDULE,
                'label' => 'Orari dei corsi',
                'item' => 'lezione',
                'new' => 'Nuova lezione',
                'intro' => 'Le lezioni di ogni settimana, mostrate nelle sezioni "Orari dei corsi" e nell\'apertura della home.',
            ],
            'allenatori' => [
                'key' => self::TRAINERS,
                'label' => 'Allenatori',
                'item' => 'allenatore',
                'new' => 'Nuovo allenatore',
                'intro' => 'Le persone che compaiono nelle sezioni "Allenatori".',
            ],
        ];
    }

    public static function collection(string $slug): ?array
    {
        return self::collections()[$slug] ?? null;
    }

    /**
     * @return array<int, Field>
     */
    public static function itemFields(string $slug): array
    {
        return match ($slug) {
            'abbonamenti' => Blueprints::plan(),
            'orari' => Blueprints::scheduleItem(),
            'allenatori' => Blueprints::trainer(),
            default => [],
        };
    }

    /**
     * Campi del documento stesso, sopra l'elenco (es. la nota sotto la tabella degli orari).
     *
     * @return array<int, Field>
     */
    public static function documentFields(string $slug): array
    {
        return match ($slug) {
            'orari' => Blueprints::scheduleDocument(),
            default => [],
        };
    }

    /**
     * Testo con cui una voce compare nell'elenco del pannello.
     */
    public static function itemSummary(string $slug, array $item): string
    {
        return match ($slug) {
            'abbonamenti' => trim(($item['nome'] ?? '').' · '.($item['durata'] ?? ''), ' ·'),
            'orari' => trim((Blueprints::DAYS[$item['giorno'] ?? ''] ?? '').' '.($item['inizio'] ?? '').' · '.($item['corso'] ?? ''), ' ·'),
            'allenatori' => (string) ($item['nome'] ?? ''),
            default => '',
        };
    }

    /**
     * Pagine di sistema: non si possono eliminare e il loro indirizzo è fisso.
     */
    public const SYSTEM_PAGES = ['home', 'abbonamenti', 'orari', 'contatti', 'privacy'];

    /**
     * Indirizzi che una pagina nuova non può usare perché servono al sito.
     */
    public const RESERVED_SLUGS = [
        'home', 'accedi', 'esci', 'password', 'account', 'area-clienti', 'gestione', 'media', 'build',
        'images', 'fonts', 'up', 'storage', 'api', 'admin', 'login', 'logout', 'favicon', 'robots',
        'sitemap', 'index', 'vendor',
    ];
}
