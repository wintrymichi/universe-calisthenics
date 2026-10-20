<?php

namespace App\Models;

use App\Models\Concerns\HasDrafts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Scheda di allenamento di un cliente. Il cliente vede solo la versione pubblicata.
 */
class WorkoutPlan extends Model
{
    use HasDrafts, HasUlids;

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

    public function draftAuthor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'draft_updated_by');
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

    public function title(): string
    {
        return (string) ($this->working()['title'] ?? 'Scheda senza titolo');
    }

    public function publishedTitle(): string
    {
        return (string) ($this->published['title'] ?? 'Scheda');
    }

    public function publishedStartsOn(): ?Carbon
    {
        return self::date($this->published['starts_on'] ?? null);
    }

    public function publishedEndsOn(): ?Carbon
    {
        return self::date($this->published['ends_on'] ?? null);
    }

    /**
     * Vale oggi: iniziata (o senza data di inizio) e non ancora finita (o senza data di fine).
     */
    public function isCurrent(?Carbon $today = null): bool
    {
        $today ??= today();
        $start = $this->publishedStartsOn();
        $end = $this->publishedEndsOn();

        return (! $start || $start->lte($today)) && (! $end || $end->gte($today));
    }

    /**
     * Gli allegati citati nella versione pubblicata: solo questi può scaricarli il cliente.
     *
     * @return array<int, string>
     */
    public function publishedFileIds(): array
    {
        return array_values(array_filter((array) ($this->published['files'] ?? []), 'is_string'));
    }

    /**
     * Gli allegati citati dalla bozza, dalla versione pubblicata o da una versione precedente.
     *
     * @return array<int, string>
     */
    public function referencedFileIds(): array
    {
        $ids = array_merge(
            (array) ($this->draft['files'] ?? []),
            (array) ($this->published['files'] ?? []),
        );

        foreach ($this->revisions()->pluck('data') as $data) {
            $data = is_array($data) ? $data : (json_decode((string) $data, true) ?: []);
            $ids = array_merge($ids, (array) ($data['files'] ?? []));
        }

        return array_values(array_unique(array_filter($ids, 'is_string')));
    }

    private static function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
    }
}
