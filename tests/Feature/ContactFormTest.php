<?php

namespace Tests\Feature;

use App\Content\Documents;
use App\Mail\ContactMessageReceived;
use App\Models\AuditLog;
use App\Models\ContactMessage;
use App\Models\ContentEntry;
use App\Support\FormTimer;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class ContactFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
        Mail::fake();
    }

    /**
     * Dati di un invio come lo fa una persona: modulo aperto da qualche secondo, trappola vuota.
     */
    private function filled(array $data = []): array
    {
        $token = FormTimer::token();
        $this->travel(10)->seconds();

        return [
            'nome' => 'Giulia Bernasconi',
            'email' => 'giulia@example.test',
            'telefono' => '+41 79 123 45 67',
            'interesse' => 'prova',
            'oggetto' => 'Lezione di prova',
            'messaggio' => "Buongiorno,\nvorrei provare una lezione di sabato.",
            'sito_web' => '',
            'aperto' => $token,
            ...$data,
        ];
    }

    private function formSectionId(): string
    {
        $sections = ContentEntry::where('key', ContentEntry::pageKey('contatti'))->firstOrFail()->published['sections'];

        return collect($sections)->firstWhere('type', 'modulo')['id'];
    }

    private function setSetting(string $key, ?string $value): void
    {
        $settings = ContentEntry::where('key', Documents::SETTINGS)->firstOrFail();
        $settings->forceFill(['published' => [...$settings->published, $key => $value]])->save();
    }

    public function test_the_contact_page_shows_the_form_with_the_fields_of_the_old_site(): void
    {
        $html = $this->get('/contatti')
            ->assertOk()
            ->assertSee('Scrivici')
            ->assertSee('<form method="post" action="'.url('/contatti').'"', false)
            ->assertSee('name="nome"', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="telefono"', false)
            ->assertSee('name="interesse"', false)
            ->assertSee('name="oggetto"', false)
            ->assertSee('name="messaggio"', false)
            ->assertSee('name="sito_web"', false)
            ->assertSee('name="aperto"', false)
            ->assertSee('Lezione di prova')
            ->assertSee('Eventi e workshop')
            ->assertSee('<a href="'.url('/privacy').'">informativa sulla privacy</a>', false)
            ->getContent();

        // Come il resto del sito pubblico: niente JavaScript e niente cookie.
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('name="_token"', $html);
        $this->assertNotContains(config('session.cookie'), collect($this->get('/contatti')->headers->getCookies())->map->getName());
    }

    public function test_a_message_is_saved_and_sent_by_email_to_the_gym(): void
    {
        $response = $this->post('/contatti', $this->filled());

        $response->assertStatus(303)->assertRedirect(url('/contatti').'?messaggio=inviato#'.$this->formSectionId());
        // Nemmeno chi scrive riceve un cookie.
        $this->assertNotContains(config('session.cookie'), collect($response->headers->getCookies())->map->getName());

        $message = ContactMessage::sole();
        $this->assertSame('Giulia Bernasconi', $message->name);
        $this->assertSame('giulia@example.test', $message->email);
        $this->assertSame('+41 79 123 45 67', $message->phone);
        $this->assertSame('prova', $message->interest);
        $this->assertSame('Lezione di prova', $message->subject);
        $this->assertSame("Buongiorno,\nvorrei provare una lezione di sabato.", $message->message);
        $this->assertFalse($message->isRead());

        Mail::assertSent(ContactMessageReceived::class, function (ContactMessageReceived $mail) use ($message) {
            $text = $mail->render();

            return $mail->hasTo('universecalisthenics@gmail.com')
                && $mail->hasReplyTo('giulia@example.test')
                && $mail->envelope()->subject === 'Messaggio dal sito: Lezione di prova'
                && str_contains($text, 'vorrei provare una lezione di sabato.')
                && str_contains($text, 'Telefono: +41 79 123 45 67')
                && str_contains($text, route('admin.messages.show', $message));
        });

        $this->get('/contatti?messaggio=inviato')
            ->assertSee('Grazie, abbiamo ricevuto il tuo messaggio.')
            ->assertDontSee('name="messaggio"', false);
    }

    public function test_the_email_goes_to_the_address_chosen_for_messages_or_nowhere(): void
    {
        $this->setSetting('email_messaggi', 'segreteria@example.test');
        $this->post('/contatti', $this->filled())->assertStatus(303);
        Mail::assertSent(ContactMessageReceived::class, fn ($mail) => $mail->hasTo('segreteria@example.test') && ! $mail->hasTo('universecalisthenics@gmail.com'));

        // Senza nessun indirizzo il messaggio resta solo nel pannello.
        Mail::fake();
        $this->setSetting('email_messaggi', null);
        $this->setSetting('email', null);
        $this->post('/contatti', $this->filled(['email' => 'altro@example.test']))->assertStatus(303);
        Mail::assertNothingSent();
        $this->assertSame(2, ContactMessage::count());
    }

    public function test_invalid_data_shows_the_page_again_with_the_errors_and_what_was_written(): void
    {
        $this->post('/contatti', $this->filled([
            'nome' => '',
            'email' => 'non-una-email',
            'telefono' => 'chiamami',
            'interesse' => 'qualcosa',
            'messaggio' => 'Ciao',
            'oggetto' => 'Riga uno',
        ]))
            ->assertStatus(422)
            ->assertSee('Il messaggio non è partito')
            ->assertSee('Scrivi il tuo nome.')
            ->assertSee('L&#039;email non sembra giusta', false)
            ->assertSee('Il telefono può contenere solo cifre')
            ->assertSee('Scegli di cosa vuoi parlarci.')
            ->assertSee('scrivi almeno 10 caratteri')
            ->assertSee('value="Riga uno"', false)
            ->assertSee('value="non-una-email"', false)
            ->assertSee('aria-invalid="true"', false);

        $this->post('/contatti', $this->filled(['oggetto' => "Riga\r\nBcc: altri@example.test"]))
            ->assertStatus(422)
            ->assertSee('deve stare su una riga sola');

        $this->post('/contatti', $this->filled(['messaggio' => str_repeat('a', 5001)]))->assertStatus(422);

        $this->assertSame(0, ContactMessage::count());
        Mail::assertNothingSent();
    }

    public function test_optional_fields_can_be_left_empty(): void
    {
        $this->post('/contatti', $this->filled(['telefono' => '', 'oggetto' => '']))->assertStatus(303);

        $message = ContactMessage::sole();
        $this->assertNull($message->phone);
        $this->assertNull($message->subject);
        $this->assertSame('Lezione di prova', $message->title());
    }

    public function test_spam_traps_answer_like_a_success_but_save_nothing(): void
    {
        $done = url('/contatti').'?messaggio=inviato#'.$this->formSectionId();

        // Campo trappola compilato.
        $this->post('/contatti', $this->filled(['sito_web' => 'https://spam.example']))->assertRedirect($done);
        // Modulo mai aperto: niente ora di apertura, o un valore inventato.
        $this->post('/contatti', $this->filled(['aperto' => null]))->assertRedirect($done);
        $this->post('/contatti', $this->filled(['aperto' => base64_encode('form|1')]))->assertRedirect($done);

        // Inviato un attimo dopo aver aperto la pagina.
        $data = [...$this->filled(), 'aperto' => FormTimer::token()];
        $this->post('/contatti', $data)->assertRedirect($done);

        $this->assertSame(0, ContactMessage::count());
        Mail::assertNothingSent();
    }

    public function test_too_many_messages_from_the_same_connection_are_refused(): void
    {
        foreach (range(1, 3) as $i) {
            $this->post('/contatti', $this->filled(['messaggio' => "Messaggio numero {$i}, scritto per prova."]))->assertStatus(303);
        }

        $this->post('/contatti', $this->filled())
            ->assertStatus(429)
            ->assertSee('Riprova più tardi')
            ->assertSee('value="giulia@example.test"', false);
        $this->assertSame(3, ContactMessage::count());

        // Da un'altra connessione si può ancora scrivere.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/contatti', $this->filled())->assertStatus(303);
        $this->assertSame(4, ContactMessage::count());

        // Dopo un'ora si può scrivere di nuovo, fino al limite del giorno.
        $this->travel(61)->minutes();
        $this->post('/contatti', $this->filled())->assertStatus(303);
        $this->assertSame(5, ContactMessage::count());
    }

    public function test_the_whole_site_has_a_daily_cap(): void
    {
        config(['contact.site_per_day' => 2]);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.1'])->post('/contatti', $this->filled())->assertStatus(303);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.2'])->post('/contatti', $this->filled())->assertStatus(303);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.3'])->post('/contatti', $this->filled())->assertStatus(429);

        $this->assertSame(2, ContactMessage::count());
    }

    public function test_changing_ipv6_address_does_not_get_around_the_limits(): void
    {
        // Indirizzi diversi dello stesso blocco /64 contano come una connessione sola.
        foreach (['2001:db8:1:2::1', '2001:db8:1:2::2', '2001:db8:1:2:abcd::9'] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/contatti', $this->filled())->assertStatus(303);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2:ffff::1'])->post('/contatti', $this->filled())->assertStatus(429);
        $this->assertSame(3, ContactMessage::count());

        // Cambiando anche il blocco /64 dentro lo stesso /48 ci si ferma al limite del giorno per la rete.
        config(['contact.per_network_per_day' => 5]);
        foreach (['2001:db8:1:3::1', '2001:db8:1:4::1'] as $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/contatti', $this->filled())->assertStatus(303);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:5::1'])->post('/contatti', $this->filled())->assertStatus(429);
        $this->assertSame(5, ContactMessage::count());

        // Un'altra rete può ancora scrivere.
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:2::1'])->post('/contatti', $this->filled())->assertStatus(303);
    }

    public function test_a_page_left_open_too_long_asks_to_send_again(): void
    {
        $data = $this->filled();
        $this->travel(13)->hours();

        $this->post('/contatti', $data)
            ->assertStatus(422)
            ->assertSee('premi di nuovo «Invia»')
            ->assertSee('vorrei provare una lezione di sabato.');
        $this->assertSame(0, ContactMessage::count());

        // Il modulo mostrato di nuovo ha un'ora di apertura nuova: inviandolo, il messaggio arriva.
        $this->post('/contatti', $this->filled())->assertStatus(303);
        $this->assertSame(1, ContactMessage::count());
    }

    public function test_the_rate_limit_does_not_keep_the_ip_address(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])->post('/contatti', $this->filled())->assertStatus(303);

        $this->assertFalse(RateLimiter::tooManyAttempts('contact:ip-hour:198.51.100.77', 1));
        $this->assertDatabaseMissing('cache', ['key' => config('cache.prefix').'contact:ip-hour:198.51.100.77']);
        $this->assertStringNotContainsString('198.51.100.77', json_encode(ContactMessage::sole()->getAttributes()));
    }

    public function test_messages_sent_from_another_site_are_refused(): void
    {
        $this->post('/contatti', $this->filled(), ['Sec-Fetch-Site' => 'cross-site'])->assertForbidden();
        $this->post('/contatti', $this->filled(), ['Origin' => 'https://altro-sito.example'])->assertForbidden();

        // Dal sito stesso sì, anche se dietro un proxy cambiano http/https o la porta.
        $host = parse_url(url('/'), PHP_URL_HOST);
        $this->post('/contatti', $this->filled(), ['Sec-Fetch-Site' => 'same-origin', 'Origin' => 'https://'.$host.':8433'])->assertStatus(303);

        $this->assertSame(1, ContactMessage::count());
    }

    public function test_only_pages_with_the_form_accept_messages(): void
    {
        $this->post('/orari', $this->filled())->assertNotFound();
        $this->post('/', $this->filled())->assertNotFound();
        $this->post('/home', $this->filled())->assertNotFound();
        $this->post('/pagina-che-non-esiste', $this->filled())->assertNotFound();
        $this->post('/chi-siamo', $this->filled())->assertNotFound();

        $this->assertSame(0, ContactMessage::count());
    }

    public function test_the_form_section_can_be_added_to_another_page(): void
    {
        $entry = ContentEntry::where('key', ContentEntry::pageKey('orari'))->firstOrFail();
        $data = $entry->published;
        $data['sections'][] = ['id' => 'smodulo1234', 'type' => 'modulo', 'data' => ['titolo' => 'Domande sugli orari?', 'testo' => null]];
        $entry->forceFill(['published' => $data])->save();

        $this->get('/orari')->assertSee('Domande sugli orari?')->assertSee('action="'.url('/orari').'"', false);
        $this->post('/orari', $this->filled())->assertRedirect(url('/orari').'?messaggio=inviato#smodulo1234');
        $this->assertSame(1, ContactMessage::count());
    }

    public function test_the_login_form_still_works_and_still_needs_its_own_route(): void
    {
        // La rotta del modulo prende "/{pagina}" in POST: le altre rotte POST vengono prima.
        $this->post('/accedi', ['email' => 'nessuno@example.test', 'password' => 'una-password-qualsiasi'])
            ->assertRedirect()
            ->assertSessionHasErrors('email');
    }

    public function test_admins_read_mark_and_delete_messages(): void
    {
        $admin = $this->actingAsAdmin();
        $message = ContactMessage::create([
            'name' => 'Marco Rossi',
            'email' => 'marco@example.test',
            'phone' => null,
            'interest' => 'abbonamento',
            'subject' => null,
            'message' => "Quanto costa l'abbonamento annuale?\n<script>alert(1)</script>",
        ]);

        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Messaggi (1 da leggere)')->assertSee('messaggio dal sito da leggere');
        $this->get(route('admin.messages.index'))
            ->assertOk()
            ->assertSee('Marco Rossi')
            ->assertSee('<strong>Abbonamento</strong>', false)
            ->assertSee('Da leggere')
            ->assertSee('universecalisthenics@gmail.com');
        $this->get(route('admin.messages.index', ['stato' => 'da-leggere', 'q' => 'marco']))->assertSee('Marco Rossi');
        $this->get(route('admin.messages.index', ['q' => 'nessuno']))->assertSee('Nessun messaggio trovato.');

        // Aprirlo lo segna come letto; il testo è sempre con l'escape.
        $this->get(route('admin.messages.show', $message))
            ->assertOk()
            ->assertSee("Quanto costa l&#039;abbonamento annuale?<br>", false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('href="mailto:marco@example.test?subject=Re%3A%20Abbonamento"', false);
        $this->assertTrue($message->fresh()->isRead());
        $this->assertSame($admin->getKey(), $message->fresh()->read_by);
        $this->get(route('admin.dashboard'))->assertDontSee('Messaggi (1 da leggere)');

        $this->post(route('admin.messages.unread', $message))->assertRedirect(route('admin.messages.index'));
        $this->assertFalse($message->fresh()->isRead());

        $this->delete(route('admin.messages.destroy', $message))->assertRedirect(route('admin.messages.index'));
        $this->assertModelMissing($message);

        // Nel registro resta che è stato eliminato, ma non chi l'aveva scritto.
        $log = AuditLog::where('event', 'message.deleted')->sole();
        $this->assertStringNotContainsString('Marco', (string) $log->subject_label);
        $this->assertStringNotContainsString('marco@', (string) $log->subject_label);
    }

    public function test_only_admins_see_the_messages(): void
    {
        $message = ContactMessage::create([
            'name' => 'Marco Rossi', 'email' => 'marco@example.test', 'interest' => 'altro', 'message' => 'Un messaggio di prova.',
        ]);

        $this->get(route('admin.messages.index'))->assertRedirect(route('login'));
        $this->get(route('admin.messages.show', $message))->assertRedirect(route('login'));

        $this->actingAs($this->client());
        $this->get(route('admin.messages.index'))->assertForbidden();
        $this->get(route('admin.messages.show', $message))->assertForbidden();
        $this->delete(route('admin.messages.destroy', $message))->assertForbidden();
        $this->assertModelExists($message);
        $this->assertFalse($message->fresh()->isRead());
    }

    public function test_old_messages_are_deleted_after_the_retention_period(): void
    {
        $old = ContactMessage::create(['name' => 'A', 'email' => 'a@example.test', 'interest' => 'altro', 'message' => 'Messaggio vecchio.']);
        $old->forceFill(['created_at' => now()->subMonths(12)->subDay()])->save();
        $recent = ContactMessage::create(['name' => 'B', 'email' => 'b@example.test', 'interest' => 'altro', 'message' => 'Messaggio recente.']);

        $this->artisan('uc:pulisci-messaggi')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
    }

    public function test_migration_adds_the_form_to_an_existing_contact_page_once(): void
    {
        $migration = require database_path('migrations/2026_11_04_000200_add_contact_form_to_site.php');
        $entry = ContentEntry::where('key', ContentEntry::pageKey('contatti'))->firstOrFail();

        // Una pagina Contatti installata prima del modulo, con una bozza in corso.
        $withoutForm = $entry->published;
        $withoutForm['sections'] = array_values(array_filter($withoutForm['sections'], fn ($section) => $section['type'] !== 'modulo'));
        $entry->forceFill(['published' => $withoutForm, 'draft' => $withoutForm])->save();
        $this->post('/contatti', $this->filled())->assertNotFound();

        $revisions = $entry->revisions()->count();
        $migration->up();
        $migration->up();

        $entry->refresh();
        $this->assertSame(1, collect($entry->published['sections'])->where('type', 'modulo')->count());
        $this->assertSame(1, collect($entry->draft['sections'])->where('type', 'modulo')->count());
        $this->assertSame('modulo', collect($entry->published['sections'])->last()['type']);
        $this->assertSame($revisions + 1, $entry->revisions()->count());
        $this->post('/contatti', $this->filled())->assertStatus(303);
    }

    public function test_migration_updates_the_privacy_notice_only_if_it_was_not_edited(): void
    {
        $migration = require database_path('migrations/2026_11_04_000200_add_contact_form_to_site.php');
        $entry = ContentEntry::where('key', ContentEntry::pageKey('privacy'))->firstOrFail();
        $withText = function (string $text) use ($entry) {
            $data = $entry->fresh()->published;
            $data['sections'][0]['data']['testo'] = $text;
            $entry->forceFill(['published' => $data])->save();
        };

        // Il testo subito dopo il modulo: quello di adesso senza i dati completati dopo (dicembre 2026).
        $after = ContentSeeder::privacyText();
        foreach (ContentSeeder::PRIVACY_COMPLETION_CHANGES as $old => $new) {
            $after = str_replace($new, $old, $after);
        }

        // Il testo di prima del modulo: quello subito dopo senza le modifiche del modulo.
        $before = $after;
        foreach (ContentSeeder::PRIVACY_CONTACT_FORM_CHANGES as $old => $new) {
            $this->assertSame(1, substr_count($before, $new));
            $before = str_replace($new, $old, $before);
        }
        $this->assertStringContainsString('Il sito non ha un modulo di contatto.', $before);

        $withText($before);
        $migration->up();
        $this->assertSame($after, $entry->fresh()->published['sections'][0]['data']['testo']);

        // Un testo già modificato dal pannello resta com'è.
        $edited = str_replace('Il sito non ha un modulo di contatto.', 'Scrivici quando vuoi.', $before);
        $withText($edited);
        $migration->up();
        $this->assertSame($edited, $entry->fresh()->published['sections'][0]['data']['testo']);
    }

    public function test_the_privacy_notice_describes_the_contact_form(): void
    {
        $this->get('/privacy')
            ->assertSee('Se ci scrivi con il modulo «Scrivici» del sito')
            ->assertSee('Nel pannello si cancella da solo dopo 12 mesi.')
            ->assertDontSee('Il sito non ha un modulo di contatto.');
    }
}
