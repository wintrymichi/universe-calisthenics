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
            ->assertDontSee('nome del fornitore di hosting')
            ->assertDontSee('data di pubblicazione dell');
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
}
