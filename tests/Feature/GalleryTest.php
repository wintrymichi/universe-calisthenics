<?php

namespace Tests\Feature;

use App\Models\ContentEntry;
use App\Models\Media;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Foto dell'apertura che si alternano e galleria di foto con le foto in grande.
 */
class GalleryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('media');
        $this->seed(ContentSeeder::class);
    }

    public function test_the_opening_photo_alternates_with_photos_chosen_or_uploaded_together(): void
    {
        $this->actingAsAdmin();
        [$main, $chosen] = $this->libraryPhotos(2);
        $opening = $this->sectionOfType('apertura');

        $this->put(route('admin.sections.update', ['home', $opening['id']]), [
            'data' => [...$opening['data'], 'immagine' => $main->id, 'altre_foto' => ['', $chosen->id, $chosen->id]],
            'upload' => ['altre_foto' => [
                UploadedFile::fake()->image('sala.jpg', 800, 600),
                UploadedFile::fake()->image('sbarre.jpg', 800, 600),
            ]],
        ])->assertSessionHasNoErrors();

        // La foto già scelta resta una volta sola, quelle caricate vanno in fondo.
        $saved = $this->sectionOfType('apertura', draft: true)['data']['altre_foto'];
        $this->assertCount(3, $saved);
        $this->assertSame($chosen->id, $saved[0]);
        $this->assertSame(4, Media::count());

        $this->publishHome();
        auth()->logout();

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('class="slides slides--n4"', $html);
        $this->assertSame(3, substr_count($html, 'slides__item slides__item--extra'));
        $this->assertStringContainsString('Ferma le foto che cambiano', $html);
        // Le foto in più sono decorative e si caricano dopo la prima.
        $this->assertMatchesRegularExpression('/class="slides__item slides__item--extra"[^>]*alt=""[^>]*loading="lazy"/s', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function test_without_other_photos_the_opening_stays_as_before(): void
    {
        $this->actingAsAdmin();
        [$main] = $this->libraryPhotos(1);
        $opening = $this->sectionOfType('apertura');

        $this->put(route('admin.sections.update', ['home', $opening['id']]), [
            'data' => [...$opening['data'], 'immagine' => $main->id],
        ])->assertSessionHasNoErrors();
        $this->publishHome();
        auth()->logout();

        $this->get('/')->assertOk()->assertDontSee('slides', false)->assertSee($main->url(1600), false);
    }

    public function test_a_field_with_many_photos_refuses_more_than_its_maximum(): void
    {
        $this->actingAsAdmin();
        $photos = $this->manyLibraryPhotos(47);
        $opening = $this->sectionOfType('apertura');

        $this->put(route('admin.sections.update', ['home', $opening['id']]), [
            'data' => [...$opening['data'], 'altre_foto' => collect($photos)->pluck('id')->all()],
            'upload' => ['altre_foto' => [UploadedFile::fake()->image('una-di-troppo.jpg', 400, 300)]],
        ])->assertSessionHasErrors('data.altre_foto');

        $this->assertSame(47, Media::count());

        $this->put(route('admin.sections.update', ['home', $opening['id']]), [
            'data' => [...$opening['data'], 'altre_foto' => ['non-esiste-questa-foto-xxxx']],
        ])->assertSessionHasErrors('data.altre_foto.0');
    }

    public function test_the_opening_alternates_up_to_48_photos_each_loaded_only_when_its_turn_comes(): void
    {
        $this->actingAsAdmin();
        $others = $this->manyLibraryPhotos(48);
        $main = array_shift($others);
        $opening = $this->sectionOfType('apertura');

        $this->put(route('admin.sections.update', ['home', $opening['id']]), [
            'data' => [...$opening['data'], 'immagine' => $main->id, 'altre_foto' => collect($others)->pluck('id')->all()],
        ])->assertSessionHasNoErrors();
        $this->publishHome();
        auth()->logout();

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('class="slides slides--n48"', $html);
        $this->assertSame(47, substr_count($html, 'slides__item slides__item--extra'));
        $this->assertSame(47, preg_match_all('/class="slides__item slides__item--extra"[^>]*loading="lazy"/s', $html));

        // Il foglio di stile ha l'animazione per ogni numero di foto possibile.
        $css = file_get_contents(resource_path('css/motion.css'));
        $this->assertStringContainsString('.slides--n48 .slides__item--extra', $css);
        $this->assertStringContainsString('.slides__item:nth-child(48)', $css);
    }

    public function test_the_home_gallery_shows_only_once_photos_are_chosen_and_opens_them_large(): void
    {
        // Appena installata la galleria è vuota e non compare.
        $this->get('/')->assertOk()->assertDontSee('La palestra in foto')->assertDontSee('lightbox', false);

        $this->actingAsAdmin();
        $photos = $this->libraryPhotos(5);
        $gallery = $this->sectionOfType('galleria');

        $this->get(route('admin.sections.edit', ['home', $gallery['id']]))->assertOk()
            ->assertSee('name="data[scelte][]"', false)
            ->assertSee('name="upload[scelte][]"', false);

        $this->put(route('admin.sections.update', ['home', $gallery['id']]), [
            'data' => [...$gallery['data'], 'scelte' => collect($photos)->pluck('id')->all()],
        ])->assertSessionHasNoErrors();
        $this->publishHome();
        auth()->logout();

        $html = $this->get('/')->assertOk()->getContent();
        $base = $gallery['id'];
        $this->assertStringContainsString('La palestra in foto', $html);
        $this->assertStringContainsString('gallery gallery--mosaic', $html);
        $this->assertStringContainsString('href="#'.$base.'-foto-1"', $html);
        $this->assertStringContainsString('id="'.$base.'-foto-5"', $html);
        $this->assertStringContainsString('5 / 5', $html);
        // Dalla prima foto si torna all'ultima e dall'ultima alla prima.
        $this->assertMatchesRegularExpression('/id="'.$base.'-foto-1".*?lightbox__nav--prev" href="#'.$base.'-foto-5"/s', $html);
        $this->assertMatchesRegularExpression('/id="'.$base.'-foto-5".*?lightbox__nav--next" href="#'.$base.'-foto-1"/s', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function test_photos_used_in_a_gallery_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();
        [$photo] = $this->libraryPhotos(1);
        $gallery = $this->sectionOfType('galleria');

        $this->put(route('admin.sections.update', ['home', $gallery['id']]), [
            'data' => [...$gallery['data'], 'scelte' => [$photo->id]],
        ])->assertSessionHasNoErrors();

        $this->withConfirmedPassword()->delete(route('admin.media.destroy', $photo))->assertSessionHasErrors('media');
        $this->assertModelExists($photo);
    }

    public function test_migration_adds_an_empty_gallery_before_the_contacts_only_once(): void
    {
        $migration = require database_path('migrations/2026_12_04_000100_add_gallery_to_home.php');
        $entry = ContentEntry::where('key', ContentEntry::pageKey('home'))->firstOrFail();
        $withoutGallery = $entry->published;
        $withoutGallery['sections'] = array_values(array_filter($withoutGallery['sections'], fn ($s) => $s['type'] !== 'galleria'));
        $entry->forceFill(['published' => $withoutGallery, 'draft' => null])->save();

        $migration->up();
        $migration->up();

        $types = array_column($entry->fresh()->published['sections'], 'type');
        $this->assertSame(1, count(array_keys($types, 'galleria', true)));
        $this->assertSame(array_search('contatti', $types, true) - 1, array_search('galleria', $types, true));
        $this->get('/')->assertOk()->assertDontSee('La palestra in foto');
    }

    /**
     * @return array<int, Media>
     */
    private function libraryPhotos(int $count): array
    {
        $files = [];
        for ($i = 1; $i <= $count; $i++) {
            $files[] = UploadedFile::fake()->image("palestra-{$i}.jpg", 800, 600);
        }
        $this->post(route('admin.media.store'), ['files' => $files, 'alt' => 'La palestra'])->assertSessionHasNoErrors();

        return Media::orderBy('id')->get()->all();
    }

    /**
     * Tante foto nella libreria senza caricarle una per una: copie della stessa foto.
     *
     * @return array<int, Media>
     */
    private function manyLibraryPhotos(int $count): array
    {
        [$first] = $this->libraryPhotos(1);
        for ($i = 2; $i <= $count; $i++) {
            Media::create($first->only(['original_name', 'alt', 'width', 'height', 'variants', 'uploaded_by']));
        }

        return Media::orderBy('id')->get()->all();
    }

    private function sectionOfType(string $type, bool $draft = false): array
    {
        $entry = ContentEntry::where('key', ContentEntry::pageKey('home'))->firstOrFail();
        $page = $draft ? $entry->draft : ($entry->draft ?? $entry->published);

        return collect($page['sections'])->firstWhere('type', $type);
    }

    private function publishHome(): void
    {
        $entry = ContentEntry::where('key', ContentEntry::pageKey('home'))->firstOrFail();
        $this->post(route('admin.content.publish', $entry))->assertRedirect();
    }
}
