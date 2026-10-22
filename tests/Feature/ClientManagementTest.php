<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkoutPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class ClientManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_a_client_with_a_temporary_password(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.clients.store'), [
            'first_name' => 'Lara',
            'last_name' => 'Bianchi',
            'email' => ' Lara@Example.TEST ',
        ])->assertRedirect()->assertSessionHas('temporary_password');

        $client = User::where('email', 'lara@example.test')->sole();
        $temporary = session('temporary_password');

        $this->assertSame(User::ROLE_CLIENT, $client->role);
        $this->assertTrue($client->must_change_password);
        $this->assertTrue($client->temporary_password_expires_at->isFuture());
        $this->assertTrue(Hash::check($temporary, $client->password));
        $this->assertDatabaseMissing('users', ['password' => $temporary]);
    }

    public function test_temporary_passwords_are_different_for_every_account(): void
    {
        $this->actingAsAdmin();
        $passwords = [];

        foreach (['a', 'b', 'c'] as $name) {
            $this->post(route('admin.clients.store'), ['first_name' => $name, 'last_name' => 'Prova', 'email' => $name.'@example.test']);
            $passwords[] = session('temporary_password');
        }

        $this->assertCount(3, array_unique($passwords));
    }

    public function test_deactivating_a_client_closes_their_sessions_and_blocks_access(): void
    {
        $client = $this->client();
        DB::table('sessions')->insert([
            'id' => 'sessione-cliente', 'user_id' => $client->getKey(), 'ip_address' => '127.0.0.1',
            'user_agent' => 'test', 'payload' => '', 'last_activity' => time(),
        ]);

        $this->actingAsAdmin();
        $this->post(route('admin.clients.status', $client))->assertRedirect();

        $this->assertFalse($client->fresh()->is_active);
        $this->assertFalse(DB::table('sessions')->where('id', 'sessione-cliente')->exists());

        // Anche una sessione ancora aperta in un altro modo perde subito l'accesso.
        $this->actingAs($client->fresh())->get('/area-clienti')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_client_can_download_only_their_own_published_data(): void
    {
        Storage::fake('local');
        $lara = $this->client(['first_name' => 'Lara', 'email' => 'lara@example.test']);
        $this->planFor($lara, ['title' => 'Ottobre 2026']);
        $this->planFor($lara, ['title' => 'Bozza nascosta'], publish: false);
        $this->planFor($this->client(), ['title' => 'Scheda di un altro']);

        $response = $this->actingAs($lara)->get(route('client.export'));
        $response->assertOk()->assertHeader('Content-Type', 'application/zip');

        $json = $this->readExport($response->baseResponse->getFile()->getPathname());

        $this->assertSame('lara@example.test', $json['account']['email']);
        $this->assertSame(['Ottobre 2026'], array_column(array_column($json['schede'], 'versione_pubblicata'), 'title'));
        $encoded = json_encode($json);
        foreach (['password', 'two_factor', 'Bozza nascosta', 'Scheda di un altro', $lara->getKey()] as $secret) {
            $this->assertStringNotContainsString($secret, $encoded);
        }
    }

    public function test_deleting_a_client_removes_account_plans_and_files(): void
    {
        Storage::fake('local');
        $lara = $this->client(['email' => 'lara@example.test']);
        $plan = $this->planFor($lara);
        $file = $this->fileFor($plan);
        $this->actingAsAdmin();

        // Serve la password e l'email del cliente scritta per esteso.
        $this->delete(route('admin.clients.destroy', $lara), ['conferma' => 'lara@example.test'])
            ->assertRedirect(route('password.confirm'));

        $this->withConfirmedPassword()
            ->delete(route('admin.clients.destroy', $lara), ['conferma' => 'altro@example.test'])
            ->assertSessionHasErrors('conferma');
        $this->assertModelExists($lara);

        $this->withConfirmedPassword()
            ->delete(route('admin.clients.destroy', $lara), ['conferma' => 'Lara@example.test'])
            ->assertRedirect(route('admin.clients.index'));

        $this->assertModelMissing($lara);
        $this->assertSame(0, WorkoutPlan::count());
        Storage::disk('local')->assertMissing($file->path);
        $this->assertSame(0, AuditLog::where('subject_label', 'like', '%'.$lara->last_name.'%')->count());
        $this->assertTrue(AuditLog::where('event', 'client.deleted')->exists());
    }

    public function test_deleting_a_client_also_removes_the_name_from_events_of_plans_deleted_before(): void
    {
        Storage::fake('local');
        $lara = $this->client(['first_name' => 'Lara', 'last_name' => 'Bianchi', 'email' => 'lara@example.test']);
        $admin = $this->actingAsAdmin();

        $this->post(route('admin.plans.store', $lara), [
            'title' => 'Schiena e spalle',
            'pdf' => UploadedFile::fake()->createWithContent('scheda.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n"),
            'publish' => '0',
        ])->assertRedirect();
        $plan = $lara->workoutPlans()->sole();
        $this->delete(route('admin.plans.destroy', [$lara, $plan]))->assertRedirect();
        $this->assertSame(2, AuditLog::where('subject_label', 'like', '%Bianchi%')->count());

        $this->withConfirmedPassword()
            ->delete(route('admin.clients.destroy', $lara), ['conferma' => 'lara@example.test'])
            ->assertRedirect(route('admin.clients.index'));

        // Gli eventi restano (chi ha fatto cosa e quando), ma senza nome e senza titolo della scheda.
        $this->assertSame(0, AuditLog::where('subject_label', 'like', '%Bianchi%')->orWhere('subject_label', 'like', '%Schiena%')->count());
        $events = AuditLog::whereIn('event', ['plan.created', 'plan.deleted'])->get();
        $this->assertCount(2, $events);
        foreach ($events as $event) {
            $this->assertSame('Cliente eliminato', $event->subject_label);
            $this->assertNull($event->client_id);
            $this->assertSame($admin->getKey(), $event->user_id);
        }
    }

    public function test_admin_accounts_cannot_be_deleted_from_the_client_pages(): void
    {
        $other = $this->admin();
        $this->actingAsAdmin();

        $this->withConfirmedPassword()
            ->delete(route('admin.clients.destroy', $other), ['conferma' => $other->email])
            ->assertNotFound();

        $this->assertModelExists($other);
    }

    public function test_admin_actions_are_recorded_in_the_activity_log(): void
    {
        $admin = $this->actingAsAdmin();
        $client = $this->client(['first_name' => 'Lara', 'last_name' => 'Bianchi']);

        $this->put(route('admin.clients.update', $client), ['first_name' => 'Lara', 'last_name' => 'Rossi', 'email' => $client->email]);
        $this->post(route('admin.clients.password', $client));

        $events = AuditLog::where('user_id', $admin->getKey())->pluck('event')->all();
        $this->assertContains('client.updated', $events);
        $this->assertContains('client.password_reset', $events);

        // Nel registro non finisce mai la password temporanea.
        $temporary = session('temporary_password');
        $this->assertNotEmpty($temporary);
        $this->assertFalse(AuditLog::where('subject_label', 'like', '%'.$temporary.'%')->exists());

        $this->get(route('admin.audit.index'))->assertOk()->assertSee('Password temporanea generata');
    }

    public function test_admin_idle_session_expires(): void
    {
        $this->actingAsAdmin();
        $this->get('/gestione')->assertOk();

        $this->travel(31)->minutes();

        $this->get('/gestione')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertTrue(AuditLog::where('event', 'session.expired')->exists());
    }

    public function test_typing_in_a_form_keeps_the_admin_session_open(): void
    {
        $this->actingAsAdmin();
        $this->get('/gestione')->assertOk();

        // Il pannello avvisa il server mentre si scrive: 40 minuti sulla stessa pagina non bastano a scadere.
        $this->travel(20)->minutes();
        $this->post(route('admin.session.keep-alive'))->assertNoContent()->assertHeader('Cache-Control', 'no-store, private');
        $this->travel(20)->minutes();
        $this->get('/gestione')->assertOk();
        $this->assertAuthenticated();

        // Una volta scaduta, la sessione non si riapre da qui.
        $this->travel(31)->minutes();
        $this->post(route('admin.session.keep-alive'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    private function readExport(string $path): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $json = json_decode((string) $zip->getFromName('dati.json'), true);
        $zip->close();

        return $json;
    }
}
