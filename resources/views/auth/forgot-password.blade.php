@extends('layouts.auth')

@section('title', 'Password dimenticata')

@section('content')
    <h1>Password dimenticata</h1>
    <p class="lead">Scrivi l'email con cui accedi: ti mandiamo un link per sceglierne una nuova. Il link vale {{ config('auth.passwords.users.expire') }} minuti e si può usare una volta sola.</p>

    @include('partials.flash')

    <form method="post" action="{{ route('password.email') }}" class="stack" novalidate>
        @csrf
        <div class="field">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
        </div>
        <div class="form-actions">
            <button class="btn" type="submit">Mandami il link</button>
            <a href="{{ route('login') }}">Torna all'accesso</a>
        </div>
    </form>
@endsection
