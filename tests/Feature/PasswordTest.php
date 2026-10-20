<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Support\EarlyResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use RuntimeException;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    use RefreshDatabase;

    private const TEMPORARY = 'abcd-efgh-jkmn-pqrs';

    public function test_first_login_requires_changing_the_temporary_password(): void
    {
        $client = $this->client(['email' => 'lara@example.test', 'password' => self::TEMPORARY])->fresh();
        $client->forceFill(['must_change_password' => true, 'temporary_password_expires_at' => now()->addDays(7)])->save();

        $this->post('/accedi', ['email' => 'lara@example.test', 'password' => self::TEMPORARY])
            ->assertRedirect(route('password.change'));

        // Finché non la cambia, ogni pagina riservata riporta al cambio password.
        $this->get('/area-clienti')->assertRedirect(route('password.change'));
        $this->get(route('password.change'))->assertOk();
    }

    public function test_admin_with_temporary_password_cannot_open_the_panel(): void
    {
        $admin = $this->admin(['must_change_password' => true, 'temporary_password_expires_at' => now()->addDays(7)]);

        $this->actingAs($admin)->get('/gestione')->assertRedirect(route('password.change'));
    }

    public function test_new_password_must_follow_the_policy(): void
    {
        $client = $this->client(['password' => self::TEMPORARY, 'must_change_password' => true]);
        $this->actingAs($client);

        $cases = [
            'troppo corta' => ['password' => 'corta-123', 'password_confirmation' => 'corta-123'],
            'non confermata' => ['password' => 'una-password-valida-1', 'password_confirmation' => 'una-password-diversa-1'],
            'uguale alla vecchia' => ['password' => self::TEMPORARY, 'password_confirmation' => self::TEMPORARY],
        ];

        foreach ($cases as $case => $input) {
            $this->from(route('password.change'))
                ->put(route('password.change.update'), ['current_password' => self::TEMPORARY, ...$input])
                ->assertSessionHasErrors('password', "Caso: {$case}");
        }

        $this->from(route('password.change'))
            ->put(route('password.change.update'), [
                'current_password' => 'non-e-quella-giusta',
                'password' => 'una-password-valida-1',
                'password_confirmation' => 'una-password-valida-1',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue($client->fresh()->must_change_password);
    }

    public function test_changing_the_password_clears_the_temporary_flag(): void
    {
        $client = $this->client([
            'password' => self::TEMPORARY,
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addDays(7),
        ]);
        $this->actingAs($client);

        $this->put(route('password.change.update'), [
            'current_password' => self::TEMPORARY,
            'password' => 'una-password-valida-1',
            'password_confirmation' => 'una-password-valida-1',
        ])->assertRedirect(route('client.plans.index'));

        $client->refresh();
        $this->assertFalse($client->must_change_password);
        $this->assertNull($client->temporary_password_expires_at);
        $this->assertTrue(Hash::check('una-password-valida-1', $client->password));
        $this->get('/area-clienti')->assertOk();
    }

    public function test_reset_link_request_gives_the_same_answer_whether_the_account_exists_or_not(): void
    {
        Notification::fake();
        $client = $this->client(['email' => 'lara@example.test']);

        $this->from('/password/dimenticata')->post('/password/dimenticata', ['email' => 'lara@example.test'])
            ->assertRedirect('/password/dimenticata')
            ->assertSessionHasNoErrors();
        $existing = session('status');

        $this->from('/password/dimenticata')->post('/password/dimenticata', ['email' => 'nessuno@example.test'])
            ->assertRedirect('/password/dimenticata')
            ->assertSessionHasNoErrors();
        $missing = session('status');

        $this->assertNotEmpty($existing);
        $this->assertSame($existing, $missing);

        Notification::assertSentTo($client, ResetPasswordNotification::class);
        Notification::assertCount(1);
    }

    public function test_a_mail_error_is_logged_without_the_address_and_the_answer_does_not_change(): void
    {
        $this->client(['email' => 'lara@example.test']);
        Notification::shouldReceive('send')->andThrow(new RuntimeException('550 Mailbox non disponibile: <lara@example.test>'));
        Log::spy();

        $this->from('/password/dimenticata')->post('/password/dimenticata', ['email' => 'lara@example.test'])
            ->assertRedirect('/password/dimenticata')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        Log::shouldHaveReceived('error')->once()->withArgs(
            fn (string $message) => str_contains($message, '[email]') && ! str_contains($message, 'lara@example.test')
        );
    }

    public function test_a_variant_of_the_email_with_accents_or_wide_letters_gets_no_reset_link(): void
    {
        Notification::fake();
        $client = $this->client(['email' => 'lara@example.test']);

        foreach (['lára@example.test', 'ｌara@example.test'] as $variant) {
            $this->from('/password/dimenticata')->post('/password/dimenticata', ['email' => $variant])
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status');
        }

        Notification::assertNothingSentTo($client);
    }

    public function test_where_php_cannot_end_the_response_early_the_reset_link_leaves_from_the_queue(): void
    {
        // Come con mod_php o php-cgi: un lavoro in coda per ogni indirizzo, registrato o no; l'email
        // parte con il cron.
        $this->mock(EarlyResponse::class)->shouldReceive('available')->andReturn(false);
        Notification::fake();
        $client = $this->client(['email' => 'lara@example.test']);

        $this->post('/password/dimenticata', ['email' => 'lara@example.test'])->assertSessionHas('status');
        $this->post('/password/dimenticata', ['email' => 'nessuno@example.test'])->assertSessionHas('status');

        Notification::assertNothingSent();
        $this->assertSame(2, DB::table('jobs')->count());

        $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true])->assertSuccessful();

        Notification::assertSentTo($client, ResetPasswordNotification::class);
        Notification::assertCount(1);
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_inactive_accounts_receive_no_reset_link(): void
    {
        Notification::fake();
        $client = $this->client(['email' => 'spento@example.test', 'is_active' => false]);

        $this->post('/password/dimenticata', ['email' => 'spento@example.test'])->assertSessionHasNoErrors();

        Notification::assertNothingSentTo($client);
    }

    public function test_reset_link_is_single_use(): void
    {
        $client = $this->client(['email' => 'lara@example.test', 'password' => 'vecchia-password-123']);
        $token = Password::broker()->createToken($client);

        $this->post('/password/reimposta', [
            'token' => $token,
            'email' => 'lara@example.test',
            'password' => 'nuova-password-sicura-1',
            'password_confirmation' => 'nuova-password-sicura-1',
        ])->assertRedirect(route('login'))->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('nuova-password-sicura-1', $client->fresh()->password));

        $this->from('/password/reimposta/'.$token)->post('/password/reimposta', [
            'token' => $token,
            'email' => 'lara@example.test',
            'password' => 'altra-password-sicura-2',
            'password_confirmation' => 'altra-password-sicura-2',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('nuova-password-sicura-1', $client->fresh()->password));
    }

    public function test_reset_link_expires_after_thirty_minutes(): void
    {
        $this->assertSame(30, (int) config('auth.passwords.users.expire'));

        $client = $this->client(['email' => 'lara@example.test', 'password' => 'vecchia-password-123']);
        $token = Password::broker()->createToken($client);

        $this->travel(31)->minutes();

        $this->post('/password/reimposta', [
            'token' => $token,
            'email' => 'lara@example.test',
            'password' => 'nuova-password-sicura-1',
            'password_confirmation' => 'nuova-password-sicura-1',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('vecchia-password-123', $client->fresh()->password));
    }

    public function test_reset_link_email_has_no_address_in_the_url(): void
    {
        $client = $this->client(['email' => 'lara@example.test']);
        $mail = (new ResetPasswordNotification('token-di-prova'))->toMail($client);

        $this->assertStringNotContainsString('lara', (string) $mail->actionUrl);
        $this->assertStringContainsString('/password/reimposta/token-di-prova', (string) $mail->actionUrl);
    }

    public function test_a_password_reset_ends_other_sessions_and_clears_the_temporary_flag(): void
    {
        $client = $this->client([
            'email' => 'lara@example.test',
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addDay(),
        ]);
        DB::table('sessions')->insert([
            'id' => 'sessione-vecchia', 'user_id' => $client->getKey(), 'ip_address' => '127.0.0.1',
            'user_agent' => 'test', 'payload' => '', 'last_activity' => time(),
        ]);

        $this->post('/password/reimposta', [
            'token' => Password::broker()->createToken($client),
            'email' => 'lara@example.test',
            'password' => 'nuova-password-sicura-1',
            'password_confirmation' => 'nuova-password-sicura-1',
        ])->assertSessionHasNoErrors();

        $this->assertFalse(DB::table('sessions')->where('id', 'sessione-vecchia')->exists());
        $this->assertFalse($client->fresh()->must_change_password);
    }
}
