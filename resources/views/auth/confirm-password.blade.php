@extends('layouts.auth')

@section('title', 'Conferma la password')

@section('content')
    <h1>Conferma la password</h1>
    <p class="lead">Per questa operazione serve di nuovo la tua password.</p>

    @include('partials.flash')

    <form method="post" action="{{ route('password.confirm.store') }}" class="stack" novalidate>
        @csrf
        <div class="field">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" autocomplete="current-password" required autofocus>
        </div>
        <div class="form-actions">
            <button class="btn" type="submit">Conferma</button>
            <a href="{{ url()->previous() === url()->current() ? url('/') : url()->previous() }}">Annulla</a>
        </div>
    </form>
@endsection
