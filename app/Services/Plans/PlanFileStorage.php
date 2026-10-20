<?php

namespace App\Services\Plans;

use App\Models\User;
use App\Models\WorkoutPlan;
use App\Models\WorkoutPlanFile;
use App\Services\Media\ImageProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Decoders\FilePathImageDecoder;
use Intervention\Image\ImageManager;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Allegati delle schede (PDF, Excel, foto). Si accettano solo questi tipi, controllando il
 * contenuto reale del file; vengono rinominati con un ID casuale e salvati nel disco privato
 * (storage/app/private), fuori dalla cartella pubblica: si scaricano solo passando dai controller
 * che verificano i permessi.
 */
class PlanFileStorage
{
    public const MAX_KB = 15360;

    public const TYPES = [
        'pdf' => 'application/pdf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    public const MAX_FILES = 20;

    public static function rules(bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'max:'.self::MAX_KB, 'extensions:pdf,xlsx,jpg,jpeg,png,webp'];
    }

    public function store(WorkoutPlan $plan, UploadedFile $file, User $by): WorkoutPlanFile
    {
        $type = $this->detect($file);

        if ($type === null) {
            throw ValidationException::withMessages([
                'new_file' => 'Il file non è un PDF, un Excel (.xlsx) o una foto valida.',
            ]);
        }

        $id = strtolower((string) Str::ulid());
        $path = 'plans/'.$plan->getKey().'/'.$id.'.'.$type;

        if (str_starts_with(self::TYPES[$type], 'image/')) {
            // Le foto vengono ricodificate: spariscono i dati EXIF (per esempio la posizione GPS).
            ImageProcessor::raiseMemoryLimit();
            $image = ImageManager::gd(autoOrientation: true, decodeAnimation: false, strip: true)
                ->read($file->getRealPath(), FilePathImageDecoder::class)
                ->scaleDown(width: 2400);
            Storage::disk('local')->put($path, (string) $image->encodeByExtension($type, quality: 85));
        } else {
            Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));
        }

        $record = new WorkoutPlanFile([
            'original_name' => $this->displayName($file->getClientOriginalName(), $type),
            'path' => $path,
            'mime' => self::TYPES[$type],
            'size' => Storage::disk('local')->size($path),
            'uploaded_by' => $by->getKey(),
        ]);
        $record->id = $id;
        $plan->files()->save($record);

        return $record;
    }

    /**
     * Download con header che impediscono al browser di interpretare il file come pagina.
     */
    public function download(WorkoutPlanFile $file): StreamedResponse
    {
        return Storage::disk('local')->download($file->path, $file->original_name, [
            'Content-Type' => $file->mime,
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
     * Elimina gli allegati che nessuna versione della scheda cita più.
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
     * Riconosce il tipo dal contenuto: firma del file, tipo MIME letto dal server ed estensione devono coincidere.
     */
    public function detect(UploadedFile $file): ?string
    {
        if (! $file->isValid()) {
            return null;
        }

        $path = $file->getRealPath();
        $extension = strtolower($file->getClientOriginalExtension());
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $head = (string) file_get_contents($path, false, null, 0, 8);

        return match (true) {
            $extension === 'pdf' => str_starts_with($head, '%PDF-') && $mime === 'application/pdf' ? 'pdf' : null,
            $extension === 'xlsx' => str_starts_with($head, "PK\x03\x04") && $this->isXlsx($path) ? 'xlsx' : null,
            in_array($extension, ['jpg', 'png', 'webp'], true) => $this->isImage($path, $extension, $mime) ? $extension : null,
            default => null,
        };
    }

    private function isImage(string $path, string $extension, string $mime): bool
    {
        $info = @getimagesize($path);

        return $info !== false
            && $mime === self::TYPES[$extension]
            && ($info['mime'] ?? null) === self::TYPES[$extension]
            && $info[0] * $info[1] <= ImageProcessor::MAX_PIXELS;
    }

    /**
     * Un .xlsx è un archivio ZIP con una struttura precisa. Si rifiutano macro e archivi
     * che decompressi diventerebbero enormi.
     */
    private function isXlsx(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName('xl/workbook.xml') === false) {
                return false;
            }

            $total = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = strtolower((string) ($stat['name'] ?? ''));

                if (str_ends_with($name, 'vbaproject.bin') || str_contains($name, '..')) {
                    return false;
                }

                $total += (int) ($stat['size'] ?? 0);
            }

            return $total <= 100 * 1024 * 1024;
        } finally {
            $zip->close();
        }
    }

    private function displayName(string $original, string $type): string
    {
        $base = Str::slug(pathinfo($original, PATHINFO_FILENAME)) ?: 'allegato';

        return Str::limit($base, 80, '').'.'.$type;
    }
}
