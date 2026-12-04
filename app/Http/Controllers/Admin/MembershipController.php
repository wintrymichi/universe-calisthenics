<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\MembershipEntry;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Clients\MembershipInput;
use App\Services\Clients\MembershipPlans;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Abbonamenti dei clienti e, per quelli a entrate, le entrate usate.
 * Le rotte sono annidate nel cliente: un abbonamento si trova solo tra quelli del cliente nell'indirizzo.
 */
class MembershipController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function create(User $client): View
    {
        return view('admin.memberships.form', ['client' => $client, 'membership' => null, 'plans' => MembershipPlans::all()]);
    }

    public function store(Request $request, User $client): RedirectResponse
    {
        $membership = $client->memberships()->create([
            ...MembershipInput::validate($request),
            'created_by' => $request->user()->getKey(),
        ]);

        $this->audit->log('membership.created', $membership, $this->label($membership, $client));

        return redirect()->route('admin.clients.show', $client)->with('status', 'Abbonamento creato.');
    }

    public function edit(User $client, Membership $membership): View
    {
        return view('admin.memberships.form', ['client' => $client, 'membership' => $membership, 'plans' => MembershipPlans::all()]);
    }

    public function update(Request $request, User $client, Membership $membership): RedirectResponse
    {
        $data = MembershipInput::validate($request, $membership);
        $this->ensureEntriesFit($membership, $data['starts_on'], $data['ends_on'], 'starts_on', 'ends_on');

        $membership->update($data);
        $this->audit->log('membership.updated', $membership, $this->label($membership, $client));

        return redirect()->route('admin.clients.show', $client)->with('status', 'Abbonamento salvato.');
    }

    public function destroy(User $client, Membership $membership): RedirectResponse
    {
        $label = $this->label($membership, $client);
        $membership->delete();

        $this->audit->log('membership.deleted', null, $label, client: $client);

        return redirect()->route('admin.clients.show', $client)->with('status', 'Abbonamento eliminato con le sue entrate.');
    }

    /**
     * Registra un'entrata. Il controllo sulle entrate rimaste avviene dentro una transazione con il
     * blocco dell'abbonamento: due clic ravvicinati non possono superare il totale.
     */
    public function storeEntry(Request $request, User $client, Membership $membership): RedirectResponse
    {
        abort_unless($membership->isEntries(), 404);

        $data = $request->validate([
            'used_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [
            'used_on.before_or_equal' => 'L\'entrata non può essere in una data futura.',
        ], [
            'used_on' => 'data dell\'entrata',
        ]);

        $usedOn = Carbon::createFromFormat('!Y-m-d', $data['used_on']);

        if ($usedOn->lt($membership->starts_on)) {
            throw ValidationException::withMessages(['used_on' => 'L\'abbonamento inizia il '.Format::date($membership->starts_on).': l\'entrata non può essere prima.']);
        }

        if ($membership->ends_on && $usedOn->gt($membership->ends_on)) {
            throw ValidationException::withMessages(['used_on' => 'L\'abbonamento è scaduto il '.Format::date($membership->ends_on).'. Per registrare l\'entrata allunga la scadenza o crea un nuovo abbonamento.']);
        }

        DB::transaction(function () use ($membership, $data, $request) {
            $locked = Membership::query()->lockForUpdate()->findOrFail($membership->getKey());

            if ($locked->entriesLeft() === 0) {
                throw ValidationException::withMessages(['used_on' => 'Le entrate di questo abbonamento sono finite: crea un nuovo abbonamento.']);
            }

            $locked->entries()->create(['used_on' => $data['used_on'], 'recorded_by' => $request->user()->getKey()]);
        });

        $this->audit->log('membership.entry_added', $membership, $this->label($membership, $client).' · '.Format::date($data['used_on']));
        $left = $membership->entriesLeft();

        return redirect()->route('admin.clients.show', $client)
            ->with('status', 'Entrata del '.Format::date($data['used_on']).' registrata. '.match ($left) {
                0 => 'Le entrate sono finite.',
                1 => 'Resta 1 entrata.',
                default => 'Restano '.$left.' entrate.',
            });
    }

    public function destroyEntry(User $client, Membership $membership, MembershipEntry $membershipEntry): RedirectResponse
    {
        abort_unless($membership->client_id === $client->getKey() && $membershipEntry->membership_id === $membership->getKey(), 404);

        $entry = $membershipEntry;
        $entry->delete();
        $this->audit->log('membership.entry_removed', $membership, $this->label($membership, $client).' · '.Format::date($entry->used_on));

        return redirect()->route('admin.clients.show', $client)->with('status', 'Entrata del '.Format::date($entry->used_on).' tolta.');
    }

    /**
     * Le entrate già registrate devono restare dentro le nuove date dell'abbonamento.
     */
    private function ensureEntriesFit(Membership $membership, string $startsOn, ?string $endsOn, string $startField, string $endField): void
    {
        if (! $membership->isEntries()) {
            return;
        }

        $first = $membership->entries()->min('used_on');
        $last = $membership->entries()->max('used_on');

        if ($first !== null && Carbon::parse($first)->format('Y-m-d') < $startsOn) {
            throw ValidationException::withMessages([$startField => 'C\'è un\'entrata del '.Format::date($first).': l\'inizio non può essere dopo.']);
        }

        if ($last !== null && $endsOn !== null && Carbon::parse($last)->format('Y-m-d') > $endsOn) {
            throw ValidationException::withMessages([$endField => 'C\'è un\'entrata del '.Format::date($last).': la scadenza non può essere prima.']);
        }
    }

    private function label(Membership $membership, User $client): string
    {
        return $client->fullName().' · '.$membership->title();
    }
}
