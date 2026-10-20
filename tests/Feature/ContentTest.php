<?php

namespace Tests\Feature;

use App\Content\Documents;
use App\Models\ContentEntry;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
    }

    public function test_editor_html_is_sanitized_before_saving_and_publishing(): void
    {
        $this->actingAsAdmin();
        $section = $this->addSection('home', 'testo');

        $this->put(route('admin.sections.update', ['home', $section]), ['data' => [
            'titolo' => 'Prova',
            'testo' => '<p onclick="rubaDati()">Ciao <strong>a tutti</strong></p>'
                .'<script>alert(1)</script>'
                .'<a href="javascript:alert(2)">link</a>'
                .'<a href="https://universecalisthenics.ch/orari">orari</a>'
                .'<img src="x" onerror="alert(3)">'
                .'<iframe src="https://esempio.invalid"></iframe>',
        ]])->assertSessionHasNoErrors();

        $saved = collect($this->home()->draft['sections'])->firstWhere('id', $section)['data']['testo'];

        $this->assertStringContainsString('<strong>a tutti</strong>', $saved);
        $this->assertStringContainsString('href="https://universecalisthenics.ch/orari"', $saved);
        foreach (['<script', 'onclick', 'javascript:', '<img', 'onerror', '<iframe'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $saved);
        }

        $this->post(route('admin.content.publish', $this->home()))->assertRedirect();

        $page = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $page);
        $this->assertStringNotContainsString('rubaDati', $page);
        $this->assertStringNotContainsString('javascript:alert', $page);
    }

    public function test_plain_text_fields_are_escaped_on_the_site(): void
    {
        $this->actingAsAdmin();
        $section = $this->addSection('home', 'testo');

        $this->put(route('admin.sections.update', ['home', $section]), ['data' => [
            'titolo' => '<img src=x onerror=alert(1)>',
            'testo' => '<p>Testo</p>',
        ]])->assertSessionHasNoErrors();
        $this->post(route('admin.content.publish', $this->home()));

        $this->get('/')->assertDontSee('<img src=x onerror=alert(1)>', false)->assertSee('&lt;img src=x onerror=alert(1)&gt;', false);
    }

    public function test_link_fields_refuse_dangerous_addresses(): void
    {
        $this->actingAsAdmin();
        $section = $this->addSection('home', 'abbonamenti');

        foreach (['javascript:alert(1)', 'data:text/html,<script>alert(1)</script>', '//esempio.invalid'] as $url) {
            $this->put(route('admin.sections.update', ['home', $section]), ['data' => [
                'gruppo' => 'tutti',
                'stile' => 'tabella',
                'link_testo' => 'Vai',
                'link_url' => $url,
            ]])->assertSessionHasErrors('data.link_url');
        }

        $this->put(route('admin.sections.update', ['home', $section]), ['data' => [
            'gruppo' => 'tutti',
            'stile' => 'tabella',
            'link_testo' => 'Vai',
            'link_url' => '/abbonamenti',
        ]])->assertSessionHasNoErrors();
    }

    public function test_settings_accept_only_a_real_email_address(): void
    {
        $this->actingAsAdmin();
        $data = ContentEntry::where('key', Documents::SETTINGS)->firstOrFail()->published;

        foreach (['non-una-email', 'info@palestra', '"><script>@x.ch'] as $email) {
            $this->put(route('admin.settings.update'), ['data' => [...$data, 'email' => $email]])
                ->assertSessionHasErrors('data.email');
        }

        $this->put(route('admin.settings.update'), ['data' => [...$data, 'email' => 'info@universecalisthenics.ch']])
            ->assertSessionHasNoErrors();
    }

    public function test_changes_stay_in_draft_until_published_and_can_be_rolled_back(): void
    {
        $this->actingAsAdmin();
        $settings = ContentEntry::where('key', Documents::SETTINGS)->firstOrFail();
        $data = $settings->published;

        $this->put(route('admin.settings.update'), ['data' => [...$data, 'telefono' => '091 000 00 00']])
            ->assertSessionHasNoErrors();

        // Il pubblico vede ancora il numero pubblicato.
        auth()->logout();
        $this->get('/contatti')->assertSee('078 215 45 88')->assertDontSee('091 000 00 00');

        $this->actingAsAdmin();
        $this->post(route('admin.content.publish', $settings))->assertRedirect();
        auth()->logout();
        $this->get('/contatti')->assertSee('091 000 00 00');

        // Si torna alla versione precedente: diventa la bozza, poi si pubblica.
        $this->actingAsAdmin();
        $first = $settings->revisions()->get()->last();
        $this->post(route('admin.content.restore', [$settings, $first]))->assertRedirect();
        $this->assertSame('078 215 45 88', $settings->fresh()->draft['telefono']);

        $this->post(route('admin.content.publish', $settings));
        auth()->logout();
        $this->get('/contatti')->assertSee('078 215 45 88');
    }

    public function test_discarding_a_draft_keeps_the_published_version(): void
    {
        $this->actingAsAdmin();
        $settings = ContentEntry::where('key', Documents::SETTINGS)->firstOrFail();

        $this->put(route('admin.settings.update'), ['data' => [...$settings->published, 'telefono' => '091 000 00 00']]);
        $this->post(route('admin.content.discard', $settings))->assertRedirect();

        $this->assertNull($settings->fresh()->draft);
        $this->assertSame('078 215 45 88', $settings->fresh()->published['telefono']);
    }

    public function test_unpublished_pages_are_not_visible_to_visitors(): void
    {
        $this->get('/chi-siamo')->assertNotFound();
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('chi-siamo');
    }

    public function test_admin_cannot_create_a_page_on_a_reserved_address(): void
    {
        $this->actingAsAdmin();

        foreach (['gestione', 'accedi', 'area-clienti'] as $slug) {
            $this->post(route('admin.pages.store'), ['titolo' => 'Prova', 'slug' => $slug])->assertSessionHasErrors('slug');
        }
    }

    private function home(): ContentEntry
    {
        return ContentEntry::where('key', ContentEntry::pageKey('home'))->firstOrFail();
    }

    private function addSection(string $slug, string $type): string
    {
        $location = $this->post(route('admin.sections.store', $slug), ['type' => $type])->headers->get('Location');

        return basename((string) parse_url((string) $location, PHP_URL_PATH));
    }
}
