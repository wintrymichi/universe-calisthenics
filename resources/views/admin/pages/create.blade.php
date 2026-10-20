@extends('layouts.admin')

@section('title', 'Nuova pagina')
@section('crumbs')
    <li><a href="{{ route('admin.pages.index') }}">Pagine</a></li>
    <li>Nuova pagina</li>
@endsection
@section('heading', 'Nuova pagina')
@section('lead', 'La pagina nasce come bozza vuota: dopo aggiungi le sezioni e la pubblichi quando è pronta.')

@section('content')
    <form method="post" action="{{ route('admin.pages.store') }}" class="form panel">
        @csrf
        <div class="fields">
            <div class="field @error('titolo') field--error @enderror">
                <label for="titolo">Titolo<span class="req">obbligatorio</span></label>
                <input type="text" id="titolo" name="titolo" value="{{ old('titolo') }}" maxlength="80" required autofocus>
                @error('titolo')<p class="error-text">{{ $message }}</p>@enderror
            </div>
            <div class="field @error('slug') field--error @enderror">
                <label for="slug">Indirizzo</label>
                <input type="text" id="slug" name="slug" value="{{ old('slug') }}" maxlength="60" pattern="[a-z0-9]+(-[a-z0-9]+)*" aria-describedby="slug_help">
                <p class="help" id="slug_help">Quello che va dopo {{ url('/') }}/. Lascialo vuoto per crearlo dal titolo. Solo lettere minuscole senza accenti, numeri e trattini; dopo la creazione non si cambia.</p>
                @error('slug')<p class="error-text">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="form-actions">
            <button class="btn" type="submit">Crea la pagina</button>
            <a href="{{ route('admin.pages.index') }}">Annulla</a>
        </div>
    </form>
@endsection
