@use('App\Models\ContactMessage')
@use('App\Support\FormTimer')
@use('App\Support\Text')
@php
    // Dopo un invio con errori la pagina torna con i dati scritti e gli errori (ContactMessageController).
    $form = $contactForm ?? ['errors' => new \Illuminate\Support\MessageBag, 'old' => []];
    $formErrors = $form['errors'];
    $old = fn (string $key, string $default = '') => $form['old'][$key] ?? $default;
    $sent = request()->isMethod('get') && request()->query('messaggio') === 'inviato';
    $uid = $id ?: 'modulo';
    $describedBy = fn (string $key, bool $help = false) => trim(($help ? $uid.'-'.$key.'-aiuto ' : '').($formErrors->has($key) ? $uid.'-'.$key.'-errore' : '')) ?: null;
@endphp
<section class="section wrap" @if ($id) id="{{ $id }}" @endif>
    <div class="contact-form">
        <div class="contact-form__intro">
            <{{ $heading }} class="section__title">{{ Text::inline(($data['titolo'] ?? '') ?: 'Scrivici') }}</{{ $heading }}>
            @if (! empty($data['testo']))
                <p class="contact__text">{{ Text::format($data['testo']) }}</p>
            @endif
        </div>

        @if ($sent)
            <div class="notice contact-form__sent" role="status">
                <p>Grazie, abbiamo ricevuto il tuo messaggio. Ti rispondiamo il prima possibile all'email che ci hai lasciato.</p>
            </div>
        @else
            @if ($formErrors->any())
                <div class="notice notice--error" role="alert">
                    <p>{{ $formErrors->count() === 1 ? 'Il messaggio non è partito. Controlla questo punto:' : 'Il messaggio non è partito. Controlla questi punti:' }}</p>
                    <ul>
                        @foreach ($formErrors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="post" action="{{ url()->current() }}" class="contact-form__form" novalidate>
                <div class="contact-form__grid">
                    <div class="field">
                        <label for="{{ $uid }}-nome">Nome <span class="required-mark">(obbligatorio)</span></label>
                        <input type="text" id="{{ $uid }}-nome" name="nome" value="{{ $old('nome') }}" maxlength="100" autocomplete="name" required
                            @if ($formErrors->has('nome')) aria-invalid="true" @endif aria-describedby="{{ $describedBy('nome') }}">
                        @if ($formErrors->has('nome'))<p class="error-text" id="{{ $uid }}-nome-errore">{{ $formErrors->first('nome') }}</p>@endif
                    </div>
                    <div class="field">
                        <label for="{{ $uid }}-email">Email <span class="required-mark">(obbligatoria)</span></label>
                        <input type="email" id="{{ $uid }}-email" name="email" value="{{ $old('email') }}" maxlength="254" autocomplete="email" required
                            @if ($formErrors->has('email')) aria-invalid="true" @endif aria-describedby="{{ $describedBy('email') }}">
                        @if ($formErrors->has('email'))<p class="error-text" id="{{ $uid }}-email-errore">{{ $formErrors->first('email') }}</p>@endif
                    </div>
                    <div class="field">
                        <label for="{{ $uid }}-telefono">Telefono</label>
                        <input type="tel" id="{{ $uid }}-telefono" name="telefono" value="{{ $old('telefono') }}" maxlength="40" autocomplete="tel"
                            @if ($formErrors->has('telefono')) aria-invalid="true" @endif aria-describedby="{{ $describedBy('telefono', true) }}">
                        <p class="help" id="{{ $uid }}-telefono-aiuto">Facoltativo, se preferisci che ti chiamiamo.</p>
                        @if ($formErrors->has('telefono'))<p class="error-text" id="{{ $uid }}-telefono-errore">{{ $formErrors->first('telefono') }}</p>@endif
                    </div>
                    <div class="field">
                        <label for="{{ $uid }}-interesse">Ti interessa</label>
                        <select id="{{ $uid }}-interesse" name="interesse"
                            @if ($formErrors->has('interesse')) aria-invalid="true" @endif aria-describedby="{{ $describedBy('interesse') }}">
                            @foreach (ContactMessage::INTERESTS as $value => $label)
                                <option value="{{ $value }}" @selected($old('interesse', 'informazioni') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @if ($formErrors->has('interesse'))<p class="error-text" id="{{ $uid }}-interesse-errore">{{ $formErrors->first('interesse') }}</p>@endif
                    </div>
                    <div class="field contact-form__wide">
                        <label for="{{ $uid }}-oggetto">Oggetto</label>
                        <input type="text" id="{{ $uid }}-oggetto" name="oggetto" value="{{ $old('oggetto') }}" maxlength="150" placeholder="In breve, di cosa si tratta"
                            @if ($formErrors->has('oggetto')) aria-invalid="true" @endif aria-describedby="{{ $describedBy('oggetto') }}">
                        @if ($formErrors->has('oggetto'))<p class="error-text" id="{{ $uid }}-oggetto-errore">{{ $formErrors->first('oggetto') }}</p>@endif
                    </div>
                    <div class="field contact-form__wide">
                        <label for="{{ $uid }}-messaggio">Messaggio <span class="required-mark">(obbligatorio)</span></label>
                        <textarea id="{{ $uid }}-messaggio" name="messaggio" rows="7" maxlength="5000" required
                            @if ($formErrors->has('messaggio')) aria-invalid="true" @endif aria-describedby="{{ $describedBy('messaggio') }}">{{ $old('messaggio') }}</textarea>
                        @if ($formErrors->has('messaggio'))<p class="error-text" id="{{ $uid }}-messaggio-errore">{{ $formErrors->first('messaggio') }}</p>@endif
                    </div>
                </div>

                {{-- Trappola per i programmi che compilano tutti i campi: le persone non la vedono. --}}
                <div class="contact-form__trap" aria-hidden="true">
                    <label for="{{ $uid }}-sito-web">Lascia vuoto questo campo</label>
                    <input type="text" id="{{ $uid }}-sito-web" name="sito_web" value="" tabindex="-1" autocomplete="off">
                </div>
                <input type="hidden" name="aperto" value="{{ FormTimer::token() }}">

                <p class="contact-form__privacy">Usiamo i tuoi dati solo per risponderti e cancelliamo il messaggio dopo {{ (int) config('contact.retention_months') }} mesi. Maggiori dettagli nell'<a href="{{ url('/privacy') }}">informativa sulla privacy</a>.</p>

                <div class="form-actions">
                    <button class="btn" type="submit">Invia il messaggio</button>
                </div>
            </form>
        @endif
    </div>
</section>
