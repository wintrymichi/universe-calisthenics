<?php

namespace App\Models;

use App\Content\Documents;
use App\Models\Concerns\HasDrafts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Un contenuto modificabile dal pannello: una pagina ("page:{slug}") o un documento di dati ("data:...").
 */
class ContentEntry extends Model
{
    use HasDrafts;

    public const TYPE_PAGE = 'page';

    public const TYPE_DATA = 'data';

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

    public static function pageKey(string $slug): string
    {
        return 'page:'.$slug;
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

    public function isPage(): bool
    {
        return $this->type === self::TYPE_PAGE;
    }

    public function slug(): ?string
    {
        return $this->isPage() ? Str::after($this->key, 'page:') : null;
    }

    /**
     * Nome con cui il contenuto compare nel pannello e nel registro.
     */
    public function label(): string
    {
        if ($this->isPage()) {
            return 'Pagina «'.($this->working()['meta']['titolo'] ?? $this->slug()).'»';
        }

        foreach (Documents::collections() as $collection) {
            if ($collection['key'] === $this->key) {
                return $collection['label'];
            }
        }

        return $this->key === Documents::SETTINGS ? 'Contatti e impostazioni' : $this->key;
    }

    /**
     * La schermata del pannello in cui si modifica questo contenuto.
     */
    public function editUrl(): string
    {
        if ($this->isPage()) {
            return route('admin.pages.edit', $this->slug());
        }

        foreach (Documents::collections() as $slug => $collection) {
            if ($collection['key'] === $this->key) {
                return route('admin.collections.index', $slug);
            }
        }

        return route('admin.settings.edit');
    }

    /**
     * La pagina del sito dove si vede questo contenuto, per l'anteprima.
     */
    public function previewPath(): string
    {
        if ($this->isPage()) {
            return $this->slug() === 'home' ? '/' : '/'.$this->slug();
        }

        return match ($this->key) {
            Documents::PLANS => '/abbonamenti',
            Documents::SCHEDULE => '/orari',
            Documents::SETTINGS => '/contatti',
            default => '/',
        };
    }
}
