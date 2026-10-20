<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Bozza, versione pubblicata e versioni precedenti, per i contenuti del sito e per le schede.
 * Il pubblico (o il cliente) vede solo "published"; ogni pubblicazione salva una revisione
 * che si può ripristinare come bozza.
 */
trait HasDrafts
{
    public const KEEP_REVISIONS = 50;

    abstract public function revisions(): HasMany;

    public function hasDraft(): bool
    {
        return $this->draft !== null;
    }

    public function isPublished(): bool
    {
        return $this->published !== null;
    }

    /**
     * Quello che l'amministratore sta modificando: la bozza se c'è, altrimenti la versione pubblicata.
     */
    public function working(): array
    {
        return $this->draft ?? $this->published ?? [];
    }

    public function saveDraft(array $data, ?User $by = null): void
    {
        $this->forceFill([
            'draft' => $data,
            'draft_updated_at' => now(),
            'draft_updated_by' => $by?->getKey(),
        ])->save();
    }

    public function publish(User $by): void
    {
        $data = $this->draft ?? $this->published;

        if ($data === null) {
            return;
        }

        DB::transaction(function () use ($data, $by) {
            $this->forceFill([
                'published' => $data,
                'published_at' => now(),
                'published_by' => $by->getKey(),
                'draft' => null,
                'draft_updated_at' => null,
                'draft_updated_by' => null,
            ])->save();

            $this->revisions()->create([
                'data' => $data,
                'published_by' => $by->getKey(),
                'published_at' => now(),
            ]);

            $this->pruneRevisions();
        });
    }

    public function discardDraft(): void
    {
        $this->forceFill([
            'draft' => null,
            'draft_updated_at' => null,
            'draft_updated_by' => null,
        ])->save();
    }

    /**
     * Una versione precedente torna come bozza: si controlla in anteprima e poi si pubblica.
     */
    public function restoreRevision(Model $revision, User $by): void
    {
        $this->saveDraft($revision->data, $by);
    }

    protected function pruneRevisions(): void
    {
        $relation = $this->revisions();
        $keep = $relation->limit(self::KEEP_REVISIONS)->pluck('id');

        $relation->getRelated()->newQuery()
            ->where($relation->getForeignKeyName(), $this->getKey())
            ->whereNotIn('id', $keep)
            ->delete();
    }
}
