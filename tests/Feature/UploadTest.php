<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\WorkoutPlanFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('media');
    }

    public function test_a_real_pdf_is_stored_privately_with_a_random_name_and_published(): void
    {
        $this->actingAsAdmin();
        $client = $this->client();

        $this->post(route('admin.plans.store', $client), [
            'title' => 'Ottobre 2026',
            'notes' => 'Riscaldamento prima di tutto.',
            'pdf' => $this->pdf('Scheda Lara <script>.pdf'),
            'publish' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.clients.show', $client));

        $plan = $client->workoutPlans()->sole();
        $file = WorkoutPlanFile::sole();
        $this->assertTrue($plan->isPublished());
        $this->assertSame($file->getKey(), $plan->publishedPdfId());
        $this->assertSame('Riscaldamento prima di tutto.', $plan->published['notes']);
        $this->assertMatchesRegularExpression('#^plans/'.$plan->getKey().'/[0-9a-z]{26}\.pdf$#', $file->path);
        $this->assertSame('scheda-lara-script.pdf', $file->original_name);
        Storage::disk('local')->assertExists($file->path);
        $this->assertStringStartsWith(storage_path('app/private'), config('filesystems.disks.local.root'));
        $this->assertFalse(str_starts_with(config('filesystems.disks.local.root'), public_path()));
    }

    public function test_without_the_publish_tick_the_plan_stays_a_draft(): void
    {
        $this->actingAsAdmin();
        $client = $this->client();

        $this->post(route('admin.plans.store', $client), ['title' => 'Novembre', 'pdf' => $this->pdf(), 'publish' => '0'])
            ->assertSessionHasNoErrors();

        $plan = $client->workoutPlans()->sole();
        $this->assertFalse($plan->isPublished());
        $this->assertNotNull($plan->workingPdfId());

        $this->actingAs($client)->get(route('client.plans.index'))->assertDontSee('Novembre');
    }

    public function test_files_are_checked_by_content_not_by_extension(): void
    {
        $this->actingAsAdmin();
        $client = $this->client();

        $fakes = [
            'testo rinominato in pdf' => UploadedFile::fake()->createWithContent('scheda.pdf', 'non sono un pdf'),
            'pdf senza la fine' => UploadedFile::fake()->createWithContent('scheda.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n"),
            'pdf con javascript' => UploadedFile::fake()->createWithContent('scheda.pdf', "%PDF-1.4\n1 0 obj\n<< /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >>\nendobj\n%%EOF\n"),
            'pdf che apre programmi' => UploadedFile::fake()->createWithContent('scheda.pdf', "%PDF-1.4\n1 0 obj\n<< /S /Launch /F (cmd.exe) >>\nendobj\n%%EOF\n"),
            'pdf con javascript scritto in esadecimale' => UploadedFile::fake()->createWithContent('scheda.pdf', "%PDF-1.4\n1 0 obj\n<< /OpenAction << /S /Java#53cript /J#53 (app.alert(1)) >> >>\nendobj\n%%EOF\n"),
            'pdf con javascript in un flusso compresso' => UploadedFile::fake()->createWithContent('scheda.pdf', $this->compressedPdf('<< /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >>')),
            'flusso di oggetti travestito da immagine' => UploadedFile::fake()->createWithContent('scheda.pdf', $this->compressedPdf('<< /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >>', '/Type /ObjStm /N 1 /First 0 /Subtype /Image')),
            'flusso di oggetti in esadecimale' => UploadedFile::fake()->createWithContent('scheda.pdf', $this->pdfWithStream(bin2hex('<< /S /JavaScript /JS (x) >>').'>', '/Type /ObjStm /N 1 /First 0 /Filter /ASCIIHexDecode')),
            'flusso di oggetti in ascii85' => UploadedFile::fake()->createWithContent('scheda.pdf', $this->pdfWithStream('9jqo^BlbD-BleB1DJ+*+F(f,q~>', '/Type /ObjStm /N 1 /First 0 /Filter [/ASCII85Decode /FlateDecode]')),
            'flusso di oggetti con predittore' => UploadedFile::fake()->createWithContent('scheda.pdf', $this->compressedPdf('<< /S /JavaScript >>', '/Type /ObjStm /N 1 /First 0 /DecodeParms << /Predictor 12 /Columns 4 >>')),
            'filtro scritto in un altro oggetto' => UploadedFile::fake()->createWithContent('scheda.pdf', $this->pdfWithStream(bin2hex('<< /S /JavaScript /JS (x) >>').'>', '/Type /ObjStm /N 1 /First 0 /Filter 7 0 R')),
            'tipo scritto in un altro oggetto' => UploadedFile::fake()->createWithContent('scheda.pdf', $this->pdfWithStream(bin2hex('<< /S /JavaScript /JS (x) >>').'>', '/Type 9 0 R /N 1 /First 0 /Filter /ASCIIHexDecode')),
            'flusso di oggetti senza tipo' => UploadedFile::fake()->createWithContent('scheda.pdf', $this->pdfWithStream(bin2hex('<< /S /JavaScript /JS (x) >>').'>', '/N 1 /First 0 /Filter /ASCIIHexDecode')),
            'flusso di oggetti troncato' => UploadedFile::fake()->createWithContent('scheda.pdf', $this->pdfWithStream(substr(gzcompress(str_repeat('x', 5000).'/JavaScript'), 0, 20), '/Type /ObjStm /N 1 /First 0 /Filter /FlateDecode')),
            'pdf con file incorporati' => UploadedFile::fake()->createWithContent('scheda.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /EmbeddedFile >>\nendobj\n%%EOF\n"),
            'pdf con estensione diversa' => $this->pdf('scheda.txt'),
            'foto' => UploadedFile::fake()->image('scheda.jpg', 200, 200),
            'excel' => UploadedFile::fake()->createWithContent('scheda.xlsx', "PK\x03\x04prova"),
            'php travestito' => UploadedFile::fake()->createWithContent('scheda.pdf', '<?php system($_GET["c"]); ?>'),
            'svg' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'),
        ];

        foreach ($fakes as $case => $upload) {
            $this->from(route('admin.plans.create', $client))
                ->post(route('admin.plans.store', $client), ['title' => 'Prova', 'pdf' => $upload, 'publish' => '1'])
                ->assertSessionHasErrors('pdf', "Caso: {$case}");
        }

        $this->assertSame(0, $client->workoutPlans()->count());
        $this->assertSame(0, WorkoutPlanFile::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_too_large_files_and_missing_files_are_refused(): void
    {
        $this->actingAsAdmin();
        $client = $this->client();

        $this->post(route('admin.plans.store', $client), [
            'title' => 'Grande',
            'pdf' => UploadedFile::fake()->create('grande.pdf', 16 * 1024, 'application/pdf'),
        ])->assertSessionHasErrors('pdf');

        $this->post(route('admin.plans.store', $client), ['title' => 'Senza file'])->assertSessionHasErrors('pdf');
        $this->assertSame(0, $client->workoutPlans()->count());
    }

    public function test_a_new_pdf_goes_into_the_draft_and_the_client_keeps_the_old_one_until_publishing(): void
    {
        [$client, $plan] = $this->planWithAdmin();
        $old = $this->fileFor($plan);
        $plan->saveDraft([...$plan->working(), 'pdf' => $old->getKey()]);
        $plan->publish($this->admin());

        $this->put(route('admin.plans.update', [$client, $plan]), [
            'data' => ['title' => 'Ottobre 2026'],
            'pdf' => $this->pdf('nuova.pdf'),
        ])->assertSessionHasNoErrors();

        $plan->refresh();
        $new = $plan->workingPdfId();
        $this->assertNotSame($old->getKey(), $new);
        $this->assertSame($old->getKey(), $plan->publishedPdfId());

        // Un secondo PDF nella stessa bozza prende il posto del primo, che nessuna versione usa più.
        $this->put(route('admin.plans.update', [$client, $plan]), [
            'data' => ['title' => 'Ottobre 2026'],
            'pdf' => $this->pdf('ancora.pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertFalse(WorkoutPlanFile::whereKey($new)->exists());

        // Salvare senza file tiene il PDF della bozza.
        $this->put(route('admin.plans.update', [$client, $plan]), ['data' => ['title' => 'Ottobre bis']])->assertSessionHasNoErrors();
        $draftPdf = $plan->refresh()->workingPdfId();
        $this->assertNotNull($draftPdf);

        $this->post(route('admin.plans.publish', [$client, $plan]))->assertSessionHasNoErrors();
        $this->assertSame($draftPdf, $plan->refresh()->publishedPdfId());
        // Il vecchio PDF resta per la versione precedente, che si può ripristinare.
        $this->assertTrue(WorkoutPlanFile::whereKey($old->getKey())->exists());
    }

    public function test_a_plan_without_pdf_cannot_be_published(): void
    {
        [$client, $plan] = $this->planWithAdmin();

        $this->post(route('admin.plans.publish', [$client, $plan]))->assertSessionHasErrors('pdf');
        $this->assertFalse($plan->refresh()->isPublished());
    }

    public function test_the_client_sees_the_pdf_viewer_and_the_download_button(): void
    {
        $client = $this->client();
        $plan = $this->planFor($client, ['title' => 'Forza fase 2']);
        $file = $this->fileFor($plan);
        $plan->saveDraft([...$plan->published, 'pdf' => $file->getKey()]);
        $plan->publish($this->admin());
        $empty = $this->planFor($client, ['title' => 'Vecchia', 'starts_on' => '2020-01-01', 'ends_on' => '2020-02-01']);

        $this->actingAs($client);
        $this->get(route('client.plans.index'))->assertOk()
            ->assertSee('data-pdf-viewer', false)
            ->assertSee('data-src="'.route('client.plans.pdf', $plan).'"', false)
            ->assertSee('Scarica il PDF');
        $this->get(route('client.plans.show', $empty))->assertOk()
            ->assertDontSee('data-pdf-viewer', false)
            ->assertSee('non è ancora disponibile');
        $this->get(route('client.plans.pdf', $empty))->assertNotFound();
    }

    public function test_photos_are_re_encoded_without_exif_and_renamed(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.media.store'), [
            'files' => [UploadedFile::fake()->image('IMG_0001 casa mia.jpg', 1200, 800)],
            'alt' => 'Due atleti alla sbarra',
        ])->assertSessionHasNoErrors();

        $media = Media::sole();
        $this->assertMatchesRegularExpression('/^[0-9a-z]{26}$/', $media->getKey());
        foreach ($media->variants as $path) {
            $this->assertMatchesRegularExpression('#^media/[0-9a-z]{26}/\d+\.webp$#', $path);
            Storage::disk('media')->assertExists(substr($path, strlen('media/')));
        }
        $this->assertSame('Due atleti alla sbarra', $media->alt);
    }

    public function test_large_photos_get_versions_for_big_and_sharp_screens_but_are_never_enlarged(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.media.store'), [
            'files' => [UploadedFile::fake()->image('grande.jpg', 3600, 2400), UploadedFile::fake()->image('piccola.jpg', 1200, 800)],
        ])->assertSessionHasNoErrors();

        [$large, $small] = [Media::where('width', 3600)->sole(), Media::where('width', 1200)->sole()];
        $this->assertSame([480, 960, 1600, 2400, 3200], array_keys($large->variants));
        $this->assertSame([480, 960, 1200], array_keys($small->variants));

        // Per le foto grandi del sito il browser non può scegliere le versioni strette.
        $this->assertStringNotContainsString('/480.webp', $large->srcset(1600));
        $this->assertStringNotContainsString('/960.webp', $large->srcset(1600));
        $this->assertStringContainsString('/3200.webp 3200w', $large->srcset(1600));
        // Se la foto è più stretta del minimo resta la sua versione più larga.
        $this->assertStringEndsWith('/1200.webp 1200w', $small->srcset(1600));
        $this->assertStringNotContainsString('960.webp', $small->srcset(1600));
        $this->get(route('admin.media.edit', $large))->assertSee('480, 960, 1600, 2400, 3200 px');
        // Anche nel pannello l'anteprima è in alta risoluzione e le miniature non usano la versione da 480.
        $this->get(route('admin.media.edit', $large))->assertSee('/2400.webp', false)->assertDontSee('/480.webp', false);
        $this->get(route('admin.media.index'))->assertSee('/960.webp', false)->assertDontSee('/480.webp', false);
    }

    public function test_replacing_a_photo_keeps_it_everywhere_it_is_used_and_removes_the_old_files(): void
    {
        $this->actingAsAdmin();
        $this->post(route('admin.media.store'), ['files' => [UploadedFile::fake()->image('vecchia.jpg', 800, 600)], 'alt' => 'La sala'])
            ->assertSessionHasNoErrors();
        $media = Media::sole();
        $oldFiles = Storage::disk('media')->allFiles($media->id);

        $this->get(route('admin.media.edit', $media))->assertOk()->assertSee('Sostituisci il file')->assertSee('Piccola');

        $this->post(route('admin.media.replace', $media), ['file' => UploadedFile::fake()->image('nuova.jpg', 2600, 1700)])
            ->assertRedirect(route('admin.media.edit', $media))
            ->assertSessionHasNoErrors();

        $fresh = $media->fresh();
        $this->assertSame($media->id, $fresh->id);
        $this->assertSame('La sala', $fresh->alt);
        $this->assertSame(2600, $fresh->width);
        $this->assertSame([480, 960, 1600, 2400, 2600], array_keys($fresh->variants));
        foreach ($fresh->variants as $path) {
            // Cartella nuova: nessuna cache può mostrare ancora la foto vecchia.
            $this->assertMatchesRegularExpression('#^media/[0-9a-z]{26}/\d+\.webp$#', $path);
            $this->assertStringStartsNotWith('media/'.$media->id.'/', $path);
            Storage::disk('media')->assertExists(substr($path, strlen('media/')));
        }
        foreach ($oldFiles as $file) {
            Storage::disk('media')->assertMissing($file);
        }

        // Non si sostituisce con un file che non è una foto, e la foto resta com'era.
        $this->post(route('admin.media.replace', $media), ['file' => UploadedFile::fake()->createWithContent('x.png', '<?php echo 1;')])
            ->assertSessionHasErrors('file');
        $this->assertSame($fresh->variants, $media->fresh()->variants);

        // Eliminandola spariscono anche i file nella cartella nuova.
        $this->delete(route('admin.media.destroy', $media))->assertRedirect();
        $this->assertSame([], Storage::disk('media')->allFiles());
    }

    public function test_the_panel_can_send_photos_one_at_a_time_and_get_a_json_answer(): void
    {
        $this->actingAsAdmin();

        $this->postJson(route('admin.media.store'), ['files' => [UploadedFile::fake()->image('una.jpg', 800, 600)]])
            ->assertOk()->assertJson(['caricate' => 1]);
        $this->postJson(route('admin.media.store'), ['files' => [UploadedFile::fake()->createWithContent('x.png', '<?php echo 1;')]])
            ->assertUnprocessable()->assertJsonValidationErrors('files.0');

        $this->assertSame(1, Media::count());
    }

    public function test_all_photos_can_be_deleted_and_disappear_from_the_content(): void
    {
        $this->seed(\Database\Seeders\ContentSeeder::class);
        $this->actingAsAdmin();
        $this->post(route('admin.media.store'), ['files' => [
            UploadedFile::fake()->image('a.jpg', 800, 600),
            UploadedFile::fake()->image('b.jpg', 800, 600),
        ]])->assertSessionHasNoErrors();
        [$a, $b] = Media::orderBy('id')->get()->all();

        $home = \App\Models\ContentEntry::where('key', \App\Models\ContentEntry::pageKey('home'))->firstOrFail();
        $data = $home->published;
        foreach ($data['sections'] as &$section) {
            if ($section['type'] === 'apertura') {
                $section['data']['immagine'] = $a->id;
                $section['data']['altre_foto'] = [$b->id];
            }
            if ($section['type'] === 'galleria') {
                $section['data']['scelte'] = [$a->id, $b->id];
            }
        }
        unset($section);
        $home->forceFill(['published' => $data, 'draft' => $data])->save();

        $this->withConfirmedPassword()->get(route('admin.media.delete-all'))->assertOk()
            ->assertSee('tutte le 2 foto')->assertSee('Home');

        // Senza la parola di conferma non succede nulla.
        $this->withConfirmedPassword()->delete(route('admin.media.destroy-all'), ['conferma' => 'elimina'])
            ->assertSessionHasErrors('conferma');
        $this->assertSame(2, Media::count());

        $this->withConfirmedPassword()->delete(route('admin.media.destroy-all'), ['conferma' => 'ELIMINA'])
            ->assertRedirect(route('admin.media.index'));

        $this->assertSame(0, Media::count());
        $this->assertSame([], Storage::disk('media')->allFiles());
        foreach (['published', 'draft'] as $version) {
            $sections = collect($home->fresh()->{$version}['sections']);
            $this->assertNull($sections->firstWhere('type', 'apertura')['data']['immagine']);
            $this->assertSame([], $sections->firstWhere('type', 'apertura')['data']['altre_foto']);
            $this->assertSame([], $sections->firstWhere('type', 'galleria')['data']['scelte']);
        }
        auth()->logout();
        $this->get('/')->assertOk();
    }

    public function test_only_admins_can_delete_all_photos(): void
    {
        $this->actingAsAdmin();
        $this->post(route('admin.media.store'), ['files' => [UploadedFile::fake()->image('a.jpg', 800, 600)]])->assertSessionHasNoErrors();
        auth()->logout();

        $this->actingAs($this->client());
        $this->delete(route('admin.media.destroy-all'), ['conferma' => 'ELIMINA'])->assertForbidden();
        $this->get(route('admin.media.delete-all'))->assertForbidden();
        $this->assertSame(1, Media::count());
    }

    public function test_photo_uploads_refuse_non_images(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.media.store'), [
            'files' => [UploadedFile::fake()->createWithContent('foto.png', '<?php echo "ciao"; ?>')],
        ])->assertSessionHasErrors();

        $this->assertSame(0, Media::count());
        $this->assertSame([], Storage::disk('media')->allFiles());
    }

    /**
     * @return array{0: \App\Models\User, 1: \App\Models\WorkoutPlan}
     */
    public function test_compressed_pdfs_are_accepted_unless_they_hide_something(): void
    {
        $this->actingAsAdmin();
        $client = $this->client();

        // Un PDF normale con il contenuto della pagina compresso si carica.
        $this->post(route('admin.plans.store', $client), [
            'title' => 'Compresso',
            'pdf' => UploadedFile::fake()->createWithContent('scheda.pdf', $this->compressedPdf("BT /F1 12 Tf 72 712 Td (Squat 3x10) Tj ET\n")),
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, $client->workoutPlans()->count());

        // Così anche un flusso di oggetti compresso con FlateDecode semplice, come lo salvano Word e LibreOffice.
        $this->post(route('admin.plans.store', $client), [
            'title' => 'Oggetti',
            'pdf' => UploadedFile::fake()->createWithContent('scheda.pdf', $this->compressedPdf('3 0 << /Type /Page >>', '/Type /ObjStm /N 1 /First 4')),
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, $client->workoutPlans()->count());

        // Un flusso che decompresso diventa enorme è fatto per non farsi controllare: si rifiuta.
        $this->post(route('admin.plans.store', $client), [
            'title' => 'Bomba',
            'pdf' => UploadedFile::fake()->createWithContent('scheda.pdf', $this->compressedPdf(str_repeat('A', 40 * 1024 * 1024))),
        ])->assertSessionHasErrors('pdf');
        $this->assertSame(2, $client->workoutPlans()->count());
    }

    private function compressedPdf(string $stream, string $dictionary = ''): string
    {
        return $this->pdfWithStream(gzcompress($stream, 9), trim($dictionary.' /Filter /FlateDecode'));
    }

    private function pdfWithStream(string $data, string $dictionary): string
    {
        return "%PDF-1.5\n1 0 obj\n<< /Type /Catalog >>\nendobj\n2 0 obj\n<< /Length ".strlen($data)." {$dictionary} >>\nstream\n"
            .$data."\nendstream\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    }

    private function planWithAdmin(): array
    {
        $this->actingAsAdmin();
        $client = $this->client();

        return [$client, $this->planFor($client, publish: false)];
    }

    private function pdf(string $name = 'scheda.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
    }
}
