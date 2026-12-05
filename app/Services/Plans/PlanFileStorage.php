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

    // Quanto si decomprime al massimo, in tutto, per controllare un PDF. Le immagini non si
    // decomprimono (sono solo pixel): il resto, nei PDF veri, resta molto sotto.
    private const MAX_INFLATED_BYTES = 32 * 1024 * 1024;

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

    /**
     * Cerca azioni pericolose nel PDF: nel testo del file e dentro i flussi compressi (gli "object
     * stream" possono nascondere dizionari interi). I nomi PDF ammettono caratteri scritti in
     * esadecimale (/Java#53cript = /JavaScript): si decodificano prima di cercare.
     */
    private function containsActiveContent(string $path): bool
    {
        $content = (string) file_get_contents($path);

        if ($this->hasActiveName($content)) {
            return true;
        }

        $budget = self::MAX_INFLATED_BYTES;
        $offset = 0;

        while (preg_match('/stream\r?\n/', $content, $match, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $match[0][1] + strlen($match[0][0]);
            $end = strpos($content, 'endstream', $start);
            if ($end === false) {
                break;
            }
            $offset = $end + 9;

            $kind = $this->streamKind(substr($content, max(0, $match[0][1] - 4096), min(4096, $match[0][1])));

            if ($kind === 'image') {
                continue;
            }

            // Un flusso di oggetti (ObjStm) che non si riesce a leggere per intero si rifiuta.
            if ($kind === 'unreadable') {
                return true;
            }

            $inflated = $this->inflate(substr($content, $start, $end - $start), $budget, $complete);

            // Un flusso di oggetti si controlla solo se si decomprime fino alla fine.
            if ($kind === 'objects-flate' && ($inflated === null || ! $complete)) {
                return true;
            }

            // Troppi dati una volta decompressi: un file costruito per non farsi controllare.
            if ($inflated === false) {
                return true;
            }
            if ($inflated !== null && $this->hasActiveName($inflated)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Che cosa contiene un flusso, dal suo dizionario (i byte prima di "stream"):
     * - "image": un'immagine, solo pixel, che non serve decomprimere;
     * - "objects-flate": un flusso di oggetti compresso con FlateDecode semplice, da controllare decompresso;
     * - "unreadable": un flusso di oggetti con altri filtri o parametri, che qui non si decodifica;
     * - "other": tutto il resto, che si controlla decompresso se si riesce.
     * Nel dubbio si sceglie la strada più prudente: un'immagine si salta solo se il dizionario è
     * semplice (niente stringhe né commenti, che potrebbero nascondere l'inizio vero dell'oggetto).
     */
    private function streamKind(string $before): string
    {
        $dictionary = null;
        if (preg_match_all('/(?:^|[\s>])\d+\s+\d+\s+obj(?![A-Za-z0-9])/', $before, $headers, PREG_OFFSET_CAPTURE) > 0) {
            $last = end($headers[0]);
            $dictionary = $this->decodeNames(substr($before, $last[1]));
        }

        // Senza l'inizio dell'oggetto si guarda tutto quello che c'è prima.
        $text = $dictionary ?? $this->decodeNames($before);

        // Filtro, parametri o tipo scritti in un altro oggetto (/Filter 7 0 R): qui non si possono leggere.
        if (preg_match('#/(Filter|DecodeParms|Type)\s*\d+\s+\d+\s+R(?![A-Za-z0-9])#', $text) === 1) {
            return 'unreadable';
        }

        // Un flusso di oggetti si riconosce da /Type /ObjStm, ma i lettori lo trovano anche senza
        // (dalla tabella xref): bastano /N e /First, che ha solo lui.
        $objects = preg_match('#/ObjStm(?![A-Za-z0-9])#', $text) === 1
            || (preg_match('#/N(?![A-Za-z0-9])#', $text) === 1 && preg_match('#/First(?![A-Za-z0-9])#', $text) === 1);

        if ($objects) {
            $filter = preg_match('#/Filter\s*(\[[^\]]*\]|/[A-Za-z0-9]+)#', $text, $found) === 1
                ? preg_replace('/\s+/', '', trim($found[1], '[]'))
                : '';

            if ($filter === '') {
                return str_contains($text, '/DecodeParms') ? 'unreadable' : 'other';
            }

            return $filter === '/FlateDecode' && ! str_contains($text, '/DecodeParms') ? 'objects-flate' : 'unreadable';
        }

        $simple = $dictionary !== null && ! str_contains($dictionary, '(') && ! str_contains($dictionary, '%');

        return $simple && preg_match('#/Subtype\s*/Image(?![A-Za-z0-9])#', $dictionary) === 1 ? 'image' : 'other';
    }

    private function hasActiveName(string $data): bool
    {
        return preg_match('#/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|SubmitForm|ImportData)(?![A-Za-z0-9])#', $this->decodeNames($data)) === 1;
    }

    private function decodeNames(string $data): string
    {
        return preg_replace_callback('/#([0-9A-Fa-f]{2})/', fn (array $m) => chr(hexdec($m[1])), $data);
    }

    /**
     * Decomprime un flusso FlateDecode. Null se non è compresso così (per esempio una foto JPEG);
     * false se supera i byte che restano da controllare.
     */
    private function inflate(string $data, int &$budget, ?bool &$complete = null): string|false|null
    {
        $context = @inflate_init(ZLIB_ENCODING_DEFLATE);
        $out = '';
        $complete = false;

        foreach (str_split($data, 65536) as $chunk) {
            $part = @inflate_add($context, $chunk, ZLIB_SYNC_FLUSH);
            if ($part === false) {
                return $out === '' ? null : $out;
            }

            $out .= $part;
            if (strlen($out) > $budget) {
                return false;
            }
            if (inflate_get_status($context) === ZLIB_STREAM_END) {
                $complete = true;
                break;
            }
        }

        $budget -= strlen($out);

        return $out === '' ? null : $out;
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
