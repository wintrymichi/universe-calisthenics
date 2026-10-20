@extends('layouts.auth')

@section('title', 'Nuova password')

@section('content')
    <h1>Nuova password</h1>
    <p class="lead">Almeno 12 caratteri. Una frase di tre o quattro parole è facile da ricordare e difficile da indovinare.</p>

    @include('partials.flash')

    <form method="post" action="{{ route('password.update') }}" class="stack" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <div class="field">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
        </div>
        <div class="field">
            <label for="password">Nuova password</label>
            <input type="password" id="password" name="password" autocomplete="new-password" minlength="12" maxlength="128" required>
        </div>
        <div class="field">
            <label for="password_confirmation">Ripeti la nuova password</label>
            <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" minlength="12" maxlength="128" required>
        </div>
        <div class="form-actions">
            <button class="btn" type="submit">Salva la password</button>
        </div>
    </form>
@endsection
