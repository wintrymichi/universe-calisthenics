<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\LoginThrottle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'una-password-lunga-123';

    public function test_password_is_stored_with_argon2id_and_never_in_clear(): void
    {
        $user = $this->client(['password' => self::PASSWORD]);

        $hash = $user->getRawOriginal('password');
        $this->assertNotSame(self::PASSWORD, $hash);
        $this->assertSame('argon2id', password_get_info($hash)['algoName']);
        $this->assertTrue(Hash::check(self::PASSWORD, $hash));
    }

    public function test_client_logs_in_and_session_id_changes(): void
    {
        $this->client(['email' => 'lara@example.test', 'password' => self::PASSWORD]);

        $this->get('/accedi')->assertOk();
        $before = session()->getId();

        $this->post('/accedi', ['email' => 'Lara@Example.test ', 'password' => self::PASSWORD])
            ->assertRedirect(route('client.plans.index'));

        $this->assertAuthenticated();
        $this->assertNotSame($before, session()->getId());
    }

    public function test_wrong_password_and_unknown_email_get_the_same_generic_message(): void
    {
        $this->client(['email' => 'lara@example.test', 'password' => self::PASSWORD]);

        $wrongPassword = $this->from('/accedi')->post('/accedi', ['email' => 'lara@example.test', 'password' => 'sbagliata-sbagliata']);
        $wrongPassword->assertRedirect('/accedi')->assertSessionHasErrors(['email' => 'Credenziali non valide.']);

        $unknown = $this->from('/accedi')->post('/accedi', ['email' => 'nessuno@example.test', 'password' => 'sbagliata-sbagliata']);
        $unknown->assertRedirect('/accedi')->assertSessionHasErrors(['email' => 'Credenziali non valide.']);

        $this->assertGuest();
    }

    public function test_inactive_account_and_expired_temporary_password_cannot_log_in(): void
    {
        $this->client(['email' => 'spento@example.test', 'password' => self::PASSWORD, 'is_active' => false]);
        $this->client([
            'email' => 'scaduto@example.test',
            'password' => self::PASSWORD,
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->subDay(),
        ]);

        foreach (['spento@example.test', 'scaduto@example.test'] as $email) {
            $this->from('/accedi')->post('/accedi', ['email' => $email, 'password' => self::PASSWORD])
                ->assertSessionHasErrors(['email' => 'Credenziali non valide.']);
            $this->assertGuest();
        }
    }

    public function test_login_attempts_are_limited_per_account_and_ip(): void
    {
        $this->client(['email' => 'lara@example.test', 'password' => self::PASSWORD]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/accedi', ['email' => 'lara@example.test', 'password' => 'sbagliata-'.$i]);
        }

        // Anche con la password giusta, il sesto tentativo è bloccato.
        $this->from('/accedi')->post('/accedi', ['email' => 'lara@example.test', 'password' => self::PASSWORD])
            ->assertRedirect('/accedi')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertTrue(AuditLog::where('event', 'login.throttled')->exists());
    }

    public function test_login_attempts_are_limited_per_account_from_any_ip(): void
    {
        $this->client(['email' => 'lara@example.test', 'password' => self::PASSWORD]);

        for ($i = 0; $i < 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($i + 1)])
                ->post('/accedi', ['email' => 'lara@example.test', 'password' => 'sbagliata-'.$i]);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post('/accedi', ['email' => 'lara@example.test', 'password' => self::PASSWORD]);
        $this->assertGuest();

        // Il blocco dura 15 minuti.
        $this->travel(16)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post('/accedi', ['email' => 'lara@example.test', 'password' => self::PASSWORD]);
        $this->assertAuthenticated();
    }

    public function test_a_new_password_from_the_gym_or_the_email_link_lifts_the_account_block(): void
    {
        $lara = $this->client(['email' => 'lara@example.test', 'password' => self::PASSWORD]);
        $lock = function () {
            for ($i = 0; $i < 10; $i++) {
                $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($i + 1)])
                    ->post('/accedi', ['email' => 'lara@example.test', 'password' => 'sbagliata-'.$i]);
            }
        };

        // La palestra le dà una password temporanea: entra subito, senza aspettare 15 minuti.
        $lock();
        $this->actingAsAdmin();
        $temporary = $this->post(route('admin.clients.password', $lara))->assertRedirect()->baseResponse->getSession()->get('temporary_password');
        auth()->guard('web')->logout();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post('/accedi', ['email' => 'lara@example.test', 'password' => $temporary]);
        $this->assertAuthenticatedAs($lara);
        auth()->guard('web')->logout();

        // Con il link dell'email sceglie una password nuova: anche così il blocco si toglie.
        $lock();
        $token = Password::broker()->createToken($lara->fresh());
        $this->post(route('password.update'), [
            'token' => $token, 'email' => 'lara@example.test',
            'password' => 'nuova-password-lunga-456', 'password_confirmation' => 'nuova-password-lunga-456',
        ])->assertRedirect(route('login'));
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.2'])
            ->post('/accedi', ['email' => 'lara@example.test', 'password' => 'nuova-password-lunga-456']);
        $this->assertAuthenticatedAs($lara);
    }

    public function test_a_variant_of_the_email_with_accents_or_wide_letters_does_not_log_in(): void
    {
        // MySQL e MariaDB troverebbero l'account anche con queste varianti, ognuna con un suo limite
        // ai tentativi: il test conta soprattutto nella CI su MariaDB.
        $this->client(['email' => 'michele@example.test', 'password' => self::PASSWORD]);

        foreach (['michéle@example.test', 'mìchele@example.test', 'ｍichele@example.test'] as $i => $variant) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.2.'.($i + 1)])
                ->from('/accedi')
                ->post('/accedi', ['email' => $variant, 'password' => self::PASSWORD])
                ->assertSessionHasErrors(['email' => 'Credenziali non valide.']);
            $this->assertGuest();
        }
    }

    public function test_attempts_from_elsewhere_do_not_block_the_browser_already_used_to_log_in(): void
    {
        $this->admin(['email' => 'michele@example.test', 'password' => self::PASSWORD, 'two_factor_confirmed_at' => null]);

        $first = $this->post('/accedi', ['email' => 'michele@example.test', 'password' => self::PASSWORD]);
        $device = $first->getCookie(LoginThrottle::DEVICE_COOKIE);
        $this->assertNotNull($device);
        $this->assertTrue($device->isHttpOnly());
        $this->assertTrue($device->isSecure());
        $this->assertSame('strict', $device->getSameSite());
        $this->assertStringNotContainsString('michele', $device->getValue());
        $this->post('/esci');
        $this->assertGuest();

        // Qualcuno prova password a caso sull'email dell'amministratore da molti IP.
        for ($i = 0; $i < 12; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($i + 1)])
                ->post('/accedi', ['email' => 'michele@example.test', 'password' => 'sbagliata-'.$i]);
        }

        // Da un browser sconosciuto l'account resta bloccato, anche con la password giusta...
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post('/accedi', ['email' => 'michele@example.test', 'password' => self::PASSWORD]);
        $this->assertGuest();

        // ...ma dal browser che aveva già fatto l'accesso il titolare entra.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.2'])
            ->withCookie(LoginThrottle::DEVICE_COOKIE, $device->getValue())
            ->post('/accedi', ['email' => 'michele@example.test', 'password' => self::PASSWORD]);
        $this->assertAuthenticated();
    }

    public function test_a_device_cookie_of_another_account_does_not_skip_the_limits(): void
    {
        $this->client(['email' => 'lara@example.test', 'password' => self::PASSWORD]);
        $this->client(['email' => 'marco@example.test', 'password' => self::PASSWORD]);

        $device = $this->post('/accedi', ['email' => 'lara@example.test', 'password' => self::PASSWORD])
            ->getCookie(LoginThrottle::DEVICE_COOKIE)->getValue();
        $this->post('/esci');

        for ($i = 0; $i < 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($i + 1)])
                ->post('/accedi', ['email' => 'marco@example.test', 'password' => 'sbagliata-'.$i]);
        }

        $this->withCookie(LoginThrottle::DEVICE_COOKIE, $device)
            ->post('/accedi', ['email' => 'marco@example.test', 'password' => self::PASSWORD]);
        $this->assertGuest();
    }

    public function test_a_malformed_login_request_gets_a_validation_error_not_a_crash(): void
    {
        $this->from('/accedi')->post('/accedi', ['email' => ['lara@example.test'], 'password' => 'x'])
            ->assertRedirect('/accedi')
            ->assertSessionHasErrors('email');
        $this->from('/password/dimenticata')->post('/password/dimenticata', ['email' => ['lara@example.test']])
            ->assertRedirect('/password/dimenticata')
            ->assertSessionHasErrors('email');
    }

    public function test_remember_me_is_ignored(): void
    {
        $this->client(['email' => 'lara@example.test', 'password' => self::PASSWORD]);

        $response = $this->post('/accedi', ['email' => 'lara@example.test', 'password' => self::PASSWORD, 'remember' => 'on']);

        $this->assertAuthenticated();
        foreach ($response->headers->getCookies() as $cookie) {
            $this->assertStringStartsNotWith('remember_web_', $cookie->getName());
        }
    }

    public function test_logout_invalidates_the_session_on_the_server(): void
    {
        $user = $this->client(['password' => self::PASSWORD]);
        $this->actingAs($user);
        session()->put('marker', 'presente');

        $this->post('/esci')->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertNull(session('marker'));
        $this->get('/area-clienti')->assertRedirect(route('login'));
    }

    public function test_logout_requires_post(): void
    {
        $this->actingAs($this->client());

        // Un link o un'immagine che punta a /esci non fa uscire nessuno.
        $this->get('/esci')->assertNotFound();
        $this->assertAuthenticated();
    }

    public function test_failed_login_is_logged_without_the_password(): void
    {
        $user = $this->client(['email' => 'lara@example.test', 'password' => self::PASSWORD]);

        $this->post('/accedi', ['email' => 'lara@example.test', 'password' => 'segreto-sbagliato-99']);

        $entry = AuditLog::where('event', 'login.failed')->firstOrFail();
        $this->assertSame((string) $user->getKey(), $entry->subject_id);
        $this->assertStringNotContainsString('segreto-sbagliato-99', json_encode($entry->toArray()));
    }

    public function test_there_is_no_registration_page(): void
    {
        $this->get('/registrati')->assertNotFound();
        $this->get('/register')->assertNotFound();
        // In POST "/{pagina}" è il modulo di contatto, che risponde 404 dove non c'è.
        $this->post('/register', ['email' => 'x@example.test'])->assertNotFound();
    }
}
