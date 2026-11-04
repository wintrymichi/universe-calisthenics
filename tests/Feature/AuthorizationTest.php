<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\ContentEntry;
use App\Models\Media;
use App\Models\User;
use App\Models\WorkoutPlan;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_login_page(): void
    {
        foreach (['/gestione', '/gestione/clienti', '/area-clienti', '/account/password'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_clients_get_forbidden_on_every_admin_route(): void
    {
        [$parameters] = $this->fixtures();
        $this->actingAs($this->client());

        foreach ($this->adminRoutes() as $route) {
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $values = $route->getName() === 'admin.content.restore'
                    ? [...$parameters, 'revision' => $parameters['contentRevision']]
                    : $parameters;
                $url = route($route->getName(), array_intersect_key($values, array_flip($route->parameterNames())));

                $this->withConfirmedPassword()
                    ->call($method, $url, ['_token' => csrf_token()])
                    ->assertForbidden();
            }
        }
    }

    public function test_admins_cannot_open_the_client_area(): void
    {
        $this->actingAsAdmin();

        $this->get('/area-clienti')->assertForbidden();
    }

    public function test_a_client_cannot_open_another_clients_plan_or_attachment(): void
    {
        Storage::fake('local');
        $lara = $this->client();
        $marco = $this->client();
        $plan = $this->planFor($marco);
        $file = $this->fileFor($plan);
        $plan->saveDraft([...$plan->published, 'pdf' => $file->getKey()]);
        $plan->publish($this->admin());

        $this->actingAs($marco);
        $this->get(route('client.plans.show', $plan))->assertOk()->assertSee(route('client.plans.pdf', $plan));
        $this->get(route('client.plans.pdf', $plan))->assertOk();

        // Stessi indirizzi, ma con l'account di un altro cliente: la scheda per lui non esiste.
        $this->actingAs($lara);
        $this->get(route('client.plans.show', $plan))->assertNotFound();
        $this->get(route('client.plans.pdf', $plan))->assertNotFound();
        $this->get('/area-clienti')->assertOk()->assertDontSee('Ottobre 2026');
    }

    public function test_a_pdf_of_another_plan_cannot_be_published_through_your_own(): void
    {
        Storage::fake('local');
        $lara = $this->client();
        $own = $this->planFor($lara);
        $other = $this->planFor($this->client());
        $foreign = $this->fileFor($other);

        // Anche se una versione citasse l'ID del PDF di un'altra scheda, si cerca solo tra i file di questa.
        $own->saveDraft([...$own->published, 'pdf' => $foreign->getKey()]);
        $own->publish($this->admin());

        $this->actingAs($lara)
            ->get(route('client.plans.pdf', $own))
            ->assertNotFound();
    }

    public function test_drafts_and_draft_attachments_stay_hidden_from_the_client(): void
    {
        Storage::fake('local');
        $lara = $this->client();
        $draftOnly = $this->planFor($lara, ['title' => 'Bozza segreta'], publish: false);

        $published = $this->planFor($lara, ['title' => 'Settembre 2026']);
        $file = $this->fileFor($published);
        $published->saveDraft([...$published->published, 'title' => 'Titolo nuovo', 'pdf' => $file->getKey()]);

        $this->actingAs($lara);
        $this->get(route('client.plans.show', $draftOnly))->assertNotFound();
        $this->get('/area-clienti')->assertDontSee('Bozza segreta')->assertDontSee('Titolo nuovo')->assertSee('Settembre 2026');
        $this->get(route('client.plans.pdf', $published))->assertNotFound();

        $published->publish($this->admin());
        $this->get(route('client.plans.pdf', $published))->assertOk();
    }

    public function test_admin_urls_check_that_plan_and_attachment_belong_together(): void
    {
        Storage::fake('local');
        $lara = $this->client();
        $marco = $this->client();
        $marcoPlan = $this->planFor($marco);
        $laraPlan = $this->planFor($lara);
        $laraFile = $this->fileFor($laraPlan);
        $this->actingAsAdmin();

        $this->get(route('admin.plans.edit', [$lara, $marcoPlan]))->assertNotFound();
        $this->get(route('admin.plans.files.show', [$marco, $marcoPlan, $laraFile]))->assertNotFound();
        $this->get(route('admin.plans.files.show', [$lara, $laraPlan, $laraFile]))->assertOk();

        // Un amministratore non è un "cliente": le pagine dei clienti non lo trovano.
        $this->get(route('admin.clients.show', $this->admin()))->assertNotFound();
    }

    public function test_attachment_downloads_cannot_be_rendered_as_pages(): void
    {
        Storage::fake('local');
        $lara = $this->client();
        $plan = $this->planFor($lara);
        $file = $this->fileFor($plan);
        $plan->saveDraft([...$plan->published, 'pdf' => $file->getKey()]);
        $plan->publish($this->admin());

        $response = $this->actingAs($lara)->get(route('client.plans.pdf', $plan));

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_preview_of_drafts_is_only_for_admins(): void
    {
        $this->seed(ContentSeeder::class);
        $home = ContentEntry::where('key', ContentEntry::pageKey('home'))->firstOrFail();
        $data = $home->published;
        $data['sections'][0]['data']['titolo'] = 'Titolo in bozza';
        $home->saveDraft($data);

        // Un cliente non può attivare l'anteprima, e i visitatori vedono solo la versione pubblicata.
        $this->actingAs($this->client());
        $this->post(route('admin.preview.start'))->assertForbidden();
        $this->withSession(['content_preview' => true])->get('/')->assertDontSee('Titolo in bozza');

        $this->actingAsAdmin();
        $this->post(route('admin.preview.start'), ['to' => '/'])->assertRedirect('/');
        $this->get('/')->assertSee('Titolo in bozza')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_preview_redirect_stays_on_this_site(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.preview.start'), ['to' => 'https://esempio.invalid/'])->assertRedirect('/');
        $this->post(route('admin.preview.start'), ['to' => '//esempio.invalid/'])->assertRedirect('/');
    }

    /**
     * @return array<int, Route>
     */
    private function adminRoutes(): array
    {
        return array_values(array_filter(
            RouteFacade::getRoutes()->getRoutes(),
            fn (Route $route) => str_starts_with((string) $route->getName(), 'admin.'),
        ));
    }

    /**
     * Valori reali per ogni parametro delle rotte del pannello.
     *
     * @return array{0: array<string, mixed>}
     */
    private function fixtures(): array
    {
        Storage::fake('local');
        $this->seed(ContentSeeder::class);

        $client = $this->client();
        $plan = $this->planFor($client);
        $file = $this->fileFor($plan);
        $entry = ContentEntry::firstOrFail();
        $media = new Media(['original_name' => 'foto', 'alt' => '', 'width' => 10, 'height' => 10, 'variants' => []]);
        $media->id = '01jaaaaaaaaaaaaaaaaaaaaaaa';
        $media->save();
        $membership = $client->memberships()->create(['kind' => 'entries', 'name' => '10 ingressi', 'entries_total' => 10, 'starts_on' => '2026-10-01']);
        $membershipEntry = $membership->entries()->create(['used_on' => '2026-10-02']);
        $message = ContactMessage::create(['name' => 'Chi scrive', 'email' => 'chi@example.test', 'interest' => 'altro', 'message' => 'Messaggio di prova.']);

        return [[
            'client' => $client->getKey(),
            'workoutPlan' => $plan->getKey(),
            'file' => $file->getKey(),
            'revision' => $plan->revisions()->value('id'),
            'entry' => $entry->getKey(),
            'contentRevision' => $entry->revisions()->value('id'),
            'slug' => 'home',
            'section' => 'sezione',
            'collection' => 'abbonamenti',
            'item' => 'voce',
            'media' => $media->getKey(),
            'membership' => $membership->getKey(),
            'membershipEntry' => $membershipEntry->getKey(),
            'message' => $message->getKey(),
            'admin' => User::factory()->admin()->create()->getKey(),
        ]];
    }
}
