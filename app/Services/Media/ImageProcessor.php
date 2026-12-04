<?php

namespace App\Services\Media;

use App\Models\Media;
use App\Models\User;
use App\Rules\ImageMaxPixels;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Le foto caricate dal pannello vengono decodificate e ricodificate dal server in WebP,
 * in più larghezze (fino a 3200 px, per gli schermi grandi e ad alta densità), con un nome
 * casuale. Il file originale non viene conservato: così spariscono anche i dati EXIF
 * (posizione GPS, modello del telefono) e qualunque contenuto nascosto nel file.
 */
class ImageProcessor
{
    public const WIDTHS = [480, 960, 1600, 2400, 3200];

    /** Qualità WebP: sotto 80 le foto della palestra (ombre, ferro, pelle) mostrano blocchi. */
    public const QUALITY = 85;

    public const MAX_PIXELS = 30_000_000;

    public function __construct(private AuditLogger $audit) {}

    /**
     * GD tiene in memoria la foto decodificata (circa 4 byte per pixel) più le copie ridotte:
     * per una foto di 30 megapixel non bastano i 128 MB che molti hosting danno a PHP.
     */
    public static function raiseMemoryLimit(): void
    {
        $limit = trim((string) ini_get('memory_limit'));
        $bytes = (int) $limit * match (strtolower(substr($limit, -1))) {
            'g' => 1024 ** 3,
            'm' => 1024 ** 2,
            'k' => 1024,
            default => 1,
        };

        if ($limit !== '-1' && $bytes < 512 * 1024 ** 2) {
            @ini_set('memory_limit', '512M');
        }
    }

    /**
     * Whitelist di tipo e dimensione. "image" e "mimes" controllano il contenuto reale del file
     * (firma letta dal server), non l'estensione dichiarata.
     */
    public static function rules(bool $required = false): array
    {
        return [
            $required ? 'required' : 'nullable',
            'file',
            'image',
            'mimes:jpg,jpeg,png,webp',
            'extensions:jpg,jpeg,png,webp',
            'max:15360',
            new ImageMaxPixels(self::MAX_PIXELS),
        ];
    }

    public function store(UploadedFile $file, ?User $by, string $alt = ''): Media
    {
        $id = strtolower((string) Str::ulid());
        [$width, $height, $variants] = $this->encode($file, $id);

        $media = new Media([
            'original_name' => Str::limit($this->safeName($file->getClientOriginalName()), 200, ''),
            'alt' => Str::limit(trim($alt), 250, ''),
            'width' => $width,
            'height' => $height,
            'variants' => $variants,
            'uploaded_by' => $by?->getKey(),
        ]);
        $media->id = $id;
        $media->save();

        $this->audit->log('media.uploaded', $media, $media->original_name, $by);

        return $media;
    }

    /**
     * Sostituisce il file di una foto già usata nel sito: l'ID resta lo stesso, quindi pagine,
     * gallerie e allenatori mostrano subito la foto nuova. Le versioni nuove vanno in una cartella
     * nuova, così nessun browser o server tiene in cache quella vecchia.
     */
    public function replace(Media $media, UploadedFile $file, ?User $by): Media
    {
        $old = $this->directories($media);
        $directory = strtolower((string) Str::ulid());

        try {
            [$width, $height, $variants] = $this->encode($file, $directory);

            $media->forceFill([
                'original_name' => Str::limit($this->safeName($file->getClientOriginalName()), 200, ''),
                'width' => $width,
                'height' => $height,
                'variants' => $variants,
            ])->save();
        } catch (\Throwable $e) {
            // Niente cartelle orfane: la foto resta quella di prima.
            Storage::disk('media')->deleteDirectory($directory);

            throw $e;
        }

        foreach ($old as $directory) {
            Storage::disk('media')->deleteDirectory($directory);
        }

        $this->audit->log('media.replaced', $media, $media->original_name, $by);

        return $media;
    }

    /**
     * @return array{0: int, 1: int, 2: array<int, string>}
     */
    private function encode(UploadedFile $file, string $directory): array
    {
        self::raiseMemoryLimit();

        $manager = new ImageManager(Driver::class, autoOrientation: true, decodeAnimation: false, strip: true);
        $image = $manager->decodePath($file->getRealPath());

        $disk = Storage::disk('media');
        $variants = [];

        // Mai più larga dell'originale: una foto piccola non diventa più nitida ingrandendola.
        $targets = array_unique(array_map(fn (int $w) => min($w, $image->width()), self::WIDTHS));

        foreach ($targets as $width) {
            $path = $directory.'/'.$width.'.webp';
            $encoded = (clone $image)->scaleDown(width: $width)->encodeUsingFormat(Format::WEBP, quality: self::QUALITY);
            $disk->put($path, (string) $encoded);
            $variants[$width] = 'media/'.$path;
        }

        return [$image->width(), $image->height(), $variants];
    }

    /**
     * Cartelle che contengono i file della foto: quella con il suo ID e, dopo una sostituzione,
     * quella indicata dalle sue versioni.
     *
     * @return array<int, string>
     */
    public function directories(Media $media): array
    {
        $directories = [$media->getKey()];

        foreach ((array) $media->variants as $path) {
            if (is_string($path) && preg_match('#^media/([0-9a-z]{26})/\d+\.webp$#', $path, $match)) {
                $directories[] = $match[1];
            }
        }

        return array_values(array_unique(array_filter($directories, fn ($dir) => is_string($dir) && preg_match('/^[0-9a-z]{26}$/', $dir))));
    }

    /**
     * @param  array<int, string>  $directories  cartelle date da directories()
     */
    public function deleteDirectories(array $directories): void
    {
        foreach ($directories as $directory) {
            if (is_string($directory) && preg_match('/^[0-9a-z]{26}$/', $directory)) {
                Storage::disk('media')->deleteDirectory($directory);
            }
        }
    }

    public function delete(Media $media): void
    {
        foreach ($this->directories($media) as $directory) {
            Storage::disk('media')->deleteDirectory($directory);
        }

        $media->delete();
    }

    private function safeName(string $name): string
    {
        $base = pathinfo($name, PATHINFO_FILENAME);

        return trim(preg_replace('/[^\pL\pN ._-]+/u', '', $base)) ?: 'foto';
    }
}
