<?php

namespace App\Services\Plans;

use App\Models\User;
use App\Models\WorkoutPlan;
use App\Models\WorkoutPlanFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Il PDF delle schede. Si accettano solo PDF veri, controllando il contenuto del file; vengono
 * rinominati con un ID casuale e salvati nel disco privato (storage/app/private), fuori dalla
 * cartella pubblica: si leggono solo passando dai controller che verificano i permessi.
 */
class PlanFileStorage
{
    public const MAX_KB = 15360;

    public const MIME = 'application/pdf';

    // La bozza, la versione pubblicata e le versioni precedenti (al massimo 50) possono avere ognuna il suo PDF.
    public const MAX_FILES = 60;

    public static function rules(bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'max:'.self::MAX_KB, 'extensions:pdf'];
    }

    public static function messages(string $field = 'pdf'): array
    {
        return [
            $field.'.extensions' => 'Si possono caricare solo file PDF.',
            $field.'.max' => 'Il PDF può essere al massimo di 15 MB.',
        ];
    }

    public function store(WorkoutPlan $plan, UploadedFile $file, User $by, string $field = 'pdf'): WorkoutPlanFile
    {
        if (! $this->isPdf($file)) {
            throw ValidationException::withMessages([
                $field => 'Il file non è un PDF valido, oppure contiene script o comandi: esportalo di nuovo come PDF semplice.',
            ]);
        }

        if ($plan->files()->count() >= self::MAX_FILES) {
            throw ValidationException::withMessages([
                $field => 'Questa scheda ha già troppi PDF salvati nelle versioni precedenti: creane una nuova.',
            ]);
        }

        $id = strtolower((string) Str::ulid());
        $path = 'plans/'.$plan->getKey().'/'.$id.'.pdf';
        Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));

        return $this->record($plan, $id, $path, $this->displayName($file->getClientOriginalName()), $by);
    }

    /**
     * Copia il PDF in un'altra scheda (per esempio quando si duplica la scheda per un altro cliente).
     */
    public function copy(WorkoutPlanFile $file, WorkoutPlan $to, User $by): WorkoutPlanFile
    {
        $id = strtolower((string) Str::ulid());
        $path = 'plans/'.$to->getKey().'/'.$id.'.pdf';
        Storage::disk('local')->copy($file->path, $path);

        return $this->record($to, $id, $path, $file->original_name, $by);
    }

    /**
     * Il PDF viene sempre inviato come download, con header che impediscono al browser di
     * interpretarlo come pagina. Il visualizzatore nella pagina lo legge con fetch() dallo stesso indirizzo.
     */
    public function download(WorkoutPlanFile $file): StreamedResponse
    {
        return Storage::disk('local')->download($file->path, $file->original_name, [
            'Content-Type' => self::MIME,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function deleteFor(WorkoutPlan|string $plan): void
    {
        $id = $plan instanceof WorkoutPlan ? $plan->getKey() : $plan;

        if (preg_match('/^[0-9a-z]{26}$/', (string) $id)) {
            Storage::disk('local')->deleteDirectory('plans/'.$id);
        }
    }

    /**
     * Elimina i PDF che nessuna versione della scheda cita più.
     */
    public function prune(WorkoutPlan $plan): void
    {
        $referenced = $plan->referencedFileIds();

        foreach ($plan->files()->whereNotIn('id', $referenced)->get() as $file) {
            Storage::disk('local')->delete($file->path);
            $file->delete();
        }
    }

    /**
     * Un PDF vero: estensione, firma all'inizio, tipo MIME letto dal server e fine del file devono
     * tornare. Si rifiutano i PDF con JavaScript o comandi che aprono altri programmi.
     */
    public function isPdf(UploadedFile $file): bool
    {
        if (! $file->isValid() || strtolower($file->getClientOriginalExtension()) !== 'pdf') {
            return false;
        }

        $path = $file->getRealPath();
        $size = (int) filesize($path);
        $head = (string) file_get_contents($path, false, null, 0, 1024);
        $tail = (string) file_get_contents($path, false, null, max(0, $size - 2048));

        if (! str_starts_with($head, '%PDF-') || ! str_contains($tail, '%%EOF')) {
            return false;
        }

        if ((new \finfo(FILEINFO_MIME_TYPE))->file($path) !== self::MIME) {
            return false;
        }

        return ! $this->containsActiveContent($path);
    }

    private function containsActiveContent(string $path): bool
    {
        $handle = fopen($path, 'rb');
        $carry = '';

        try {
            while (! feof($handle)) {
                // Si tengono gli ultimi byte del blocco precedente, per non perdere una parola spezzata a metà.
                $chunk = $carry.fread($handle, 1024 * 1024);

                if (preg_match('#/(JavaScript|Launch|EmbeddedFile|RichMedia)#', $chunk) === 1) {
                    return true;
                }

                $carry = substr($chunk, -16);
            }
        } finally {
            fclose($handle);
        }

        return false;
    }

    private function record(WorkoutPlan $plan, string $id, string $path, string $name, User $by): WorkoutPlanFile
    {
        $record = new WorkoutPlanFile([
            'original_name' => $name,
            'path' => $path,
            'mime' => self::MIME,
            'size' => Storage::disk('local')->size($path),
            'uploaded_by' => $by->getKey(),
        ]);
        $record->id = $id;
        $plan->files()->save($record);

        return $record;
    }

    private function displayName(string $original): string
    {
        $base = Str::slug(pathinfo($original, PATHINFO_FILENAME)) ?: 'scheda';

        return Str::limit($base, 80, '').'.pdf';
    }
}
