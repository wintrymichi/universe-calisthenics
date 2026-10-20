@use('App\Support\Format')
@php
    // Finché la 2FA non è confermata il pannello è chiuso: la pagina usa il layout dell'accesso.
    $layout = $confirmed ? 'layouts.admin' : 'layouts.auth';
    $codeError = $errors->confirmTwoFactorAuthentication->first('code') ?: $errors->first('code');
@endphp
@extends($layout)

@section('title', 'Verifica in due passaggi')
@section('heading', 'Il mio account')

@section('content')
    @unless ($confirmed)
        <h1>Verifica in due passaggi</h1>
        @include('partials.flash')
    @endunless

    @if ($confirmed)
        <section class="panel">
            <h2 class="panel__title">Verifica in due passaggi</h2>
            <p><span class="badge badge--live">Attiva</span> dal {{ Format::dateTime($user->two_factor_confirmed_at) }}. A ogni accesso, dopo la password, ti chiediamo il codice dell'app sul telefono.</p>

            @if ($recoveryCodes)
                <div class="notice notice--secret" role="status">
                    <p><strong>Codici di recupero.</strong> Ognuno vale una volta, se non hai il telefono. Stampali o salvali in un posto sicuro: dopo aver lasciato questa pagina non li vedrai più.</p>
                    <ul class="codes">
                        @foreach ($recoveryCodes as $code)
                            <li>{{ $code }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <p>Se perdi il telefono, usa un codice di recupero oppure chiedi a un altro amministratore di azzerare la verifica dalla pagina Amministratori.</p>
            <form method="post" action="{{ route('two-factor.recovery-codes') }}" class="toolbar" data-confirm="Creare nuovi codici di recupero? Quelli vecchi smetteranno di funzionare.">
                @csrf
                <button class="btn btn--ghost" type="submit">Crea nuovi codici di recupero</button>
            </form>
        </section>

        <section class="panel">
            <h2 class="panel__title">Password</h2>
            <p>Account: {{ $user->email }}</p>
            <p><a class="btn btn--ghost" href="{{ route('password.change') }}">Cambia password</a></p>
        </section>
    @elseif ($pending)
        <p class="lead">Ultimo passo prima di entrare nel pannello. Serve un'app di autenticazione sul telefono, per esempio Google Authenticator, Microsoft Authenticator, 2FAS o l'app Password dell'iPhone.</p>
        <ol class="stack">
            <li>
                <p><strong>Inquadra il codice QR</strong> con l'app.</p>
                <div class="qr">{!! $qrCode !!}</div>
                <details>
                    <summary>Non riesci a inquadrarlo? Scrivi la chiave a mano</summary>
                    <p class="mono">{{ $setupKey }}</p>
                </details>
            </li>
            <li>
                <form method="post" action="{{ route('two-factor.confirm') }}" class="stack" novalidate>
                    @csrf
                    <div class="field @if ($codeError) field--error @endif">
                        <label for="code">Scrivi il codice di 6 cifre che mostra l'app</label>
                        <input type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="8" required autofocus @if ($codeError) aria-invalid="true" aria-describedby="code_error" @endif>
                        @if ($codeError)
                            <p class="error-text" id="code_error">{{ $codeError }}</p>
                        @endif
                    </div>
                    <div class="form-actions">
                        <button class="btn" type="submit">Conferma e attiva</button>
                    </div>
                </form>
            </li>
        </ol>
    @else
        <p class="lead">Per entrare nel pannello serve, oltre alla password, un codice che cambia ogni 30 secondi e che compare in un'app sul tuo telefono. Così, anche se qualcuno scoprisse la tua password, senza il telefono non potrebbe entrare.</p>
        <form method="post" action="{{ route('two-factor.enable') }}" class="form-actions">
            @csrf
            <button class="btn" type="submit">Inizia la configurazione</button>
        </form>
    @endif

    @unless ($confirmed)
        <form method="post" action="{{ route('logout') }}" class="stack">
            @csrf
            <button class="btn--link" type="submit">Esci</button>
        </form>
    @endunless
@endsection
