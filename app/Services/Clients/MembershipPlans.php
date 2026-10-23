<?php

namespace App\Services\Clients;

use App\Content\Blueprints;
use App\Content\Documents;
use App\Models\ContentEntry;
use App\Models\Membership;

/**
 * I piani dell'elenco «Abbonamenti» del sito, da cui si sceglie l'abbonamento di un cliente.
 * Si legge la versione su cui lavora il pannello (bozza, se c'è): anche i piani nascosti dal sito
 * restano assegnabili. Dalla «Durata» del piano («20 ingressi», «12 mesi») il modulo propone
 * tipo e numeri, che restano modificabili.
 */
final class MembershipPlans
{
    /**
     * @return array<string, array{id: string, nome: string, gruppo: string, durata: string, kind: ?string, entries: ?int, months: ?int, days: ?int}>
     */
    public static function all(): array
    {
        $entry = ContentEntry::where('key', Documents::PLANS)->first();
        $items = ($entry?->draft ?? $entry?->published)['items'] ?? [];
        $plans = [];

        foreach ($items as $item) {
            if (! is_array($item) || blank($item['id'] ?? null) || blank($item['nome'] ?? null)) {
                continue;
            }

            $plans[(string) $item['id']] = [
                'id' => (string) $item['id'],
                'nome' => (string) $item['nome'],
                'gruppo' => Blueprints::PLAN_GROUPS[$item['gruppo'] ?? ''] ?? '',
                'durata' => (string) ($item['durata'] ?? ''),
                ...self::guess((string) ($item['durata'] ?? '')),
            ];
        }

        return $plans;
    }

    /**
     * Tipo e numeri proposti dalla durata: «10 ingressi» → a entrate, 10; «6 mesi» → a tempo, 6 mesi.
     *
     * @return array{kind: ?string, entries: ?int, months: ?int, days: ?int}
     */
    public static function guess(string $duration): array
    {
        $guess = ['kind' => null, 'entries' => null, 'months' => null, 'days' => null];

        if (! preg_match('/(\d+)\s*([[:alpha:]]+)/u', mb_strtolower($duration), $match)) {
            return $guess;
        }

        $number = (int) $match[1];

        return match (true) {
            $number < 1 => $guess,
            (bool) preg_match('/^(ingress|entrat|lezion)/u', $match[2]) => ['kind' => Membership::KIND_ENTRIES, 'entries' => min($number, 999)] + $guess,
            (bool) preg_match('/^mes/u', $match[2]) => ['kind' => Membership::KIND_PERIOD, 'months' => $number] + $guess,
            (bool) preg_match('/^ann/u', $match[2]) => ['kind' => Membership::KIND_PERIOD, 'months' => $number * 12] + $guess,
            (bool) preg_match('/^settiman/u', $match[2]) => ['kind' => Membership::KIND_PERIOD, 'days' => $number * 7] + $guess,
            (bool) preg_match('/^giorn/u', $match[2]) => ['kind' => Membership::KIND_PERIOD, 'days' => $number] + $guess,
            default => $guess,
        };
    }
}
