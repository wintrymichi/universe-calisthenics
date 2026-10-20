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

    public function srcset(): string
    {
        return collect($this->variants)
            ->map(fn ($path, $width) => asset($path).' '.$width.'w')
            ->implode(', ');
    }
}
