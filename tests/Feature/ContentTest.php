<?php

namespace Tests\Feature;

use App\Content\Documents;
use App\Http\Controllers\Admin\CollectionController;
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

    public function test_admin_adds_a_plan_that_appears_as_a_card_after_publishing(): void
    {
        $this->actingAsAdmin();

        $this->get(route('admin.collections.create', ['abbonamenti', 'gruppo' => 'kids']))
            ->assertOk()
            ->assertSee('<option value="kids" selected', false);

        $this->post(route('admin.collections.store', 'abbonamenti'), ['data' => [
            'nome' => 'Piano di prova',
            'gruppo' => 'abbonamenti',
            'durata' => '1 mese',
            'varianti' => [
                ['etichetta' => 'Prezzo pieno', 'prezzo' => '120', 'rate_numero' => '2', 'rate_importo' => '62'],
                ['etichetta' => 'Studenti', 'prezzo' => '100'],
            ],
            'comprende' => "Tutti i corsi\nSpogliatoi",
            'condizioni' => 'Non rinnovabile.',
            'nastro' => 'Il più scelto',
            'visibile' => '1',
        ]])->assertSessionHasNoErrors();

        // In bozza: il sito non cambia finché non si pubblica.
        $this->get('/abbonamenti')->assertDontSee('Piano di prova');

        $plans = ContentEntry::where('key', Documents::PLANS)->firstOrFail();
        $this->post(route('admin.content.publish', $plans))->assertRedirect();

        $this->get('/abbonamenti')
            ->assertOk()
            ->assertSee('class="plan plan--featured', false)
            ->assertSeeInOrder(['Il più scelto', 'Piano di prova', '1 mese', 'CHF 120', 'Studenti', 'CHF 100', 'Tutti i corsi', 'Spogliatoi', '2 rate da CHF 62', 'Condizioni', 'Non rinnovabile.']);
    }

    public function test_extra_rows_do_not_block_saving_in_the_browser(): void
    {
        $this->actingAsAdmin();

        // La riga nuova dei prezzi resta vuota: il browser non deve chiedere il prezzo obbligatorio.
        $html = $this->get(route('admin.collections.create', 'abbonamenti'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<input[^>]*name="data\[nome\]"[^>]*required/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*name="data\[varianti\]\[0\]\[prezzo\]"/', $html);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*name="data\[varianti\]\[\d+\]\[prezzo\]"[^>]*required/', $html);

        $html = $this->get(route('admin.settings.edit'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<input[^>]*name="data\[nome\]"[^>]*required/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="data\[orari_apertura\]\[\d+\]\[(giorni|orario)\]"[^>]*required/', $html);

        // Il server salva le righe compilate, salta quelle vuote o da togliere e chiede solo i campi mancanti delle altre.
        $plan = [
            'nome' => 'Piano senza extra',
            'gruppo' => 'abbonamenti',
            'varianti' => [
                ['etichetta' => 'Prezzo pieno', 'prezzo' => '90', '_order' => '1'],
                ['etichetta' => 'Da togliere', 'prezzo' => '', '_order' => '2', '_remove' => '1'],
                ['etichetta' => '', 'prezzo' => '', '_order' => '3'],
            ],
            'visibile' => '1',
        ];
        $this->post(route('admin.collections.store', 'abbonamenti'), ['data' => $plan])->assertSessionHasNoErrors();

        $plan['nome'] = 'Piano con riga a metà';
        $plan['varianti'][2]['etichetta'] = 'Studenti';
        $this->post(route('admin.collections.store', 'abbonamenti'), ['data' => $plan])
            ->assertSessionHasErrors('data.varianti.2.prezzo');
    }

    public function test_plan_order_moves_within_its_group_and_shows_on_the_site(): void
    {
        $this->actingAsAdmin();
        $plans = ContentEntry::where('key', Documents::PLANS)->firstOrFail();
        $names = fn () => array_column($plans->fresh()->working()['items'], 'nome');
        $id = fn (string $name) => collect($plans->fresh()->working()['items'])->firstWhere('nome', $name)['id'];

        // Il primo dei Kids non scavalca l'ultimo degli abbonamenti: è già primo nel suo gruppo.
        $before = $names();
        $this->post(route('admin.collections.move', ['abbonamenti', $id('Kids plan, 1 volta a settimana')]), ['direction' => 'up']);
        $this->assertSame($before, $names());

        $this->post(route('admin.collections.move', ['abbonamenti', $id('Classic plan')]), ['direction' => 'up'])->assertRedirect();
        $this->post(route('admin.content.publish', $plans))->assertRedirect();

        $this->get('/abbonamenti')->assertSeeInOrder(['Ultimate plan con scheda personalizzata', 'Classic plan', 'Premium plan']);
    }

    public function test_moving_a_plan_skips_plans_of_other_groups(): void
    {
        $items = [
            ['id' => 'a', 'gruppo' => 'abbonamenti'],
            ['id' => 'k', 'gruppo' => 'kids'],
            ['id' => 'b', 'gruppo' => 'abbonamenti'],
        ];

        $this->assertSame(['b', 'k', 'a'], array_column(CollectionController::moveWithinGroup($items, 2, 'up'), 'id'));
        $this->assertSame(['b', 'k', 'a'], array_column(CollectionController::moveWithinGroup($items, 0, 'down'), 'id'));
        $this->assertSame(['a', 'k', 'b'], array_column(CollectionController::moveWithinGroup($items, 1, 'up'), 'id'));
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
