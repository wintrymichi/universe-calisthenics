<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Fortify;

/**
 * Attivazione della verifica in due passaggi (TOTP) per gli amministratori.
 * Finché non è confermata con un codice dell'app, il pannello resta chiuso.
 */
class TwoFactorController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();
        $pending = $user->two_factor_secret !== null && ! $user->hasConfirmedTwoFactor();

        return view('account.two-factor', [
            'user' => $user,
            'confirmed' => $user->hasConfirmedTwoFactor(),
            'pending' => $pending,
            'qrCode' => $pending ? $user->twoFactorQrCodeSvg() : null,
            'setupKey' => $pending ? trim(chunk_split(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), 4, ' ')) : null,
            'recoveryCodes' => session('show_recovery_codes') ? $user->recoveryCodes() : null,
        ]);
    }

    public function enable(Request $request, EnableTwoFactorAuthentication $enable): RedirectResponse
    {
        $user = $request->user();

        // Una 2FA già confermata non si sostituisce da qui: se il telefono è perso,
        // un altro amministratore la azzera dalla pagina Amministratori.
        abort_if($user->hasConfirmedTwoFactor(), 403);

        $enable($user, true);

        return redirect()->route('two-factor.setup');
    }

    public function confirm(Request $request, ConfirmTwoFactorAuthentication $confirm): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:12']], [], ['code' => 'codice']);

        $user = $request->user();
        abort_if($user->two_factor_secret === null || $user->hasConfirmedTwoFactor(), 403);

        $confirm($user, preg_replace('/\s+/', '', (string) $request->input('code')));

        return redirect()->route('two-factor.setup')
            ->with('status', 'Verifica in due passaggi attiva. Salva i codici di recupero qui sotto.')
            ->with('show_recovery_codes', true);
    }

    public function regenerateRecoveryCodes(Request $request, GenerateNewRecoveryCodes $generate, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasConfirmedTwoFactor(), 403);

        $generate($user);
        $audit->log('2fa.recovery_regenerated', $user, null, $user);

        return redirect()->route('two-factor.setup')
            ->with('status', 'Nuovi codici di recupero creati: quelli vecchi non valgono più.')
            ->with('show_recovery_codes', true);
    }
}
