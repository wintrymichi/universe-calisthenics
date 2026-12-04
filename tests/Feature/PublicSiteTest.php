<?php

namespace Tests\Feature;

use App\Content\Documents;
use App\Models\ContentEntry;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['/', '/abbonamenti', '/orari', '/contatti', '/privacy'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
    }

    public function test_published_pages_render_without_javascript(): void
    {
        foreach (self::PAGES as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString('<script', $html, "Pagina {$url}");
            $this->assertStringContainsString('<html lang="it">', $html);
        }
    }

    public function test_prices_and_timetable_copied_from_the_old_site_are_marked_to_verify(): void
    {
        $plans = ContentEntry::where('key', Documents::PLANS)->firstOrFail()->published['items'];

        $this->assertNotEmpty($plans);
        foreach ($plans as $plan) {
            $this->assertTrue($plan['da_verificare'], $plan['nome']);
        }

        $this->get('/abbonamenti')
            ->assertSee('Prezzi e contenuti da verificare')
            ->assertSee("CHF 1'350")
            // Ogni piano porta il suo avviso, anche quando sono tutti da verificare.
            ->assertSee('Prezzo e contenuti da verificare');
        $this->assertSame(count($plans), substr_count($this->get('/abbonamenti')->getContent(), 'Prezzo e contenuti da verificare'));
        $this->get('/orari')->assertSee('Orari da verificare');
    }

    public function test_opening_hours_and_free_trial_copied_from_the_old_site_are_marked_to_verify(): void
    {
        $this->get('/contatti')->assertSee('Orari di apertura da verificare');
        $this->get('/')->assertSee('gratuita <mark class="todo">[da verificare]</mark>', false);
        $this->get('/abbonamenti')->assertSee('Prova gratuita <mark class="todo">[da verificare]</mark>', false);

        // Il segno si toglie dal pannello: basta togliere la spunta negli orari di apertura.
        $settings = ContentEntry::where('key', Documents::SETTINGS)->firstOrFail();
        $settings->forceFill(['published' => [...$settings->published, 'orari_da_verificare' => false]])->save();
        $this->get('/contatti')->assertDontSee('Orari di apertura da verificare');
    }

    public function test_the_full_price_comes_before_the_student_price(): void
    {
        $this->get('/abbonamenti')
            ->assertSeeInOrder(['Ultimate plan', 'CHF 990', 'Studenti', 'CHF 890'])
            ->assertDontSee('da CHF 890');
        $this->get('/')
            ->assertSeeInOrder(['Ultimate plan', 'CHF 990', 'Studenti', 'CHF 890'])
            ->assertDontSee('da CHF 890');
    }

    public function test_unknown_information_is_shown_as_an_evident_placeholder(): void
    {
        $this->get('/abbonamenti')->assertSee('<mark class="todo">', false);
        $this->get('/privacy')->assertSee('<mark class="todo">', false);
    }

    public function test_pages_avoid_stock_marketing_phrases(): void
    {
        $phrases = [
            'sblocca il tuo potenziale', 'il tuo viaggio inizia qui', 'trasforma il tuo corpo', 'esperienza unica', '!!',
            // Frasi generiche del vecchio sito.
            'miglior rapporto qualità-prezzo', 'approccio ludico e divertente', 'ambiente sicuro e controllato',
            'flessibilità massima', 'flessibilità totale', 'adatto a esigenze specifiche', 'perfetto per', 'ideale per',
        ];

        foreach (self::PAGES as $url) {
            $text = mb_strtolower(strip_tags($this->get($url)->getContent()));

            foreach ($phrases as $phrase) {
                $this->assertStringNotContainsString($phrase, $text, "Pagina {$url}");
            }
        }
    }

    public function test_sitemap_lists_published_pages_only(): void
    {
        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(url('/abbonamenti'))
            ->assertDontSee(url('/chi-siamo'));
    }

    public function test_home_slug_redirects_to_the_root(): void
    {
        $this->get('/home')->assertRedirect('/');
    }

    public function test_privacy_notice_covers_swiss_law_data_and_rights(): void
    {
        $this->get('/privacy')
            ->assertOk()
            ->assertSee('Informativa sulla privacy')
            ->assertSee('protezione dei dati (LPD)')
            ->assertSee('GDPR')
            ->assertSeeInOrder(['Chi è responsabile dei dati', 'Quando visiti il sito', 'Area clienti', 'Se ci contatti',
                'Perché li trattiamo', 'Chi li vede', 'Come li proteggiamo', 'Per quanto tempo li teniamo', 'I tuoi diritti'])
            ->assertSee('Scarica i miei dati')
            ->assertSee('IFPDT')
            // Quello che non si è trovato non si inventa: resta segnato finché la palestra non lo completa.
            ->assertSee('<mark class="todo">[Da completare: come la palestra raccoglie questo consenso', false)
            ->assertSee('<mark class="todo">[Da completare: dopo quanto tempo dalla fine dell', false);
    }

    public function test_privacy_link_is_on_the_public_site_the_login_page_and_the_client_area(): void
    {
        $link = '<a href="'.url('/privacy').'">Privacy</a>';

        $this->get('/')->assertSee($link, false);
        $this->get('/accedi')->assertSee($link, false);
        $this->get('/password/dimenticata')->assertSee($link, false);

        $this->actingAs($this->client())->get('/area-clienti')->assertOk()->assertSee($link, false);
    }

    public function test_migration_updates_the_initial_privacy_notice_but_not_an_edited_one(): void
    {
        $migration = require database_path('migrations/2026_10_23_000200_update_privacy_page.php');
        $entry = ContentEntry::where('key', ContentEntry::pageKey('privacy'))->firstOrFail();
        $previous = (new \ReflectionClassConstant($migration, 'PREVIOUS_TEXT'))->getValue();
        $withText = function (string $text) use ($entry) {
            $data = $entry->fresh()->published;
            $data['sections'][0]['data']['testo'] = $text;
            $entry->forceFill(['published' => $data])->save();
        };

        // Il testo iniziale della versione precedente viene sostituito, con una nuova versione.
        $withText(preg_replace('/>\s+</', '><', $previous));
        $revisions = $entry->revisions()->count();
        $migration->up();
        $this->assertSame(ContentSeeder::privacyText(), $entry->fresh()->published['sections'][0]['data']['testo']);
        $this->assertSame($revisions + 1, $entry->revisions()->count());

        // Un testo già modificato dal pannello resta com'è.
        $withText('<p>Testo scritto dalla palestra.</p>');
        $migration->up();
        $this->assertSame('<p>Testo scritto dalla palestra.</p>', $entry->fresh()->published['sections'][0]['data']['testo']);
    }

    public function test_seeder_can_run_twice_without_overwriting_edits(): void
    {
        $settings = ContentEntry::where('key', Documents::SETTINGS)->firstOrFail();
        $settings->forceFill(['published' => [...$settings->published, 'telefono' => '091 000 00 00']])->save();

        $this->seed(ContentSeeder::class);

        $this->assertSame('091 000 00 00', $settings->fresh()->published['telefono']);
    }
}
