<?php

namespace App\Services\Media;

use App\Models\Media;
use App\Models\User;
use App\Rules\ImageMaxPixels;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Decoders\FilePathImageDecoder;
use Intervention\Image\ImageManager;

/**
 * Le foto caricate dal pannello vengono decodificate e ricodificate dal server in WebP,
 * in tre larghezze, con un nome casuale. Il file originale non viene conservato: così
 * spariscono anche i dati EXIF (posizione GPS, modello del telefono) e qualunque contenuto
 * nascosto nel file.
 */
class ImageProcessor
{
    public const WIDTHS = [480, 960, 1600];

    /** Vale anche per le foto allegate alle schede (PlanFileStorage). */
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
        self::raiseMemoryLimit();

        $manager = ImageManager::gd(autoOrientation: true, decodeAnimation: false, strip: true);
        $image = $manager->read($file->getRealPath(), FilePathImageDecoder::class);

        $id = strtolower((string) Str::ulid());
        $disk = Storage::disk('media');
        $variants = [];

        $targets = array_unique(array_map(fn (int $w) => min($w, $image->width()), self::WIDTHS));

        foreach ($targets as $width) {
            $path = $id.'/'.$width.'.webp';
            $encoded = (clone $image)->scaleDown(width: $width)->toWebp(quality: 80);
            $disk->put($path, (string) $encoded);
            $variants[$width] = 'media/'.$path;
        }

        $media = new Media([
            'original_name' => Str::limit($this->safeName($file->getClientOriginalName()), 200, ''),
            'alt' => Str::limit(trim($alt), 250, ''),
            'width' => $image->width(),
            'height' => $image->height(),
            'variants' => $variants,
            'uploaded_by' => $by?->getKey(),
        ]);
        $media->id = $id;
        $media->save();

        $this->audit->log('media.uploaded', $media, $media->original_name, $by);

        return $media;
    }

    public function delete(Media $media): void
    {
        $id = $media->getKey();

        if (preg_match('/^[0-9a-z]{26}$/', $id)) {
            Storage::disk('media')->deleteDirectory($id);
        }

        $media->delete();
    }

    private function safeName(string $name): string
    {
        $base = pathinfo($name, PATHINFO_FILENAME);

        return trim(preg_replace('/[^\pL\pN ._-]+/u', '', $base)) ?: 'foto';
    }
}
