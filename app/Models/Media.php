<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Media extends Model
{
    use HasUlids;

    protected $table = 'media';

    protected $fillable = ['original_name', 'alt', 'width', 'height', 'variants', 'uploaded_by'];

    protected function casts(): array
    {
        return [
            'variants' => 'array',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * URL della variante più vicina alla larghezza richiesta.
     */
    public function url(int $width = 960): string
    {
        $variants = collect($this->variants)->sortKeys();
        $path = $variants->first(fn ($p, $w) => (int) $w >= $width) ?? $variants->last();

        return asset($path);
    }

    /**
     * Versioni per il browser. Con $minWidth si escludono quelle più strette: il browser non può
     * scegliere una versione piccola (e sfocata) per una foto grande. Se nessuna è abbastanza
     * larga resta la più larga che c'è.
     */
    public function srcset(int $minWidth = 0): string
    {
        $variants = collect($this->variants)->sortKeys();
        $wide = $variants->filter(fn ($path, $width) => (int) $width >= $minWidth);

        return ($wide->isEmpty() ? $variants->slice(-1, 1, true) : $wide)
            ->map(fn ($path, $width) => asset($path).' '.$width.'w')
            ->implode(', ');
    }

    /**
     * Larghezze delle versioni salvate, dalla più piccola.
     *
     * @return array<int, int>
     */
    public function widths(): array
    {
        return collect($this->variants)->keys()->map(fn ($width) => (int) $width)->sort()->values()->all();
    }
}
