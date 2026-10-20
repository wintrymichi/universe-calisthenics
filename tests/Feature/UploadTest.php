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

    public function test_a_real_pdf_is_stored_privately_with_a_random_name(): void
    {
        [$client, $plan] = $this->planWithAdmin();

        $this->put(route('admin.plans.update', [$client, $plan]), [
            'data' => $this->planData(),
            'new_file' => UploadedFile::fake()->createWithContent('Scheda Lara <script>.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n"),
        ])->assertSessionHasNoErrors();

        $file = WorkoutPlanFile::sole();
        $this->assertMatchesRegularExpression('#^plans/'.$plan->getKey().'/[0-9a-z]{26}\.pdf$#', $file->path);
        $this->assertSame('scheda-lara-script.pdf', $file->original_name);
        Storage::disk('local')->assertExists($file->path);
        $this->assertStringStartsWith(storage_path('app/private'), config('filesystems.disks.local.root'));
        $this->assertFalse(str_starts_with(config('filesystems.disks.local.root'), public_path()));
    }

    public function test_files_are_checked_by_content_not_by_extension(): void
    {
        [$client, $plan] = $this->planWithAdmin();

        $fakes = [
            'testo rinominato in pdf' => UploadedFile::fake()->createWithContent('scheda.pdf', 'non sono un pdf'),
            'php travestito da foto' => UploadedFile::fake()->createWithContent('foto.jpg', '<?php system($_GET["c"]); ?>'),
            'html travestito da excel' => UploadedFile::fake()->createWithContent('scheda.xlsx', '<html><script>alert(1)</script></html>'),
            'tipo non ammesso' => UploadedFile::fake()->createWithContent('script.php', '<?php echo 1; ?>'),
            'svg' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'),
        ];

        foreach ($fakes as $case => $upload) {
            $this->from(route('admin.plans.edit', [$client, $plan]))
                ->put(route('admin.plans.update', [$client, $plan]), ['data' => $this->planData(), 'new_file' => $upload])
                ->assertSessionHasErrors('new_file', "Caso: {$case}");
        }

        $this->assertSame(0, WorkoutPlanFile::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_too_large_files_are_refused(): void
    {
        [$client, $plan] = $this->planWithAdmin();

        $this->put(route('admin.plans.update', [$client, $plan]), [
            'data' => $this->planData(),
            'new_file' => UploadedFile::fake()->create('grande.pdf', 16 * 1024, 'application/pdf'),
        ])->assertSessionHasErrors('new_file');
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
    private function planWithAdmin(): array
    {
        $this->actingAsAdmin();
        $client = $this->client();

        return [$client, $this->planFor($client, publish: false)];
    }

    private function planData(): array
    {
        return ['title' => 'Ottobre 2026', 'trainer' => 'Patrick'];
    }
}
