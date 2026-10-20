@extends('layouts.auth')

@section('title', 'Accedi')

@section('content')
    <h1>Accedi</h1>
    <p class="lead">Per i clienti della palestra e per chi gestisce il sito. L'account lo crea la palestra all'iscrizione.</p>

    @include('partials.flash')

    <form method="post" action="{{ route('login.store') }}" class="stack" novalidate>
        @csrf
        <div class="field">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" autocomplete="current-password" required>
        </div>
        <div class="form-actions">
            <button class="btn" type="submit">Accedi</button>
            <a href="{{ route('password.request') }}">Password dimenticata?</a>
        </div>
    </form>
@endsection
