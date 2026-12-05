<?php

namespace App\Http\Controllers\Site;

use App\Content\ContentRepository;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Services\Contact\ContactMessageNotifier;
use App\Support\ClientNetwork;
use App\Support\EarlyResponse;
use App\Support\FormTimer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\Rule;

/**
 * Modulo di contatto, sulle pagine che hanno la sezione «Modulo per scriverci». Il messaggio si salva
 * nel pannello («Messaggi») e, se c'è un indirizzo, arriva anche per email alla palestra.
 *
 * Chi visita il sito non riceve cookie, quindi qui non c'è sessione né token CSRF: senza cookie un
 * invio da un altro sito non può fare nulla che chiunque non possa fare direttamente. Contro lo spam:
 * un campo trappola nascosto, l'ora di apertura cifrata (FormTimer), limiti di invii per connessione
 * (vedi ClientNetwork) e uno per tutto il sito. Gli errori si mostrano rispondendo con la pagina stessa, senza redirect.
 */
class ContactMessageController extends Controller
{
    private const FIELDS = ['nome', 'email', 'telefono', 'interesse', 'oggetto', 'messaggio'];

    public function store(Request $request, ContentRepository $content, ?string $slug = null): Response|RedirectResponse
    {
        abort_if($slug === 'home', 404);
        $slug ??= 'home';

        $sectionId = $this->formSection($content, $slug);
        abort_if($sectionId === false, 404);
        abort_unless($this->fromThisSite($request), 403);

        $done = redirect()->to(url($slug === 'home' ? '/' : '/'.$slug).'?messaggio=inviato'.($sectionId ? '#'.$sectionId : ''), 303);

        // Campo trappola compilato, modulo mai aperto o inviato troppo in fretta: un programma.
        // Riceve la stessa risposta di chi scrive davvero, ma il messaggio non si salva.
        $seconds = FormTimer::secondsSince($request->input('aperto'));
        if (filled($request->input('sito_web')) || $seconds === null || $seconds < (int) config('contact.min_seconds')) {
            return $done;
        }

        $validator = Validator::make($request->only(self::FIELDS), [
            'nome' => ['required', 'string', 'max:100', 'not_regex:/[\r\n]/'],
            'email' => ['required', 'string', 'email:rfc,filter', 'max:254'],
            'telefono' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+\-\s.()\/]+$/'],
            'interesse' => ['required', 'string', Rule::in(array_keys(ContactMessage::INTERESTS))],
            'oggetto' => ['nullable', 'string', 'max:150', 'not_regex:/[\r\n]/'],
            'messaggio' => ['required', 'string', 'min:10', 'max:5000'],
        ], [
            'nome.required' => 'Scrivi il tuo nome.',
            'email.required' => 'Scrivi la tua email, così possiamo risponderti.',
            'email.email' => 'L\'email non sembra giusta: controlla che sia scritta come nome@esempio.ch.',
            'telefono.regex' => 'Il telefono può contenere solo cifre, spazi e i segni + - . ( ) /.',
            'interesse.required' => 'Scegli di cosa vuoi parlarci.',
            'interesse.in' => 'Scegli di cosa vuoi parlarci.',
            'messaggio.required' => 'Scrivi il messaggio.',
            'messaggio.min' => 'Il messaggio è troppo corto: scrivi almeno 10 caratteri.',
            'not_regex' => 'Il campo :attribute deve stare su una riga sola.',
        ], [
            'nome' => 'nome',
            'email' => 'email',
            'telefono' => 'telefono',
            'interesse' => 'interesse',
            'oggetto' => 'oggetto',
            'messaggio' => 'messaggio',
        ]);

        if ($validator->fails()) {
            return $this->again($request, $content, $slug, $validator->errors());
        }

