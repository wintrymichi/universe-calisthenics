<?php

namespace Tests\Feature;

use App\Support\HttpLan;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use Tests\TestCase;

/**
 * ALLOW_HTTP_LAN: il sito senza HTTPS per le prove in rete locale, mai in produzione.
 * Ogni test fa partire l'applicazione con il suo .env, perché l'impostazione si legge all'avvio.
 */
class HttpLanTest extends TestCase
{
    use RefreshDatabase;

    /** Ambiente e ALLOW_HTTP_LAN con cui parte l'applicazione in ogni test. */
    private const SCENARI = [
        'test_it_is_off_by_default' => ['testing', null],
        'test_it_lets_the_session_cookie_travel_over_http_outside_production' => ['staging', 'true'],
        'test_it_is_ignored_in_production' => ['production', 'true'],
        'test_setup_check_fails_when_it_is_left_on_in_production' => ['production', 'true'],
        'test_setup_check_only_warns_about_it_outside_production' => ['staging', 'true'],
    ];

    private array $original = [];

    public function createApplication()
    {
        [$environment, $allowHttp] = self::SCENARI[$this->name()];

        foreach (['APP_ENV' => $environment, 'ALLOW_HTTP_LAN' => $allowHttp] as $name => $value) {
            $this->original[$name] ??= getenv($name);
            $this->setVariable($name, $value);
        }

        // Il .env del computer (se c'è) non deve sovrascrivere i valori del test.
        Env::enablePutenv();

        return parent::createApplication();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // In produzione db:seed chiede conferma: --force come nell'installazione.
        $this->artisan('db:seed', ['--class' => ContentSeeder::class, '--force' => true]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        foreach ($this->original as $name => $value) {
            $this->setVariable($name, $value === false ? null : $value);
        }
    }

    public function test_it_is_off_by_default(): void
    {
        $this->assertFalse((bool) config('app.allow_http_lan'));
        $this->assertFalse(HttpLan::enabled());
        $this->assertTrue($this->sessionCookie('http://localhost/accedi')->isSecure());
    }

    public function test_it_lets_the_session_cookie_travel_over_http_outside_production(): void
    {
        $this->assertTrue(HttpLan::enabled());

        $cookie = $this->sessionCookie('http://192.168.1.20/accedi');
        $this->assertFalse($cookie->isSecure());
        // Il resto delle protezioni del cookie non cambia.
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict', $cookie->getSameSite());

        $this->get('http://192.168.1.20/')->assertOk()->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_it_is_ignored_in_production(): void
    {
        $this->assertTrue(HttpLan::requested());
        $this->assertFalse(HttpLan::enabled());
        $this->assertTrue($this->sessionCookie('https://localhost/accedi')->isSecure());
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_setup_check_fails_when_it_is_left_on_in_production(): void
    {
        $this->artisan('uc:controlla')
            ->expectsOutputToContain('ALLOW_HTTP_LAN')
            ->assertFailed();
    }

    public function test_setup_check_only_warns_about_it_outside_production(): void
    {
        $this->artisan('uc:controlla')->expectsOutputToContain('solo per prove in rete locale');
    }

    private function setVariable(string $name, ?string $value): void
    {
        if ($value === null) {
            putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);

            return;
        }

        putenv("{$name}={$value}");
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    private function sessionCookie(string $url)
    {
        config(['session.driver' => 'file']);

        $cookie = collect($this->get($url)->headers->getCookies())
            ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));

        $this->assertNotNull($cookie);

        return $cookie;
    }
}
