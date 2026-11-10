<?php

namespace App\Services\Clients;

use App\Models\Membership;
use App\Models\User;
use App\Models\WorkoutPlan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Esportazione dei dati di un cliente (diritto di accesso e portabilità, GDPR / LPD):
 * un file ZIP con i dati in JSON (account, abbonamenti, schede) e gli allegati delle schede.
 */
class ClientDataExporter
{
    /**
     * @param  bool  $complete  true per l'esportazione fatta dalla palestra: comprende bozze e allegati non pubblicati
     */
    public function download(User $client, bool $complete): BinaryFileResponse
    {
        $zipPath = tempnam(sys_get_temp_dir(), 'uc-export-');
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossibile creare il file di esportazione.');
        }

        $plans = [];

        foreach ($client->workoutPlans()->with('files')->orderBy('created_at')->get() as $plan) {
            if (! $complete && ! $plan->isPublished()) {
                continue;
            }

            $plans[] = $this->plan($plan, $complete, $zip);
        }

        $data = [
            'esportato_il' => now()->toIso8601String(),
            'account' => [
                'nome' => $client->first_name,
                'cognome' => $client->last_name,
                'email' => $client->email,
                'attivo' => $client->is_active,
                'creato_il' => $client->created_at?->toIso8601String(),
                'ultimo_accesso' => $client->last_login_at?->toIso8601String(),
            ],
            'abbonamenti' => $client->memberships()->with('entries')->get()->map(fn (Membership $membership) => [
                'abbonamento' => $membership->title(),
                'tipo' => $membership->kindLabel(),
                'dal' => $membership->starts_on?->format('Y-m-d'),
                'al' => $membership->ends_on?->format('Y-m-d'),
                'entrate_totali' => $membership->entries_total,
                'entrate_usate' => $membership->isEntries()
                    ? $membership->entries->sortBy('used_on')->map(fn ($entry) => $entry->used_on->format('Y-m-d'))->values()->all()
                    : null,
            ])->all(),
            'schede' => $plans,
        ];

        $zip->addFromString('dati.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('LEGGIMI.txt', "Dati di {$client->fullName()} conservati da Universe Calisthenics.\n"
            ."dati.json contiene l'account, gli abbonamenti con le entrate e le schede di allenamento; la cartella allegati i file delle schede.\n");
        $zip->close();

        $name = 'dati-'.Str::slug($client->fullName() ?: 'cliente').'-'.now()->format('Y-m-d').'.zip';

        return response()->download($zipPath, $name, [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store, private',
        ])->deleteFileAfterSend();
    }

    private function plan(WorkoutPlan $plan, bool $complete, ZipArchive $zip): array
    {
        $allowed = $complete ? $plan->files->pluck('id')->all() : array_filter([$plan->publishedPdfId()]);
        $files = [];

        foreach ($plan->files as $file) {
            if (! in_array($file->getKey(), $allowed, true) || ! Storage::disk('local')->exists($file->path)) {
                continue;
            }

            $entry = 'allegati/'.$file->getKey().'-'.$file->original_name;
            $zip->addFile(Storage::disk('local')->path($file->path), $entry);
            $files[] = ['nome' => $file->original_name, 'file' => $entry];
        }

        $out = [
            'creata_il' => $plan->created_at?->toIso8601String(),
            'pubblicata_il' => $plan->published_at?->toIso8601String(),
            'versione_pubblicata' => $this->content($plan->published),
            'allegati' => $files,
        ];

        if ($complete) {
            $out['bozza'] = $this->content($plan->draft);
        }

        return $out;
    }

    private function content(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }

        unset($data['files'], $data['pdf']);

        return $data;
    }
}
