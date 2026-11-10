<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MembershipEntry;
use App\Services\Audit\AuditLogger;
use App\Support\Format;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Elenco di tutte le entrate registrate, giorno per giorno, con cliente e abbonamento.
 * Si filtra per periodo, abbonamento e cliente e si scarica in CSV (si apre con Excel).
 */
class MembershipEntryReportController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        return view('admin.entries.index', [
            'entries' => $this->query($filters)->paginate(50)->withQueryString(),
            'total' => $this->query($filters)->count(),
            'filters' => $filters,
            'plans' => MembershipEntry::query()
                ->join('memberships', 'memberships.id', '=', 'membership_entries.membership_id')
                ->distinct()
                ->orderBy('memberships.name')
                ->pluck('memberships.name'),
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $this->audit->log('membership.entries_exported', null, 'Entrate '.Format::period($filters['from'], $filters['to']));

        $name = 'entrate-'.$filters['from'].'-'.$filters['to'].'.csv';

        return response()->streamDownload(function () use ($filters) {
            $out = fopen('php://output', 'w');
            // Il BOM fa leggere a Excel gli accenti; il punto e virgola è il separatore di Excel in Svizzera.
            fwrite($out, "\u{FEFF}");
            fputcsv($out, ['Data', 'Cognome', 'Nome', 'Abbonamento', 'Registrata da'], ';');

            $this->query($filters)->chunk(500, function ($entries) use ($out) {
                foreach ($entries as $entry) {
                    fputcsv($out, array_map([self::class, 'cell'], [
                        Format::date($entry->used_on),
                        $entry->membership->client->last_name,
                        $entry->membership->client->first_name,
                        $entry->membership->title(),
                        $entry->recorder?->fullName() ?? '',
                    ]), ';');
                }
            });

            fclose($out);
        }, $name, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * Un testo che comincia con = + - @ verrebbe preso da Excel per una formula.
     */
    private static function cell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /**
     * @return array{from: string, to: string, plan: string, q: string}
     */
    private function filters(Request $request): array
    {
        $date = fn (string $key) => is_string($request->query($key)) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query($key))
            && Carbon::canBeCreatedFromFormat($request->query($key), 'Y-m-d') ? $request->query($key) : null;

        $from = $date('dal') ?? Carbon::today()->startOfMonth()->format('Y-m-d');
        $to = $date('al') ?? Carbon::today()->endOfMonth()->format('Y-m-d');

        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }

        return [
            'from' => $from,
            'to' => $to,
            'plan' => is_string($request->query('abbonamento')) ? Str::limit(trim($request->query('abbonamento')), 120, '') : '',
            'q' => is_string($request->query('q')) ? Str::limit(trim($request->query('q')), 100, '') : '',
        ];
    }

    /**
     * @param  array{from: string, to: string, plan: string, q: string}  $filters
     */
    private function query(array $filters): Builder
    {
        $like = '%'.addcslashes(Str::lower($filters['q']), '%_\\').'%';

        return MembershipEntry::query()
            ->with(['membership' => fn ($query) => $query->withCount('entries'), 'membership.client', 'recorder'])
            ->whereBetween('used_on', [$filters['from'], $filters['to']])
            ->when($filters['plan'] !== '', fn ($query) => $query->whereHas('membership', fn ($query) => $query->where('name', $filters['plan'])))
            ->when($filters['q'] !== '', fn ($query) => $query->whereHas('membership.client', fn ($query) => $query
                ->whereRaw('lower(first_name) like ?', [$like])
                ->orWhereRaw('lower(last_name) like ?', [$like])
                ->orWhere('email', 'like', $like)))
            ->orderByDesc('used_on')
            ->orderByDesc('id');
    }
}
