<?php

namespace Tests\Feature;

use App\Models\ContentEntry;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivacyNoticeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
    }

    public function test_the_privacy_notice_names_the_controller_and_the_providers(): void
    {
        $this->get('/privacy')->assertOk()
            ->assertSee('Universe Calisthenics Sagl')
            ->assertSee('CHE-410.565.116')
            ->assertSee('Hostpoint AG')
            ->assertSee('Data Privacy Framework')
            ->assertSee('che ci dai a voce')
            ->assertSee('un anno dopo la fine dell')
            ->assertDontSee('consulente')
            ->assertDontSee('Da completare');
    }

    public function test_the_migration_completes_the_privacy_notice_only_if_it_was_not_edited(): void
    {
        $migration = require database_path('migrations/2026_12_04_000500_complete_privacy_notice.php');
        $entry = ContentEntry::where('key', ContentEntry::pageKey('privacy'))->firstOrFail();
        $withText = function (string $text) use ($entry) {
            $data = $entry->fresh()->published;
            $data['sections'][0]['data']['testo'] = $text;
            $entry->forceFill(['published' => $data])->save();
        };

        // Il testo di prima: quello di adesso senza le modifiche.
        $before = ContentSeeder::privacyText();
        foreach (ContentSeeder::PRIVACY_COMPLETION_CHANGES as $old => $new) {
            $this->assertSame(1, substr_count($before, $new));
            $before = str_replace($new, $old, $before);
        }
        $this->assertStringContainsString('nome del fornitore di hosting', $before);

        $withText($before);
        $revisions = $entry->revisions()->count();
        $migration->up();
        $this->assertSame(ContentSeeder::privacyText(), $entry->fresh()->published['sections'][0]['data']['testo']);
        $this->assertSame($revisions + 1, $entry->revisions()->count());

        // Un testo già modificato dal pannello resta com'è.
        $edited = str_replace('[Da completare: data di pubblicazione dell\'informativa]', '1° dicembre 2026', $before);
        $withText($edited);
        $migration->up();
        $this->assertSame($edited, $entry->fresh()->published['sections'][0]['data']['testo']);

        // Con una bozza aperta non cambia nulla.
        $withText($before);
        $entry->refresh()->forceFill(['draft' => $entry->published])->save();
        $migration->up();
        $this->assertSame($before, $entry->fresh()->published['sections'][0]['data']['testo']);
    }

    public function test_the_migration_removes_every_to_verify_mark_and_keeps_the_rest(): void
    {
        $migration = require database_path('migrations/2026_12_04_000600_remove_to_verify_marks.php');

        $plans = ContentEntry::where('key', \App\Content\Documents::PLANS)->firstOrFail();
        $data = $plans->published;
        $data['items'][0] = [...$data['items'][0], 'da_verificare' => true, 'durata' => '[Da verificare: «1»]',
            'comprende' => ['Accesso libero', '[Da completare: cosa comprende]'], 'condizioni' => "Si rinnova.\n[Da completare: disdetta]"];
        $plans->forceFill(['published' => $data])->save();

        $home = ContentEntry::where('key', ContentEntry::pageKey('home'))->firstOrFail();
        $page = $home->published;
        $page['sections'][0]['data']['invito'] = 'La prova è gratuita [da verificare]. Chiamaci [al numero giusto].';
        $home->forceFill(['published' => $page, 'draft' => [...$page, 'meta' => [...$page['meta'], 'titolo' => 'Home [Da verificare]']]])->save();

        $settings = ContentEntry::where('key', \App\Content\Documents::SETTINGS)->firstOrFail();
        $settings->forceFill(['published' => [...$settings->published, 'orari_da_verificare' => true]])->save();

        $revisions = $plans->revisions()->count();
        $migration->up();

        $plan = $plans->fresh()->published['items'][0];
        $this->assertFalse($plan['da_verificare']);
        $this->assertNull($plan['durata']);
        $this->assertSame(['Accesso libero'], $plan['comprende']);
        $this->assertSame('Si rinnova.', $plan['condizioni']);
        $this->assertSame($revisions + 1, $plans->revisions()->count());

        $home->refresh();
        $this->assertSame('La prova è gratuita. Chiamaci [al numero giusto].', $home->published['sections'][0]['data']['invito']);
        $this->assertSame('Home', $home->draft['meta']['titolo']);
        $this->assertFalse($settings->fresh()->published['orari_da_verificare']);

        // Rilanciata non cambia più nulla.
        $migration->up();
        $this->assertSame($revisions + 1, $plans->revisions()->count());
    }

    public function test_the_marks_stay_on_a_privacy_notice_that_could_not_be_completed(): void
    {
        $migration = require database_path('migrations/2026_12_04_000600_remove_to_verify_marks.php');
        $entry = ContentEntry::where('key', ContentEntry::pageKey('privacy'))->firstOrFail();
        $text = 'Testo riscritto. Ultimo aggiornamento: [Da completare: data di pubblicazione dell\'informativa]';
        $data = $entry->published;
        $data['sections'][0]['data']['testo'] = $text;
        $entry->forceFill(['published' => $data])->save();

        $migration->up();

        $this->assertSame($text, $entry->fresh()->published['sections'][0]['data']['testo']);
    }
}
