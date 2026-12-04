<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\MembershipEntry;
use App\Models\User;
use App\Services\Clients\MembershipPlans;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;
use ZipArchive;

class MembershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-23 10:00:00');
        $this->seed(ContentSeeder::class);
    }

    public function test_new_client_gets_the_plan_chosen_from_the_site_list(): void
    {
        $admin = $this->actingAsAdmin();
        $plan = $this->plan('20 ingressi');

        $this->get(route('admin.clients.create'))->assertOk()->assertSee('20 ingressi · 20 ingressi')->assertSee('Nessun abbonamento');

        $this->post(route('admin.clients.store'), [
            'first_name' => 'Lara',
            'last_name' => 'Bianchi',
            'email' => 'lara@example.test',
            'membership' => ['plan_id' => $plan['id'], 'kind' => 'entries', 'entries_total' => '20', 'starts_on' => '2026-10-23', 'ends_on' => '2027-04-22'],
        ])->assertRedirect();

        $membership = User::where('email', 'lara@example.test')->sole()->memberships()->sole();
        $this->assertSame('20 ingressi', $membership->name);
        $this->assertSame($plan['id'], $membership->plan_id);
        $this->assertSame(20, $membership->entries_total);
        $this->assertSame('2027-04-22', $membership->ends_on->format('Y-m-d'));
        $this->assertSame($admin->getKey(), $membership->created_by);
        $this->assertTrue(AuditLog::where('event', 'membership.created')->exists());
    }

    public function test_the_membership_is_optional_for_a_new_client_but_must_come_from_the_list(): void
    {
        $this->actingAsAdmin();

        $this->post(route('admin.clients.store'), [
            'first_name' => 'Marco', 'last_name' => 'Rossi', 'email' => 'marco@example.test',
            'membership' => ['plan_id' => '', 'kind' => 'period', 'starts_on' => '2026-10-23'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0, Membership::count());

        $this->post(route('admin.clients.store'), [
            'first_name' => 'Anna', 'last_name' => 'Verdi', 'email' => 'anna@example.test',
            'membership' => ['plan_id' => 'inventato', 'kind' => 'period', 'starts_on' => '2026-10-23', 'ends_on' => '2027-10-22'],
        ])->assertSessionHasErrors('membership.plan_id');

        // Con l'abbonamento sbagliato non si crea nemmeno il cliente.
        $this->assertNull(User::findByEmail('anna@example.test'));
    }

    public function test_period_memberships_need_an_end_after_the_start(): void
    {
        $client = $this->client();
        $this->actingAsAdmin();
        $plan = $this->plan('Premium plan');

        $this->post(route('admin.memberships.store', $client), ['plan_id' => $plan['id'], 'kind' => 'period', 'starts_on' => '2026-10-23'])
            ->assertSessionHasErrors('ends_on');
        $this->post(route('admin.memberships.store', $client), ['plan_id' => $plan['id'], 'kind' => 'period', 'starts_on' => '2026-10-23', 'ends_on' => '2026-10-01'])
            ->assertSessionHasErrors('ends_on');
        $this->post(route('admin.memberships.store', $client), ['plan_id' => $plan['id'], 'kind' => 'period', 'starts_on' => '2026-10-23', 'ends_on' => '2027-04-22'])
            ->assertRedirect(route('admin.clients.show', $client));

        $membership = $client->memberships()->sole();
        $this->assertNull($membership->entries_total);
        $this->assertSame('Fino al 22.04.2027', $membership->summary());
    }

    public function test_entries_are_recorded_with_their_date_and_can_be_removed(): void
    {
        $client = $this->client();
        $membership = $this->entriesMembership($client, total: 2, startsOn: '2026-10-01', endsOn: '2026-12-31');
        $admin = $this->actingAsAdmin();
        $store = route('admin.memberships.entries.store', [$client, $membership]);

        $this->post($store, ['used_on' => '2026-10-20'])->assertRedirect()->assertSessionHas('status', 'Entrata del 20.10.2026 registrata. Resta 1 entrata.');
        $this->post($store, ['used_on' => '2026-10-23'])->assertRedirect()->assertSessionHas('status', 'Entrata del 23.10.2026 registrata. Le entrate sono finite.');

        $entries = $membership->entries()->get();
        $this->assertSame(['2026-10-23', '2026-10-20'], $entries->map(fn ($entry) => $entry->used_on->format('Y-m-d'))->all());
        $this->assertSame($admin->getKey(), $entries->first()->recorded_by);
        $this->assertSame(Membership::STATUS_USED_UP, $membership->fresh()->status());

        // Finite le entrate, non se ne registrano altre.
        $this->post($store, ['used_on' => '2026-10-23'])->assertSessionHasErrors('used_on');
        $this->assertSame(2, $membership->entries()->count());

        $this->delete(route('admin.memberships.entries.destroy', [$client, $membership, $entries->first()]))->assertRedirect();
        $this->assertSame(1, $membership->entriesLeft());
        $this->assertTrue(AuditLog::where('event', 'membership.entry_removed')->exists());
    }

    public function test_entries_must_fall_inside_the_membership_and_not_in_the_future(): void
    {
        $client = $this->client();
        $membership = $this->entriesMembership($client, startsOn: '2026-10-10', endsOn: '2026-10-20');
        $this->actingAsAdmin();
        $store = route('admin.memberships.entries.store', [$client, $membership]);

        $this->post($store, ['used_on' => '2026-10-09'])->assertSessionHasErrors('used_on');
        $this->post($store, ['used_on' => '2026-10-21'])->assertSessionHasErrors('used_on');
        $this->post($store, ['used_on' => '2026-10-24'])->assertSessionHasErrors('used_on');
        $this->post($store, ['used_on' => '23.10.2026'])->assertSessionHasErrors('used_on');
        $this->assertSame(0, $membership->entries()->count());

        // Gli abbonamenti a tempo non hanno entrate.
        $period = $this->periodMembership($client);
        $this->post(route('admin.memberships.entries.store', [$client, $period]), ['used_on' => '2026-10-23'])->assertNotFound();
    }

    public function test_editing_keeps_the_recorded_entries_consistent(): void
    {
        $client = $this->client();
        $membership = $this->entriesMembership($client, total: 10, startsOn: '2026-10-01');
        $membership->entries()->createMany([['used_on' => '2026-10-05'], ['used_on' => '2026-10-12'], ['used_on' => '2026-10-19']]);
        $this->actingAsAdmin();
        $update = route('admin.memberships.update', [$client, $membership]);
        $base = ['plan_id' => $membership->plan_id, 'kind' => 'period', 'entries_total' => '10', 'starts_on' => '2026-10-01', 'ends_on' => ''];

        $this->get(route('admin.memberships.edit', [$client, $membership]))->assertOk()->assertSee('Non si cambia');

        $this->put($update, [...$base, 'entries_total' => '2'])->assertSessionHasErrors('entries_total');
        $this->put($update, [...$base, 'starts_on' => '2026-10-06'])->assertSessionHasErrors('starts_on');
        $this->put($update, [...$base, 'ends_on' => '2026-10-18'])->assertSessionHasErrors('ends_on');

        // Il tipo resta «a entrate» anche se il modulo dice altro; si può allungare.
        $this->put($update, [...$base, 'entries_total' => '12', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $membership->refresh();
        $this->assertSame(Membership::KIND_ENTRIES, $membership->kind);
        $this->assertSame(12, $membership->entries_total);
        $this->assertSame(9, $membership->entriesLeft());
    }

    public function test_a_membership_or_entry_cannot_be_reached_through_another_client(): void
    {
        $lara = $this->client();
        $marco = $this->client();
        $membership = $this->entriesMembership($marco);
        $entry = $membership->entries()->create(['used_on' => '2026-10-20']);
        $other = $this->entriesMembership($marco);
        $this->actingAsAdmin();

        $this->get(route('admin.memberships.edit', [$lara, $membership]))->assertNotFound();
        $this->post(route('admin.memberships.entries.store', [$lara, $membership]), ['used_on' => '2026-10-23'])->assertNotFound();
        $this->delete(route('admin.memberships.entries.destroy', [$lara, $membership, $entry]))->assertNotFound();
        $this->delete(route('admin.memberships.entries.destroy', [$marco, $other, $entry]))->assertNotFound();
        $this->delete(route('admin.memberships.destroy', [$lara, $membership]))->assertNotFound();

        $this->assertModelExists($entry);
        $this->assertSame(1, $membership->entries()->count());
    }

    public function test_the_client_sees_entries_left_and_their_dates(): void
    {
        $lara = $this->client();
        $membership = $this->entriesMembership($lara, total: 20, startsOn: '2026-10-01', endsOn: '2027-03-31');
        $membership->entries()->createMany([['used_on' => '2026-10-07'], ['used_on' => '2026-10-14']]);
        $this->entriesMembership($this->client(), name: 'Abbonamento di un altro');

        $this->actingAs($lara)->get(route('client.plans.index'))
            ->assertOk()
            ->assertSee('Il mio abbonamento')
            ->assertSee('Ti restano 18 entrate')
            ->assertSee('Da usare entro il <strong>31.03.2027</strong>', false)
            ->assertSee('Mancano 159 giorni')
            ->assertSee('07.10.2026')
            ->assertSee('14.10.2026')
            ->assertDontSee('Abbonamento di un altro')
            // Chi ha solo l'abbonamento non vede l'invito ad aspettare una scheda.
            ->assertDontSee('Non hai ancora');
    }

    public function test_the_client_sees_when_a_period_membership_expires(): void
    {
        $lara = $this->client();
        $this->periodMembership($lara, startsOn: '2026-01-01', endsOn: '2026-10-31');

        $this->actingAs($lara)->get(route('client.plans.index'))
            ->assertSee('Valido fino al 31.10.2026')
            ->assertSee('Mancano 8 giorni');

        Carbon::setTestNow('2026-11-02 10:00:00');
        $this->actingAs($lara)->get(route('client.plans.index'))
            ->assertSee('Scaduto il 31.10.2026')
            ->assertSee('parla con la palestra');
    }

    public function test_the_client_sees_when_the_entries_are_used_up(): void
    {
        $lara = $this->client();
        $single = $this->entriesMembership($lara, total: 1, startsOn: '2026-10-01', endsOn: null);
        $single->entries()->create(['used_on' => '2026-10-02']);

        $this->actingAs($lara)->get(route('client.plans.index'))
            ->assertSee('Hai usato la tua entrata')
            ->assertDontSee('tutte le 1 entrate');

        $single->forceFill(['entries_total' => 3])->save();
        $single->entries()->createMany([['used_on' => '2026-10-03'], ['used_on' => '2026-10-04']]);

        $this->actingAs($lara)->get(route('client.plans.index'))->assertSee('Hai usato tutte le 3 entrate');
    }

    public function test_the_latest_started_membership_is_the_current_one(): void
    {
        $lara = $this->client();
        $this->periodMembership($lara, name: 'Vecchio', startsOn: '2025-10-01', endsOn: '2026-09-30');
        $this->periodMembership($lara, name: 'Attuale', startsOn: '2026-10-01', endsOn: '2027-09-30');
        $this->periodMembership($lara, name: 'Prossimo', startsOn: '2027-10-01', endsOn: '2028-09-30');

        $this->assertSame('Attuale', Membership::pickCurrent($lara->memberships)->name);

        $this->actingAs($lara)->get(route('client.plans.index'))
            ->assertSee('Attuale')
            ->assertSee('Il prossimo abbonamento, Prossimo, inizia il 01.10.2027.')
            ->assertDontSee('Vecchio');
    }

    public function test_clients_list_shows_and_filters_by_membership(): void
    {
        $lara = $this->client(['first_name' => 'Lara', 'last_name' => 'Bianchi']);
        $marco = $this->client(['first_name' => 'Marco', 'last_name' => 'Rossi']);
        $this->entriesMembership($lara, name: '10 ingressi', total: 10);
        $this->periodMembership($marco, name: 'Premium plan', endsOn: '2027-04-22');
        $this->actingAsAdmin();

        $this->get(route('admin.clients.index'))->assertSee('10 entrate su 10')->assertSee('Fino al 22.04.2027');
        $this->get(route('admin.clients.index', ['abbonamento' => 'Premium plan']))->assertSee('Rossi')->assertDontSee('Bianchi');
    }

    public function test_entries_report_lists_filters_and_downloads(): void
    {
        $lara = $this->client(['first_name' => 'Lara', 'last_name' => '=Bianchi']);
        $marco = $this->client(['first_name' => 'Marco', 'last_name' => 'Rossi']);
        $this->entriesMembership($lara, name: '10 ingressi')->entries()->createMany([['used_on' => '2026-10-02'], ['used_on' => '2026-09-30']]);
        $this->entriesMembership($marco, name: '20 ingressi')->entries()->create(['used_on' => '2026-10-15']);
        $this->actingAsAdmin();

        $this->get(route('admin.entries.index'))
            ->assertOk()
            ->assertSee('2 entrate dal 01.10.2026 al 31.10.2026')
            ->assertSee('02.10.2026')
            ->assertSee('15.10.2026')
            ->assertDontSee('30.09.2026');

        $this->get(route('admin.entries.index', ['abbonamento' => '20 ingressi']))->assertSee('Rossi')->assertDontSee('=Bianchi');
        $this->get(route('admin.entries.index', ['q' => 'lara', 'dal' => '2026-09-01']))->assertSee('30.09.2026')->assertDontSee('Rossi');

        $csv = $this->get(route('admin.entries.csv'))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->streamedContent();
        $this->assertStringContainsString("Data;Cognome;Nome;Abbonamento;\"Registrata da\"", $csv);
        $this->assertStringContainsString("15.10.2026;Rossi;Marco;\"20 ingressi\"", $csv);
        // Un nome che comincia con = non diventa una formula di Excel.
        $this->assertStringContainsString("02.10.2026;'=Bianchi;Lara", $csv);
        $this->assertTrue(AuditLog::where('event', 'membership.entries_exported')->exists());
    }

    public function test_memberships_are_exported_and_erased_with_the_client(): void
    {
        $lara = $this->client(['email' => 'lara@example.test']);
        $membership = $this->entriesMembership($lara, name: '10 ingressi');
        $membership->entries()->create(['used_on' => '2026-10-20']);
        $this->actingAsAdmin();

        $response = $this->get(route('admin.clients.export', $lara))->assertOk();
        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $json = json_decode($zip->getFromName('dati.json'), true);
        $zip->close();

        $this->assertSame('10 ingressi', $json['abbonamenti'][0]['abbonamento']);
        $this->assertSame(['2026-10-20'], $json['abbonamenti'][0]['entrate_usate']);

        $this->withConfirmedPassword()
            ->delete(route('admin.clients.destroy', $lara), ['conferma' => 'lara@example.test'])
            ->assertRedirect(route('admin.clients.index'));

        $this->assertSame(0, Membership::count());
        $this->assertSame(0, MembershipEntry::count());
        $this->assertSame(0, AuditLog::where('subject_label', 'like', '%'.$lara->last_name.'%')->count());
    }

    public function test_plan_duration_suggests_kind_and_numbers(): void
    {
        $this->assertSame(['kind' => 'entries', 'entries' => 20, 'months' => null, 'days' => null], MembershipPlans::guess('20 ingressi'));
        $this->assertSame('entries', MembershipPlans::guess('1 Entrata')['kind']);
        $this->assertSame(12, MembershipPlans::guess('12 mesi')['months']);
        $this->assertSame(12, MembershipPlans::guess('1 anno')['months']);
        $this->assertSame(14, MembershipPlans::guess('2 settimane')['days']);
        $this->assertNull(MembershipPlans::guess('[Da verificare]')['kind']);
        $this->assertNull(MembershipPlans::guess('')['kind']);
    }

    /**
     * @return array{id: string, nome: string}
     */
    private function plan(string $name): array
    {
        return collect(MembershipPlans::all())->firstWhere('nome', $name);
    }

    private function entriesMembership(User $client, string $name = '20 ingressi', int $total = 20, string $startsOn = '2026-10-01', ?string $endsOn = null): Membership
    {
        return $client->memberships()->create([
            'kind' => Membership::KIND_ENTRIES, 'plan_id' => 'piano-'.$name, 'name' => $name,
            'entries_total' => $total, 'starts_on' => $startsOn, 'ends_on' => $endsOn,
        ]);
    }

    private function periodMembership(User $client, string $name = 'Premium plan', string $startsOn = '2026-10-01', string $endsOn = '2027-03-31'): Membership
    {
        return $client->memberships()->create([
            'kind' => Membership::KIND_PERIOD, 'plan_id' => 'piano-'.$name, 'name' => $name,
            'starts_on' => $startsOn, 'ends_on' => $endsOn,
        ]);
    }
}
