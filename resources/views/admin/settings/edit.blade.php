@extends('layouts.admin')

@section('title', 'Contatti e impostazioni')
@section('heading', 'Contatti e impostazioni')
@section('lead', 'Nome, indirizzo, contatti e orari di apertura compaiono in fondo a ogni pagina e nelle sezioni «Dove siamo e contatti». Se cambiano, aggiorna anche la pagina Privacy.')

@section('content')
    @include('admin.partials.state', ['item' => $entry])

    <form method="post" action="{{ route('admin.settings.update') }}" class="form panel">
        @csrf
        @method('put')
        @include('admin.fields.fields', [
            'fields' => $fields,
            'values' => $values,
            'name' => 'data',
            'dot' => 'data',
            'upload' => 'upload',
            'uploadDot' => 'upload',
            'hasOld' => session()->hasOldInput('data'),
            'library' => collect(),
        ])
        <div class="form-actions">
            <button class="btn" type="submit">Salva nella bozza</button>
        </div>
    </form>

    @include('admin.partials.publish-bar', ['entry' => $entry])
@endsection
