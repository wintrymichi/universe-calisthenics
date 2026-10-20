<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentEntry extends Model
{
    protected $fillable = ['key', 'type', 'draft', 'published'];

    protected function casts(): array
    {
        return [
            'draft' => 'array',
            'published' => 'array',
            'draft_updated_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ContentRevision::class)->orderByDesc('published_at')->orderByDesc('id');
    }

    public function draftAuthor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'draft_updated_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function hasDraft(): bool
    {
        return $this->draft !== null;
    }

    /**
     * Quello che l'amministratore sta modificando: la bozza se c'è, altrimenti la versione pubblicata.
     */
    public function working(): array
    {
        return $this->draft ?? $this->published ?? [];
    }
}
