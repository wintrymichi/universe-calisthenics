<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un messaggio arrivato dal modulo di contatto del sito.
 */
class ContactMessage extends Model
{
    /**
     * Le voci di «Interesse» del vecchio modulo, nello stesso ordine.
     */
    public const INTERESTS = [
        'informazioni' => 'Informazioni generali',
        'prova' => 'Lezione di prova',
        'abbonamento' => 'Abbonamento',
        'personal' => 'Personal training',
        'eventi' => 'Eventi e workshop',
        'altro' => 'Altro',
    ];

    protected $fillable = ['name', 'email', 'phone', 'interest', 'subject', 'message'];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }

    public function reader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by');
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function interestLabel(): string
    {
        return self::INTERESTS[$this->interest] ?? $this->interest;
    }

    /**
     * Oggetto scritto da chi manda il messaggio, oppure la voce di «Interesse».
     */
    public function title(): string
    {
        return $this->subject ?: $this->interestLabel();
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }
}
