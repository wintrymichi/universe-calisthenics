<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'password-admin-lunga-1';

    public function test_admin_login_asks_for_the_code_before_opening_the_panel(): void
    {
        $secret = app(Google2FA::class)->generateSecretKey();
        $admin = User::factory()->admin()->withTwoFactor($secret)->create([
            'email' => 'michele@example.test',
            'password' => self::PASSWORD,
        ]);

        $this->post('/accedi', ['email' => 'michele@example.test', 'password' => self::PASSWORD])
            ->assertRedirect(route('two-factor.login'));

        // Con la sola password non si è ancora dentro.
        $this->assertGuest();
        $this->get('/gestione')->assertRedirect(route('login'));

        $this->post('/accedi/codice', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
        $this->get('/gestione')->assertOk();
    }

    public function test_wrong_code_is_refused_and_attempts_are_limited(): void
    {
        $secret = app(Google2FA::class)->generateSecretKey();
        User::factory()->admin()->withTwoFactor($secret)->create([
            'email' => 'michele@example.test',
            'password' => self::PASSWORD,
        ]);

        $this->post('/accedi', ['email' => 'michele@example.test', 'password' => self::PASSWORD]);

        for ($i = 0; $i < 5; $i++) {
            $this->from(route('two-factor.login'))->post('/accedi/codice', ['code' => '000000'])
                ->assertSessionHasErrors('code');
        }

        // Al sesto tentativo il codice giusto non basta più: bisogna ricominciare dal login.
        $this->post('/accedi/codice', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_recovery_code_works_once(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'michele@example.test', 'password' => self::PASSWORD]);
        $code = $admin->recoveryCodes()[0];

        $this->post('/accedi', ['email' => 'michele@example.test', 'password' => self::PASSWORD]);
        $this->post('/accedi/codice', ['recovery_code' => $code])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);

        $this->assertNotContains($code, $admin->fresh()->recoveryCodes());
    }

    public function test_admin_without_two_factor_only_sees_the_setup_page(): void
    {
        $admin = User::factory()->admin()->withoutTwoFactor()->create();
        $this->actingAs($admin);

        foreach (['/gestione', '/gestione/clienti', '/gestione/pagine', '/gestione/amministratori'] as $url) {
            $this->get($url)->assertRedirect(route('two-factor.setup'));
        }

        $this->get(route('two-factor.setup'))->assertOk();
    }

    public function test_admin_activates_two_factor_with_a_code_from_the_app(): void
    {
        $admin = User::factory()->admin()->withoutTwoFactor()->create();
        $this->actingAs($admin);

        $this->post(route('two-factor.enable'))->assertRedirect(route('two-factor.setup'));
        $secret = Fortify::currentEncrypter()->decrypt($admin->fresh()->two_factor_secret);

        $this->post(route('two-factor.confirm'), ['code' => '123456'])->assertSessionHasErrors();
        $this->assertNull($admin->fresh()->two_factor_confirmed_at);

        $this->post(route('two-factor.confirm'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
            ->assertRedirect(route('two-factor.setup'));

        $this->assertNotNull($admin->fresh()->two_factor_confirmed_at);
        $this->get('/gestione')->assertOk();
    }

    public function test_confirmed_two_factor_cannot_be_replaced_without_another_admin(): void
    {
        $admin = $this->actingAsAdmin();
        $secret = $admin->two_factor_secret;

        $this->post(route('two-factor.enable'))->assertForbidden();
        $this->assertSame($secret, $admin->fresh()->two_factor_secret);
    }

    public function test_two_factor_secret_is_stored_encrypted(): void
    {
        $secret = app(Google2FA::class)->generateSecretKey();
        $admin = User::factory()->admin()->withTwoFactor($secret)->create();

        $this->assertNotSame($secret, $admin->getRawOriginal('two_factor_secret'));
        $this->assertStringNotContainsString($secret, (string) $admin->getRawOriginal('two_factor_secret'));
    }

    public function test_another_admin_can_reset_a_lost_two_factor(): void
    {
        $other = $this->admin();
        $this->actingAsAdmin();

        $this->withConfirmedPassword()
            ->post(route('admin.admins.two-factor', $other))
            ->assertRedirect();

        $other->refresh();
        $this->assertNull($other->two_factor_secret);
        $this->assertNull($other->two_factor_confirmed_at);
    }

    public function test_clients_do_not_use_two_factor_pages(): void
    {
        $this->actingAs($this->client());

        $this->get(route('two-factor.setup'))->assertForbidden();
    }
}
