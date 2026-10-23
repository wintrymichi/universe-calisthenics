<?php

namespace App\Services\Clients;

use App\Models\Membership;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Dati di un abbonamento inviati dal pannello: dal modulo dell'abbonamento o dalla sezione
 * «Abbonamento» del modulo «Nuovo cliente» (con i campi dentro membership[...]).
 */
final class MembershipInput
{
    /**
     * @param  string  $prefix  'membership.' per i campi del modulo «Nuovo cliente»
     * @return array{kind: string, plan_id: string, name: string, entries_total: ?int, starts_on: string, ends_on: ?string}|null null se nel modulo «Nuovo cliente» non si è scelto un abbonamento
     */
    public static function validate(Request $request, ?Membership $membership = null, string $prefix = ''): ?array
    {
        // Con entrate già registrate il tipo non cambia più: perderebbero senso.
        $used = $membership?->entriesUsed() ?? 0;
        $locked = $used > 0;
        $kind = $locked ? $membership->kind : $request->input($prefix.'kind');

        // Nel modulo «Nuovo cliente» l'abbonamento è facoltativo: nessun piano scelto, nessun abbonamento.
        if ($prefix !== '' && blank($request->input($prefix.'plan_id'))) {
            return null;
        }

        if (! $locked) {
            $request->validate(
                [$prefix.'kind' => ['required', Rule::in(array_keys(Membership::KINDS))]],
                [],
                [$prefix.'kind' => 'tipo di abbonamento'],
            );
        }

        $entries = $kind === Membership::KIND_ENTRIES;

        // Il piano si sceglie dall'elenco del sito. Un abbonamento esistente può tenere il suo
        // anche se nel frattempo è stato tolto dall'elenco.
        $plans = MembershipPlans::all();
        $allowed = array_keys($plans);

        if ($membership?->plan_id !== null) {
            $allowed[] = $membership->plan_id;
        }

        $rules = [
            $prefix.'plan_id' => ['required', 'string', Rule::in($allowed)],
            $prefix.'starts_on' => ['required', 'date_format:Y-m-d'],
            $prefix.'ends_on' => [$entries ? 'nullable' : 'required', 'date_format:Y-m-d', 'after_or_equal:'.$prefix.'starts_on'],
        ];

        if ($entries) {
            $rules[$prefix.'entries_total'] = ['required', 'integer', 'min:'.max(1, $used), 'max:999'];
        }

        $data = $request->validate($rules, [
            $prefix.'entries_total.min' => $used > 1
                ? 'Sono già state usate '.$used.' entrate: il numero non può essere più basso.'
                : 'Serve almeno 1 entrata.',
            $prefix.'plan_id.required' => 'Scegli l\'abbonamento dall\'elenco.',
            $prefix.'plan_id.in' => 'Scegli l\'abbonamento dall\'elenco.',
            $prefix.'ends_on.after_or_equal' => 'La fine non può venire prima dell\'inizio.',
        ], [
            $prefix.'plan_id' => 'abbonamento',
            $prefix.'entries_total' => 'numero di entrate',
            $prefix.'starts_on' => 'data di inizio',
            $prefix.'ends_on' => $entries ? 'scadenza' : 'data di fine',
        ]);

        $data = $prefix !== '' ? (array) data_get($data, rtrim($prefix, '.')) : $data;
        $planId = (string) $data['plan_id'];

        return [
            'kind' => $kind,
            'plan_id' => $planId,
            'name' => mb_substr($plans[$planId]['nome'] ?? (string) $membership?->name, 0, 120),
            'entries_total' => $entries ? (int) $data['entries_total'] : null,
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'] ?? null,
        ];
    }
}
