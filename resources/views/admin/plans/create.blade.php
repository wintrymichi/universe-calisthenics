@extends('layouts.admin')

@section('title', 'Nuova scheda · '.$client->fullName())
@section('crumbs')
    <li><a href="{{ route('admin.clients.index') }}">Clienti</a></li>
    <li><a href="{{ route('admin.clients.show', $client) }}">{{ $client->fullName() }}</a></li>
    <li>Nuova scheda</li>
@endsection
@section('heading', 'Nuova scheda')
@section('lead', 'Per '.$client->fullName().'. Dopo la creazione aggiungi giorni, esercizi e allegati; il cliente la vede solo quando la pubblichi.')

@section('content')
    <form method="post" action="{{ route('admin.plans.store', $client) }}" class="form panel">
        @csrf
        <div class="fields">
            <div class="field @error('title') field--error @enderror">
                <label for="title">Titolo<span class="req">obbligatorio</span></label>
                <input type="text" id="title" name="title" value="{{ old('title') }}" maxlength="120" required autofocus aria-describedby="title_help">
                <p class="help" id="title_help">Per esempio «Ottobre 2026» o «Forza, fase 2».</p>
                @error('title')<p class="error-text">{{ $message }}</p>@enderror
            </div>
            <div class="field field--half @error('starts_on') field--error @enderror">
                <label for="starts_on">Valida dal</label>
                <input type="date" id="starts_on" name="starts_on" value="{{ old('starts_on') }}">
                @error('starts_on')<p class="error-text">{{ $message }}</p>@enderror
            </div>
            <div class="field field--half @error('ends_on') field--error @enderror">
                <label for="ends_on">Valida fino al</label>
                <input type="date" id="ends_on" name="ends_on" value="{{ old('ends_on') }}">
                @error('ends_on')<p class="error-text">{{ $message }}</p>@enderror
            </div>
        </div>
        <p class="help">Il cliente vede come «in corso» la scheda valida oggi; una scheda senza date vale sempre. Se ne valgono due, conta quella iniziata per ultima.</p>
        <div class="form-actions">
            <button class="btn" type="submit">Crea la scheda</button>
            <a href="{{ route('admin.clients.show', $client) }}">Annulla</a>
        </div>
    </form>
@endsection
