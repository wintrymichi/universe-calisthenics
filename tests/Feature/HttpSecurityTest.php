<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\AuditLog;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class HttpSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
    }

    public function test_pages_send_the_security_headers(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('X-Powered-By');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
    }

    public function test_hsts_is_sent_over_https_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('https://localhost/')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_reserved_pages_are_not_cached(): void
    {
        $this->assertStringContainsString('no-store', (string) $this->get('/accedi')->headers->get('Cache-Control'));

        $this->actingAs($this->client());
        $this->assertStringContainsString('no-store', (string) $this->get('/area-clienti')->headers->get('Cache-Control'));
    }

    public function test_session_cookie_is_httponly_secure_and_strict(): void
    {
        config(['session.driver' => 'file']);

        $cookie = collect($this->get('/accedi')->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertTrue($cookie->isSecure());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertTrue((bool) config('session.encrypt'));
    }

    public function test_visitors_of_the_public_site_get_no_cookie_and_no_stored_session(): void
    {
        config(['session.driver' => 'database']);

        foreach (['/', '/abbonamenti', '/sitemap.xml', '/pagina-che-non-esiste'] as $url) {
            $cookies = collect($this->get($url)->headers->getCookies())->map->getName();
            $this->assertNotContains(config('session.cookie'), $cookies, "Pagina {$url}");
        }
        $this->assertSame(0, DB::table('sessions')->count());

        // La pagina di accesso invece usa la sessione (serve per il token CSRF del modulo).
        $cookies = collect($this->get('/accedi')->headers->getCookies())->map->getName();
        $this->assertContains(config('session.cookie'), $cookies);
    }

    public function test_no_xsrf_cookie_is_created(): void
    {
        config(['session.driver' => 'file']);

        $names = collect($this->get('/accedi')->headers->getCookies())->map->getName();

        $this->assertNotContains('XSRF-TOKEN', $names);
    }

    public function test_changes_without_csrf_token_are_refused(): void
    {
        $this->enableCsrfCheck();
        $admin = $this->actingAsAdmin();

        $this->post(route('admin.clients.store'), [
            'first_name' => 'Lara',
            'last_name' => 'Bianchi',
            'email' => 'lara@example.test',
        ])->assertStatus(419);

        $this->assertDatabaseMissing('users', ['email' => 'lara@example.test']);

        // Con il token della sessione la stessa richiesta passa.
        $this->withSession(['_token' => 'token-di-prova'])
            ->post(route('admin.clients.store'), [
                '_token' => 'token-di-prova',
                'first_name' => 'Lara',
                'last_name' => 'Bianchi',
                'email' => 'lara@example.test',
            ])->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'lara@example.test', 'role' => 'client']);
        $this->assertSame($admin->getKey(), AuditLog::where('event', 'client.created')->value('user_id'));
    }

    public function test_without_token_only_requests_the_browser_marks_as_same_origin_pass(): void
    {
        $this->enableCsrfCheck();
        $this->actingAsAdmin();
        $dati = ['first_name' => 'Lara', 'last_name' => 'Bianchi', 'email' => 'lara@example.test'];

        // Da un altro sito, o dallo stesso dominio ma da un sottodominio diverso: rifiutata.
        foreach (['cross-site', 'same-site', 'none'] as $provenienza) {
            $this->withHeader('Sec-Fetch-Site', $provenienza)
                ->post(route('admin.clients.store'), $dati)->assertStatus(419);
        }
        $this->assertDatabaseMissing('users', ['email' => 'lara@example.test']);

        // Il browser dice che la pagina che invia è del sito stesso: passa (Laravel 13).
        $this->withHeader('Sec-Fetch-Site', 'same-origin')
            ->post(route('admin.clients.store'), $dati)->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'lara@example.test']);
    }

    public function test_login_form_also_needs_the_csrf_token(): void
    {
        $this->enableCsrfCheck();

        $this->post('/accedi', ['email' => 'x@example.test', 'password' => 'qualcosa-di-lungo'])->assertStatus(419);
    }

    public function test_errors_show_a_generic_page_without_technical_details(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_errore-di-prova', fn () => throw new RuntimeException('dettaglio-interno-segreto'));

        $response = $this->get('/_errore-di-prova');

        $response->assertStatus(500)
            ->assertSee('Errore 500')
            ->assertDontSee('dettaglio-interno-segreto')
            ->assertDontSee('RuntimeException')
            ->assertDontSee('vendor/laravel');
    }

    public function test_unknown_pages_get_the_italian_404(): void
    {
        $this->get('/pagina-che-non-esiste')->assertNotFound()->assertSee('Errore 404');
    }

    private function enableCsrfCheck(): void
    {
        // Nei test Laravel salta il controllo CSRF: qui lo si riattiva.
        $this->app->instance(VerifyCsrfToken::class, new class($this->app, $this->app['encrypter']) extends VerifyCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }
}
