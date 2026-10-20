<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Responses\LoginResponse;
use App\Services\Audit\AuditLogger;
use App\Support\PasswordRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PasswordController extends Controller
{
    public function edit(Request $request): View
    {
        return view('account.password', [
            'forced' => $request->user()->must_change_password,
        ]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => [...PasswordRules::rules(), 'different:current_password'],
        ], [], [
            'current_password' => 'password attuale',
            'password' => 'nuova password',
        ]);

        $user = $request->user();

        $user->forceFill([
            'password' => $request->input('password'),
            'must_change_password' => false,
            'temporary_password_expires_at' => null,
        ])->save();

        // Le altre sessioni aperte con la vecchia password vengono chiuse; questa riceve un nuovo ID.
        DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->where('id', '!=', $request->session()->getId())
            ->delete();
        $request->session()->regenerate(true);

        $audit->log('password.changed', $user, null, $user);

        if ($user->isAdmin() && ! $user->hasConfirmedTwoFactor()) {
            return redirect()->route('two-factor.setup')->with('status', 'Password salvata. Ora attiva la verifica in due passaggi.');
        }

        return redirect()->to(LoginResponse::homeFor($user))->with('status', 'Password salvata.');
    }
}
