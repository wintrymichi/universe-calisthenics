<?php

namespace Tests\Feature;

use App\Content\Documents;
use App\Models\ContentEntry;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private const TAG = 'https://www.googletagmanager.com/gtag/js?id=G-AB12CD34EF';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
    }

    private function setAnalyticsId(?string $id): void
    {
        $settings = ContentEntry::where('key', Documents::SETTINGS)->firstOrFail();
        $settings->forceFill(['published' => [...$settings->published, 'google_analytics' => $id]])->save();
    }

    public function test_without_an_id_the_site_loads_nothing_from_google(): void
    {
        $response = $this->get('/')->assertOk();

        $response->assertDontSee('googletagmanager', false);
        $this->assertStringNotContainsString('google', (string) $response->headers->get('Content-Security-Policy'));
    }

    public function test_every_public_page_loads_the_tag_and_the_csp_allows_it(): void
    {
        $this->setAnalyticsId(' g-ab12cd34ef ');

        foreach (['/', '/abbonamenti', '/orari', '/contatti', '/privacy'] as $url) {
            $response = $this->get($url)->assertOk();

            $response->assertSee('<script async src="'.self::TAG.'"></script>', false)
                ->assertSee('<meta name="uc-analytics" content="G-AB12CD34EF">', false);

            $csp = (string) $response->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("script-src 'self' https://www.googletagmanager.com", $csp, $url);
            $this->assertStringContainsString('https://*.google-analytics.com', $csp, $url);
            $this->assertStringNotContainsString('unsafe-inline', $csp, $url);
        }
    }

    public function test_an_invalid_id_is_ignored(): void
    {
        $this->setAnalyticsId('G-AB"><script>alert(1)</script>');

        $this->get('/')->assertOk()->assertDontSee('googletagmanager', false)->assertDontSee('uc-analytics', false);
    }

    public function test_admins_and_previews_are_not_counted(): void
    {
        $this->setAnalyticsId('G-AB12CD34EF');
        $this->actingAsAdmin();

        $this->get('/')->assertOk()->assertDontSee('googletagmanager', false);
        $this->withSession(['content_preview' => true])->get('/')->assertOk()->assertDontSee('googletagmanager', false);
    }

    public function test_clients_logged_in_are_counted_on_the_public_site_but_not_in_their_area(): void
    {
        $this->setAnalyticsId('G-AB12CD34EF');
        $this->actingAs($this->client());

        $this->get('/')->assertOk()->assertSee(self::TAG, false);

        $area = $this->get(route('client.plans.index'))->assertOk();
        $area->assertDontSee('googletagmanager', false);
        $this->assertStringNotContainsString('google', (string) $area->headers->get('Content-Security-Policy'));
    }

    public function test_login_and_panel_never_load_the_tag(): void
    {
        $this->setAnalyticsId('G-AB12CD34EF');

        $this->get(route('login'))->assertOk()->assertDontSee('googletagmanager', false);

        $this->actingAsAdmin();
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('googletagmanager', false);
    }

    public function test_the_id_is_edited_in_the_settings(): void
    {
        $this->actingAsAdmin();

        $this->get(route('admin.settings.edit'))->assertOk()->assertSee('ID di Google Analytics o Tag Manager');
    }

    public function test_the_settings_keep_only_the_id_and_refuse_a_wrong_one(): void
    {
        $this->actingAsAdmin();
        $entry = ContentEntry::where('key', Documents::SETTINGS)->firstOrFail();
        $data = $entry->published;

        $snippet = '<script async src="https://www.googletagmanager.com/gtm.js?id=GTM-PB3ZC3SM"></script>'
            ."<script>window.dataLayer = window.dataLayer || []; function gtag(){dataLayer.push(arguments);} gtag('js', new Date());</script>";

        foreach ([' g-ne6yr40f6m ' => 'G-NE6YR40F6M', 'GTM-PB3ZC3SM' => 'GTM-PB3ZC3SM', $snippet => 'GTM-PB3ZC3SM'] as $input => $saved) {
            $this->put(route('admin.settings.update'), ['data' => [...$data, 'google_analytics' => $input]])
                ->assertSessionHasNoErrors();
            $this->assertSame($saved, $entry->fresh()->draft['google_analytics']);
        }

        foreach (['UA-12345-1', 'il mio codice', 'G-AB"><script>'] as $input) {
            $this->put(route('admin.settings.update'), ['data' => [...$data, 'google_analytics' => $input]])
                ->assertSessionHasErrors('data.google_analytics');
        }

        $this->put(route('admin.settings.update'), ['data' => [...$data, 'google_analytics' => '']])
            ->assertSessionHasNoErrors();
    }

    public function test_a_tag_manager_container_loads_gtm_js(): void
    {
        $this->setAnalyticsId('GTM-PB3ZC3SM');

        $response = $this->get('/')->assertOk()
            ->assertSee('<meta name="uc-analytics" content="GTM-PB3ZC3SM">', false)
            ->assertSee('<script async src="https://www.googletagmanager.com/gtm.js?id=GTM-PB3ZC3SM"></script>', false)
            ->assertDontSee('gtag/js', false);

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self' https://www.googletagmanager.com", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
    }

    public function test_the_privacy_notice_explains_google_analytics_with_links(): void
    {
        $this->get('/privacy')->assertOk()
            ->assertSee('Statistiche delle visite (Google Analytics)')
            ->assertSee('href="https://policies.google.com/privacy', false)
            ->assertSee('href="https://tools.google.com/dlpage/gaoptout', false)
            ->assertDontSee('strumenti di analisi');
    }

    public function test_the_migration_updates_the_privacy_notice_only_if_it_was_not_edited(): void
    {
        $migration = require database_path('migrations/2026_12_04_000200_add_google_analytics_to_privacy.php');
        $entry = ContentEntry::where('key', ContentEntry::pageKey('privacy'))->firstOrFail();
        $withText = function (string $text) use ($entry) {
            $data = $entry->fresh()->published;
            $data['sections'][0]['data']['testo'] = $text;
            $entry->forceFill(['published' => $data])->save();
        };

        // Il testo di prima: quello di adesso senza le modifiche.
        $before = ContentSeeder::privacyText();
        foreach (ContentSeeder::PRIVACY_ANALYTICS_CHANGES as $old => $new) {
            $this->assertSame(1, substr_count($before, $new));
            $before = str_replace($new, $old, $before);
        }
        $this->assertStringContainsString('strumenti di analisi', $before);

        $withText($before);
        $migration->up();
        $this->assertSame(ContentSeeder::privacyText(), $entry->fresh()->published['sections'][0]['data']['testo']);

        // Un testo già modificato dal pannello resta com'è.
        $edited = str_replace('strumenti di analisi', 'analisi', $before);
        $withText($edited);
        $migration->up();
        $this->assertSame($edited, $entry->fresh()->published['sections'][0]['data']['testo']);
    }
}
