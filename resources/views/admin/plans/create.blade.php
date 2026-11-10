@extends('layouts.admin')

@section('title', 'Nuova scheda · '.$client->fullName())
@section('crumbs')
    <li><a href="{{ route('admin.clients.index') }}">Clienti</a></li>
    <li><a href="{{ route('admin.clients.show', $client) }}">{{ $client->fullName() }}</a></li>
    <li>Nuova scheda</li>
@endsection
@section('heading', 'Nuova scheda')
@section('lead', 'Per '.$client->fullName().'. Carica il PDF della scheda: '.$client->first_name.' lo vede nella sua area, sfogliandolo nella pagina o scaricandolo.')

@section('content')
    <form method="post" action="{{ route('admin.plans.store', $client) }}" class="form panel" enctype="multipart/form-data">
        @csrf
        <div class="fields">
            <div class="field field--full pdf-upload @error('pdf') field--error @enderror">
                <label for="pdf">PDF della scheda<span class="req">obbligatorio</span></label>
                <input type="file" id="pdf" name="pdf" accept=".pdf,application/pdf" required aria-describedby="pdf_help">
                <p class="help" id="pdf_help">Solo PDF, fino a 15 MB. Se lo prepari in Word, Excel o Google Documenti, usa «Esporta come PDF».</p>
                @error('pdf')<p class="error-text">{{ $message }}</p>@enderror
            </div>
            <div class="field @error('title') field--error @enderror">
                <label for="title">Titolo<span class="req">obbligatorio</span></label>
                <input type="text" id="title" name="title" value="{{ old('title') }}" maxlength="120" required aria-describedby="title_help">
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
            <div class="field field--full @error('notes') field--error @enderror">
                <label for="notes">Note per il cliente</label>
                <textarea id="notes" name="notes" rows="3" maxlength="2000" aria-describedby="notes_help">{{ old('notes') }}</textarea>
                <p class="help" id="notes_help">Facoltative: compaiono sopra il PDF.</p>
                @error('notes')<p class="error-text">{{ $message }}</p>@enderror
            </div>
            <div class="field field--full">
                <input type="hidden" name="publish" value="0">
                <label class="check" for="publish">
                    <input type="checkbox" id="publish" name="publish" value="1" @checked(old('publish', '1') === '1')>
                    <span>Pubblica subito: {{ $client->first_name }} la vede appena la carichi</span>
                </label>
            </div>
        </div>
        <p class="help">Il cliente vede come «in corso» la scheda valida oggi; una scheda senza date vale sempre. Se ne valgono due, conta quella iniziata per ultima.</p>
        <div class="form-actions">
            <button class="btn" type="submit">Carica la scheda</button>
            <a href="{{ route('admin.clients.show', $client) }}">Annulla</a>
        </div>
    </form>
@endsection
