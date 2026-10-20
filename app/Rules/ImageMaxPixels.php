<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Limite ai megapixel: un'immagine piccola come file ma enorme da decomprimere
 * esaurirebbe la memoria del server durante il ridimensionamento.
 */
class ImageMaxPixels implements ValidationRule
{
    public function __construct(private int $maxPixels) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            return;
        }

        $size = @getimagesize($value->getRealPath());

        if ($size === false) {
            $fail('Il file di :attribute non è un\'immagine leggibile.');

            return;
        }

        if ($size[0] * $size[1] > $this->maxPixels) {
            $fail('La foto di :attribute è troppo grande (massimo '.intdiv($this->maxPixels, 1_000_000).' megapixel). Riducila e riprova.');
        }
    }
}
