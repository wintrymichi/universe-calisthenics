<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\EarlyResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Richiesta del link per scegliere una nuova password. Il link si prepara e si spedisce dopo
 * aver risposto: la risposta è la stessa e arriva nello stesso tempo che l'indirizzo sia
 * registrato o no, e un errore della posta non si vede da fuori (finisce nel log).
 */
class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $email = Str::lower(trim((string) $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ])['email']));

        $send = static function () use ($email) {
            // Solo l'indirizzo identico a quello registrato, non le sue varianti (vedi User::findByEmail).
            if (User::findByEmail($email) === null) {
                return;
            }

            try {
                Password::broker(config('fortify.passwords'))->sendResetLink(['email' => $email]);
            } catch (Throwable $e) {
                // Senza indirizzi email nel log: il messaggio di un server di posta spesso li contiene.
                Log::error('Invio del link per la password non riuscito: '.$e::class.': '
                    .preg_replace('/[^\s<>"\'()]+@[^\s<>"\'()]+/', '[email]', $e->getMessage()));
            }
        };

        // Con PHP-FPM e LiteSpeed l'email parte quando la pagina è già arrivata al browser. Altrove
        // (mod_php, php-cgi) va nella coda nel database, che il cron svuota ogni minuto
        // (routes/console.php): la richiesta fa lo stesso lavoro per ogni indirizzo.
        if (app(EarlyResponse::class)->available()) {
            dispatch($send)->afterResponse();
        } else {
            dispatch($send)->onConnection('database');
        }

        return back()->with('status', 'Se l\'indirizzo è registrato, riceverai un\'email con il link per scegliere una nuova password. Il link vale '.config('auth.passwords.users.expire').' minuti.');
    }
}
