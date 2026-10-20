@extends('layouts.auth')

@section('title', 'Codice di verifica')

@section('content')
    <h1>Codice di verifica</h1>
    <p class="lead">Apri l'app di autenticazione sul telefono e scrivi il codice di 6 cifre per {{ $site['nome'] ?? config('app.name') }}.</p>

    @include('partials.flash')

    <form method="post" action="{{ route('two-factor.login.store') }}" class="stack" novalidate>
        @csrf
        <div class="field">
            <label for="code">Codice</label>
            <input type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="8" autofocus>
        </div>
        <div class="form-actions">
            <button class="btn" type="submit">Verifica</button>
        </div>
    </form>

    <details @if ($errors->has('recovery_code')) open @endif>
        <summary>Non hai il telefono? Usa un codice di recupero</summary>
        <form method="post" action="{{ route('two-factor.login.store') }}" class="stack">
            @csrf
            <div class="field">
                <label for="recovery_code">Codice di recupero</label>
                <input type="text" id="recovery_code" name="recovery_code" autocomplete="off" spellcheck="false" maxlength="40">
                <p class="help">Uno dei codici che hai salvato quando hai attivato la verifica. Ogni codice vale una volta.</p>
            </div>
            <div class="form-actions">
                <button class="btn btn--ghost" type="submit">Usa il codice di recupero</button>
            </div>
        </form>
    </details>
@endsection
