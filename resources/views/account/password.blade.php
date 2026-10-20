@php
    $user = auth()->user();
    $layout = $forced ? 'layouts.auth' : ($user->isAdmin() ? 'layouts.admin' : 'layouts.client');
@endphp
@extends($layout)

@section('title', 'Cambia password')
@section('heading', 'Cambia password')

@section('content')
    @if ($layout !== 'layouts.admin')
        <div class="narrow">
            <h1 class="page-title">{{ $forced ? 'Scegli la tua password' : 'Cambia password' }}</h1>
    @endif

    @if ($forced)
        <p class="lead">Hai fatto il primo accesso con una password temporanea. Prima di continuare scegline una tua, che conosci solo tu.</p>
        @include('partials.flash')
    @else
        <p class="{{ $layout === 'layouts.admin' ? 'admin-lead' : 'page-lead' }}">Dopo il cambio, le altre sessioni aperte con la vecchia password vengono chiuse.</p>
    @endif

    <form method="post" action="{{ route('password.change.update') }}" class="stack" novalidate>
        @csrf
        @method('put')
        <div class="field">
            <label for="current_password">{{ $forced ? 'Password temporanea' : 'Password attuale' }}</label>
            <input type="password" id="current_password" name="current_password" autocomplete="current-password" required autofocus>
        </div>
        <div class="field">
            <label for="password">Nuova password</label>
            <input type="password" id="password" name="password" autocomplete="new-password" minlength="12" maxlength="128" required aria-describedby="password_help">
            <p class="help" id="password_help">Almeno 12 caratteri. Una frase di tre o quattro parole è facile da ricordare e difficile da indovinare.</p>
        </div>
        <div class="field">
            <label for="password_confirmation">Ripeti la nuova password</label>
            <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" minlength="12" maxlength="128" required>
        </div>
        <div class="form-actions">
            <button class="btn" type="submit">Salva la password</button>
        </div>
    </form>

    @if ($forced)
        <form method="post" action="{{ route('logout') }}" class="stack">
            @csrf
            <button class="btn--link" type="submit">Esci senza cambiarla</button>
        </form>
    @endif

    @if ($layout !== 'layouts.admin')
        </div>
    @endif
@endsection