        // Pagina aperta da troppo tempo: l'ora di apertura non vale più. Chi scrive davvero rivede il
        // modulo con il testo già scritto e un'ora nuova, e gli basta premere di nuovo «Invia».
        if ($seconds > (int) config('contact.max_hours') * 3600) {
            return $this->again($request, $content, $slug, new MessageBag([
                'messaggio' => 'La pagina è rimasta aperta a lungo: controlla il messaggio e premi di nuovo «Invia».',
            ]));
        }

        if (! $this->withinLimits($request)) {
            return $this->again($request, $content, $slug, new MessageBag([
                'messaggio' => 'Da questa connessione sono già arrivati diversi messaggi. Riprova più tardi, oppure chiamaci o scrivici un\'email.',
            ]), 429);
        }

        $data = $validator->validated();
        $message = ContactMessage::create([
            'name' => $data['nome'],
            'email' => $data['email'],
            'phone' => $data['telefono'] ?? null,
            'interest' => $data['interesse'],
            'subject' => $data['oggetto'] ?? null,
            'message' => str_replace("\r\n", "\n", $data['messaggio']),
        ]);

        // Come per il link della password: con PHP-FPM e LiteSpeed l'email parte dopo la risposta,
        // altrove passa dalla coda nel database, che il cron svuota ogni minuto (routes/console.php).
        $id = $message->getKey();
        $send = static fn () => app(ContactMessageNotifier::class)->send($id);

        if (app(EarlyResponse::class)->available()) {
            dispatch($send)->afterResponse();
        } else {
            dispatch($send)->onConnection('database');
        }

        return $done;
    }

    /**
     * Id della prima sezione «Modulo per scriverci» della pagina (stringa vuota se non ha id),
     * oppure false se la pagina non esiste o non ha il modulo.
     */
    private function formSection(ContentRepository $content, string $slug): string|false
    {
        foreach ((array) ($content->page($slug)['sections'] ?? []) as $section) {
            if (is_array($section) && ($section['type'] ?? null) === 'modulo') {
                return is_string($section['id'] ?? null) ? $section['id'] : '';
            }
        }

        return false;
    }

    /**
     * Il browser dice da dove arriva l'invio: si accetta solo da una pagina di questo sito. Si confronta
     * solo il nome del sito, non http/https né la porta, che dietro un proxy possono cambiare.
     */
    private function fromThisSite(Request $request): bool
    {
        $site = $request->headers->get('Sec-Fetch-Site');
        if ($site !== null && ! in_array($site, ['same-origin', 'none'], true)) {
            return false;
        }

        $origin = $request->headers->get('Origin');

        return $origin === null || strcasecmp((string) parse_url($origin, PHP_URL_HOST), $request->getHost()) === 0;
    }

    private function withinLimits(Request $request): bool
    {
        // L'IP nella cache solo come impronta: la cache non deve diventare un elenco di indirizzi.
        // Con IPv6 si conta il blocco /64 e, per il giorno, anche il /48: cambiare indirizzo a ogni
        // invio non aggira i limiti (e non basta a esaurire il tetto del sito).
        $fingerprint = fn (string $value) => hash_hmac('sha256', $value, (string) config('app.key'));
        $ip = $fingerprint(ClientNetwork::key($request->ip()));
        $network = $fingerprint(ClientNetwork::wide($request->ip()));

        $limits = [
            ['contact:ip-hour:'.$ip, (int) config('contact.per_ip_per_hour'), 3600],
            ['contact:ip-day:'.$ip, (int) config('contact.per_ip_per_day'), 86400],
            ['contact:net-day:'.$network, (int) config('contact.per_network_per_day'), 86400],
            ['contact:site-day', (int) config('contact.site_per_day'), 86400],
        ];

        foreach ($limits as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return false;
            }
        }

        foreach ($limits as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }

        return true;
    }

    private function again(Request $request, ContentRepository $content, string $slug, MessageBag $errors, int $status = 422): Response
    {
        View::share('contactForm', [
            'errors' => $errors,
            'old' => array_map(fn ($value) => is_string($value) ? $value : '', $request->only(self::FIELDS)),
        ]);

        return app(PageController::class)->render($content, $slug, $status);
    }
}
