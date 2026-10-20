<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Clients\ClientDataExporter;
use App\Services\Clients\ClientEraser;
use App\Support\TemporaryPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Clienti: li crea la palestra all'iscrizione (non esiste la registrazione libera).
 * Dei clienti si tengono solo nome, cognome ed email, che serve per accedere.
 */
class ClientController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = in_array($request->query('stato'), ['attivi', 'disattivati', 'tutti'], true) ? $request->query('stato') : 'attivi';
        $like = '%'.addcslashes(Str::lower($search), '%_\\').'%';

        $clients = User::clients()
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw('lower(first_name) like ?', [$like])
                ->orWhereRaw('lower(last_name) like ?', [$like])
                ->orWhere('email', 'like', $like)))
            ->when($status === 'attivi', fn ($query) => $query->where('is_active', true))
            ->when($status === 'disattivati', fn ($query) => $query->where('is_active', false))
            ->withCount(['workoutPlans as published_plans_count' => fn ($query) => $query->whereNotNull('published')])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(30)
            ->withQueryString();

        return view('admin.clients.index', ['clients' => $clients, 'search' => $search, 'status' => $status]);
    }

    public function create(): View
    {
        return view('admin.clients.form', ['client' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $temporary = TemporaryPassword::generate();

        $client = User::create([
            ...$data,
            'role' => User::ROLE_CLIENT,
            'password' => $temporary,
            'is_active' => true,
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addDays(TemporaryPassword::VALID_DAYS),
        ]);

        $this->audit->log('client.created', $client, $client->fullName());

        return redirect()->route('admin.clients.show', $client)
            ->with('status', 'Cliente creato.')
            ->with('temporary_password', $temporary);
    }

    public function show(User $client): View
    {
        $plans = $client->workoutPlans()->with('draftAuthor')->get()
            ->sortByDesc(fn ($plan) => ($plan->working()['starts_on'] ?? '').'|'.$plan->created_at?->format('YmdHis'));

        return view('admin.clients.show', [
            'client' => $client,
            'plans' => $plans,
            'temporaryPassword' => session('temporary_password'),
        ]);
    }

    public function edit(User $client): View
    {
        return view('admin.clients.form', ['client' => $client]);
    }

    public function update(Request $request, User $client): RedirectResponse
    {
        $client->update($this->validated($request, $client));
        $this->audit->log('client.updated', $client, $client->fullName());

        return redirect()->route('admin.clients.show', $client)->with('status', 'Dati salvati.');
    }

    /**
     * Nuova password temporanea, da comunicare al cliente: vale 7 giorni e va cambiata al primo accesso.
     */
    public function resetPassword(User $client): RedirectResponse
    {
        $temporary = TemporaryPassword::generate();

        $client->forceFill([
            'password' => $temporary,
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addDays(TemporaryPassword::VALID_DAYS),
        ])->save();

        DB::table('sessions')->where('user_id', $client->getKey())->delete();
        $this->audit->log('client.password_reset', $client, $client->fullName());

        return redirect()->route('admin.clients.show', $client)
            ->with('status', 'Nuova password temporanea creata. Le sessioni aperte del cliente sono state chiuse.')
            ->with('temporary_password', $temporary);
    }

    public function sendResetLink(User $client): RedirectResponse
    {
        if (! $client->is_active) {
            return back()->withErrors(['client' => 'Il cliente è disattivato: riattivalo prima di inviare il link.']);
        }

        $status = Password::broker()->sendResetLink(['email' => $client->email]);

        if ($status === Password::RESET_THROTTLED) {
            return back()->withErrors(['client' => 'Un link è appena stato inviato. Riprova tra un minuto.']);
        }

        $this->audit->log('client.reset_link_sent', $client, $client->fullName());

        return back()->with('status', 'Link inviato a '.$client->email.'. Vale '.config('auth.passwords.users.expire').' minuti.');
    }

    public function toggleActive(User $client): RedirectResponse
    {
        $client->forceFill(['is_active' => ! $client->is_active])->save();

        if (! $client->is_active) {
            DB::table('sessions')->where('user_id', $client->getKey())->delete();
        }

        $this->audit->log($client->is_active ? 'client.activated' : 'client.deactivated', $client, $client->fullName());

        return back()->with('status', $client->is_active ? 'Cliente riattivato.' : 'Cliente disattivato: non può più accedere.');
    }

    public function export(User $client, ClientDataExporter $exporter): BinaryFileResponse
    {
        $this->audit->log('client.exported', $client, $client->fullName());

        return $exporter->download($client, true);
    }

    public function confirmDelete(User $client): View
    {
        return view('admin.clients.delete', [
            'client' => $client,
            'plansCount' => $client->workoutPlans()->count(),
        ]);
    }

    public function destroy(Request $request, User $client, ClientEraser $eraser): RedirectResponse
    {
        $request->validate([
            'conferma' => ['required', 'string', function ($attribute, $value, $fail) use ($client) {
                if (Str::lower(trim((string) $value)) !== $client->email) {
                    $fail('Scrivi l\'email del cliente per confermare.');
                }
            }],
        ]);

        $eraser->erase($client, $request->user());

        return redirect()->route('admin.clients.index')->with('status', 'Cliente eliminato con tutte le sue schede e i suoi allegati.');
    }

    private function validated(Request $request, ?User $client = null): array
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        return $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'max:190', 'email:rfc', Rule::unique('users', 'email')->ignore($client)],
        ], [
            'email.unique' => 'Questa email è già usata da un altro account.',
        ], [
            'first_name' => 'nome',
            'last_name' => 'cognome',
            'email' => 'email',
        ]);
    }
}
