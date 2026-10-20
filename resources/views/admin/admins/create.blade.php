@extends('layouts.admin')

@section('title', 'Nuovo amministratore')
@section('crumbs')
    <li><a href="{{ route('admin.admins.index') }}">Amministratori</a></li>
    <li>Nuovo amministratore</li>
@endsection
@section('heading', 'Nuovo amministratore')
@section('lead', 'Potrà modificare tutto il sito, i clienti e le schede, e creare altri amministratori. Riceverà una password temporanea; al primo accesso sceglierà la sua e attiverà la verifica in due passaggi.')

@section('content')
    <form method="post" action="{{ route('admin.admins.store') }}" class="form panel">
        @csrf
        <div class="fields">
            <div class="field field--half @error('first_name') field--error @enderror">
                <label for="first_name">Nome<span class="req">obbligatorio</span></label>
                <input type="text" id="first_name" name="first_name" value="{{ old('first_name') }}" maxlength="80" autocomplete="off" required>
                @error('first_name')<p class="error-text">{{ $message }}</p>@enderror
            </div>
            <div class="field field--half @error('last_name') field--error @enderror">
                <label for="last_name">Cognome<span class="req">obbligatorio</span></label>
                <input type="text" id="last_name" name="last_name" value="{{ old('last_name') }}" maxlength="80" autocomplete="off" required>
                @error('last_name')<p class="error-text">{{ $message }}</p>@enderror
            </div>
            <div class="field @error('email') field--error @enderror">
                <label for="email">Email<span class="req">obbligatorio</span></label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" maxlength="190" autocomplete="off" required>
                @error('email')<p class="error-text">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="form-actions">
            <button class="btn" type="submit">Crea l'amministratore</button>
            <a href="{{ route('admin.admins.index') }}">Annulla</a>
        </div>
    </form>
@endsection
