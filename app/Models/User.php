<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    use HasFactory, HasUlids, Notifiable, TwoFactorAuthenticatable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_CLIENT = 'client';

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'role',
        'password',
        'is_active',
        'must_change_password',
        'temporary_password_expires_at',
    ];

    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'temporary_password_expires_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            $user->email = mb_strtolower(trim($user->email));
        });
    }

    /**
     * L'account con questa email, identica carattere per carattere. MySQL e MariaDB confrontano il
     * testo senza badare ad accenti e larghezza dei caratteri (michéle@ troverebbe michele@): una
     * variante non deve aprire l'account, né aggirare i suoi limiti ai tentativi con limiti suoi.
     */
    public static function findByEmail(string $email): ?self
    {
        $email = mb_strtolower(trim($email));
        $user = static::query()->where('email', $email)->first();

        return $user !== null && hash_equals($user->email, $email) ? $user : null;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isClient(): bool
    {
        return $this->role === self::ROLE_CLIENT;
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function hasConfirmedTwoFactor(): bool
    {
        return ! is_null($this->two_factor_secret) && ! is_null($this->two_factor_confirmed_at);
    }

    public function temporaryPasswordExpired(): bool
    {
        return $this->must_change_password
            && $this->temporary_password_expires_at !== null
            && $this->temporary_password_expires_at->isPast();
    }

    public function workoutPlans(): HasMany
    {
        return $this->hasMany(WorkoutPlan::class, 'client_id');
    }

    /**
     * Abbonamenti del cliente, dal più recente.
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class, 'client_id')->orderByDesc('starts_on')->orderByDesc('created_at');
    }

    public function scopeClients(Builder $query): void
    {
        $query->where('role', self::ROLE_CLIENT);
    }

    public function scopeAdmins(Builder $query): void
    {
        $query->where('role', self::ROLE_ADMIN);
    }

    /**
     * Il "ricordami" è disattivato: la sessione deve scadere per inattività.
     */
    public function getRememberTokenName()
    {
        return '';
    }

    /**
     * Link di reset password: email con testo italiano e scadenza breve.
     */
    public function sendPasswordResetNotification($token): void
    {
        // A un account disattivato non arriva nulla; la risposta sul sito resta la stessa.
        if ($this->is_active) {
            $this->notify(new ResetPasswordNotification($token));
        }
    }
}
