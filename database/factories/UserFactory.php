<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

/**
 * Utenti per i test e per i dati di prova in locale. Nessuna password fissa:
 * chi ne ha bisogno in un test la passa esplicitamente.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'role' => User::ROLE_CLIENT,
            'password' => static::$password ??= Hash::make(Str::password(24)),
            'is_active' => true,
            'must_change_password' => false,
            'temporary_password_expires_at' => null,
        ];
    }

    public function client(): static
    {
        return $this->state(['role' => User::ROLE_CLIENT]);
    }

    /**
     * Amministratore con la 2FA già attiva, pronto per usare il pannello.
     */
    public function admin(): static
    {
        return $this->state(['role' => User::ROLE_ADMIN])->withTwoFactor();
    }

    public function withTwoFactor(?string $secret = null): static
    {
        return $this->state(fn () => [
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret ?? app(Google2FA::class)->generateSecretKey()),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(
                Collection::times(8, fn () => Str::random(10).'-'.Str::random(10))->all()
            )),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function withoutTwoFactor(): static
    {
        return $this->state([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    /**
     * Primo accesso ancora da fare, con la password temporanea valida per qualche giorno.
     */
    public function mustChangePassword(): static
    {
        return $this->state([
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addDays(7),
        ]);
    }
}
