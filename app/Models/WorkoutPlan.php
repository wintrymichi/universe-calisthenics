<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class WorkoutPlan extends Model
{
    use HasUlids;

    protected $fillable = ['client_id', 'draft', 'published'];

    protected function casts(): array
    {
        return [
            'draft' => 'array',
            'published' => 'array',
            'draft_updated_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(WorkoutPlanRevision::class)->orderByDesc('published_at')->orderByDesc('id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(WorkoutPlanFile::class);
    }

    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published');
    }

    public function hasDraft(): bool
    {
        return $this->draft !== null;
    }

    public function working(): array
    {
        return $this->draft ?? $this->published ?? [];
    }

    public function title(): string
    {
        return (string) ($this->working()['title'] ?? 'Scheda senza titolo');
    }

    /**
     * Data da cui vale la versione pubblicata, usata per ordinare lo storico del cliente.
     */
    public function publishedStartsOn(): ?Carbon
    {
        $date = $this->published['starts_on'] ?? null;

        return $date ? Carbon::parse($date) : null;
    }

    public function publishedEndsOn(): ?Carbon
    {
        $date = $this->published['ends_on'] ?? null;

        return $date ? Carbon::parse($date) : null;
    }

    /**
     * Gli allegati citati nella versione pubblicata: solo questi può scaricarli il cliente.
     */
    public function publishedFileIds(): array
    {
        return array_values($this->published['files'] ?? []);
    }
}
