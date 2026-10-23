<?php

namespace App\Models;

use App\Support\Format;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Abbonamento di un cliente. Due tipi: a entrate (un numero di ingressi, con o senza scadenza)
 * e a tempo (dal… al…). Il piano si sceglie dall'elenco «Abbonamenti» del sito; numero di entrate
 * e date li decide la palestra: quando cambiano gli abbonamenti offerti non serve toccare il codice.
 */
class Membership extends Model
{
    use HasUlids;

    public const KIND_ENTRIES = 'entries';

    public const KIND_PERIOD = 'period';

    public const KINDS = [
        self::KIND_ENTRIES => 'A entrate',
        self::KIND_PERIOD => 'A tempo',
    ];

    public const STATUS_UPCOMING = 'upcoming';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_USED_UP = 'used_up';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = ['kind', 'plan_id', 'name', 'entries_total', 'starts_on', 'ends_on', 'created_by'];

    protected function casts(): array
    {
        return [
            'entries_total' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    /**
     * Le entrate usate, dalla più recente.
     */
    public function entries(): HasMany
    {
        return $this->hasMany(MembershipEntry::class)->orderByDesc('used_on')->orderByDesc('id');
    }

    /**
     * L'abbonamento da mostrare: l'ultimo già iniziato; se nessuno è iniziato, il primo che inizierà.
     *
     * @param  Collection<int, Membership>  $memberships
     */
    public static function pickCurrent(Collection $memberships): ?self
    {
        $today = Carbon::today();
        [$started, $upcoming] = $memberships->partition(fn (self $membership) => $membership->starts_on->lte($today));

        return $started->sortByDesc(fn (self $membership) => $membership->starts_on->format('Y-m-d').'|'.$membership->created_at?->format('YmdHis'))->first()
            ?? $upcoming->sortBy(fn (self $membership) => $membership->starts_on->format('Y-m-d'))->first();
    }

    public function isEntries(): bool
    {
        return $this->kind === self::KIND_ENTRIES;
    }

    public function isPeriod(): bool
    {
        return $this->kind === self::KIND_PERIOD;
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    /**
     * Il nome del piano com'era quando l'abbonamento è stato assegnato.
     */
    public function title(): string
    {
        return (string) $this->name;
    }

    public function entriesUsed(): int
    {
        if (! $this->isEntries()) {
            return 0;
        }

        return match (true) {
            $this->relationLoaded('entries') => $this->entries->count(),
            isset($this->entries_count) => (int) $this->entries_count,
            default => $this->entries()->count(),
        };
    }

    public function entriesLeft(): int
    {
        return max(0, (int) $this->entries_total - $this->entriesUsed());
    }

    public function status(): string
    {
        $today = Carbon::today();

        return match (true) {
            $this->starts_on->gt($today) => self::STATUS_UPCOMING,
            $this->ends_on !== null && $this->ends_on->lt($today) => self::STATUS_EXPIRED,
            $this->isEntries() && $this->entriesLeft() === 0 => self::STATUS_USED_UP,
            default => self::STATUS_ACTIVE,
        };
    }

    public function isActive(): bool
    {
        return $this->status() === self::STATUS_ACTIVE;
    }

    /**
     * Giorni che restano fino alla scadenza compresa (0 = scade oggi); null senza scadenza.
     */
    public function daysLeft(): ?int
    {
        return $this->ends_on ? (int) Carbon::today()->diffInDays($this->ends_on, false) : null;
    }

    /**
     * Lo stato in poche parole, per gli elenchi: «13 entrate su 20», «Fino al 30.09.2027», «Scaduto il …».
     */
    public function summary(): string
    {
        return match ($this->status()) {
            self::STATUS_UPCOMING => 'Inizia il '.Format::date($this->starts_on),
            self::STATUS_EXPIRED => 'Scaduto il '.Format::date($this->ends_on),
            self::STATUS_USED_UP => 'Entrate finite',
            default => $this->isEntries()
                ? $this->entriesLeft().' '.($this->entriesLeft() === 1 ? 'entrata' : 'entrate').' su '.$this->entries_total
                : 'Fino al '.Format::date($this->ends_on),
        };
    }

    /**
     * «mancano 12 giorni», «manca 1 giorno», «scade oggi»; vuoto senza scadenza o se è già scaduto.
     */
    public function daysLeftText(): string
    {
        $days = $this->daysLeft();

        return match (true) {
            $days === null || $days < 0 => '',
            $days === 0 => 'scade oggi',
            $days === 1 => 'manca 1 giorno',
            default => 'mancano '.$days.' giorni',
        };
    }
}
