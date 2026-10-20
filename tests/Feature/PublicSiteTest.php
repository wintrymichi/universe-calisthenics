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

        $this->get('/abbonamenti')->assertSee('Prezzi da verificare')->assertSee("CHF 1'350");
        $this->get('/orari')->assertSee('Orari da verificare');
    }

    public function test_unknown_information_is_shown_as_an_evident_placeholder(): void
    {
        $this->get('/abbonamenti')->assertSee('<mark class="todo">', false);
        $this->get('/privacy')->assertSee('<mark class="todo">', false);
    }

    public function test_pages_avoid_stock_marketing_phrases(): void
    {
        $phrases = ['sblocca il tuo potenziale', 'il tuo viaggio inizia qui', 'trasforma il tuo corpo', 'esperienza unica', '!!'];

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

    public function test_seeder_can_run_twice_without_overwriting_edits(): void
    {
        $settings = ContentEntry::where('key', Documents::SETTINGS)->firstOrFail();
        $settings->forceFill(['published' => [...$settings->published, 'telefono' => '091 000 00 00']])->save();

        $this->seed(ContentSeeder::class);

        $this->assertSame('091 000 00 00', $settings->fresh()->published['telefono']);
    }
}
