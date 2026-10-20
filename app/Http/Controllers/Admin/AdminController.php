<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\LoginThrottle;
use App\Support\TemporaryPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Gli amministratori si creano e si disattivano da qui. Non si eliminano, così nel registro
 * resta sempre chi ha fatto cosa. Le azioni richiedono di riscrivere la propria password.
 */
class AdminController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.admins.index', [
            'admins' => User::admins()->orderByDesc('is_active')->orderBy('first_name')->get(),
            'temporaryPassword' => session('temporary_password'),
            'temporaryFor' => session('temporary_for'),
        ]);
    }

    public function create(): View
    {
        return view('admin.admins.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'max:190', 'email:rfc', Rule::unique('users', 'email')],
        ], ['email.unique' => 'Questa email è già usata da un altro account.'], [
            'first_name' => 'nome', 'last_name' => 'cognome', 'email' => 'email',
        ]);

        $temporary = TemporaryPassword::generate();

        $admin = User::create([
            ...$data,
            'role' => User::ROLE_ADMIN,
            'password' => $temporary,
            'is_active' => true,
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addDays(TemporaryPassword::VALID_DAYS),
        ]);

        $this->audit->log('admin.created', $admin, $admin->fullName());

        return redirect()->route('admin.admins.index')
            ->with('status', 'Amministratore creato. Al primo accesso sceglierà la sua password e attiverà la 2FA.')
            ->with('temporary_password', $temporary)
            ->with('temporary_for', $admin->fullName());
    }

    public function toggleActive(Request $request, User $admin): RedirectResponse
    {
        if ($admin->is($request->user())) {
            return back()->withErrors(['admin' => 'Non puoi disattivare il tuo account.']);
        }

        if ($admin->is_active && User::admins()->where('is_active', true)->count() <= 1) {
            return back()->withErrors(['admin' => 'Deve restare almeno un amministratore attivo.']);
        }

        $admin->forceFill(['is_active' => ! $admin->is_active])->save();

        if (! $admin->is_active) {
            DB::table('sessions')->where('user_id', $admin->getKey())->delete();
        }

        $this->audit->log($admin->is_active ? 'admin.activated' : 'admin.deactivated', $admin, $admin->fullName());

        return back()->with('status', $admin->is_active ? 'Amministratore riattivato.' : 'Amministratore disattivato.');
    }

    public function resetPassword(Request $request, User $admin): RedirectResponse
    {
        if ($admin->is($request->user())) {
            return back()->withErrors(['admin' => 'La tua password la cambi da «Il mio account».']);
        }

        $temporary = TemporaryPassword::generate();

        $admin->forceFill([
            'password' => $temporary,
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addDays(TemporaryPassword::VALID_DAYS),
        ])->save();

        DB::table('sessions')->where('user_id', $admin->getKey())->delete();
        LoginThrottle::clearAccount($admin->email);
        $this->audit->log('admin.password_reset', $admin, $admin->fullName());

        return redirect()->route('admin.admins.index')
            ->with('status', 'Nuova password temporanea creata.')
            ->with('temporary_password', $temporary)
            ->with('temporary_for', $admin->fullName());
    }

    /**
     * Per chi ha perso il telefono e i codici di recupero: al prossimo accesso riattiverà la 2FA.
     * Cambia anche la password, altrimenti chi la conosce potrebbe collegare il proprio telefono.
     */
    public function resetTwoFactor(Request $request, User $admin): RedirectResponse
    {
        if ($admin->is($request->user())) {
            return back()->withErrors(['admin' => 'Non puoi azzerare la tua 2FA: chiedilo a un altro amministratore.']);
        }

        $temporary = TemporaryPassword::generate();

        $admin->forceFill([
            'password' => $temporary,
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addDays(TemporaryPassword::VALID_DAYS),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        DB::table('sessions')->where('user_id', $admin->getKey())->delete();
        LoginThrottle::clearAccount($admin->email);
        $this->audit->log('admin.2fa_reset', $admin, $admin->fullName());

        return redirect()->route('admin.admins.index')
            ->with('status', 'Verifica in due passaggi azzerata. Al prossimo accesso '.$admin->first_name.' sceglie una nuova password e riattiva la 2FA.')
            ->with('temporary_password', $temporary)
            ->with('temporary_for', $admin->fullName());
    }
}
