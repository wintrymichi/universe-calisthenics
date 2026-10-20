@extends('layouts.admin')

@section('title', 'Elimina '.$client->fullName())
@section('crumbs')
    <li><a href="{{ route('admin.clients.index') }}">Clienti</a></li>
    <li><a href="{{ route('admin.clients.show', $client) }}">{{ $client->fullName() }}</a></li>
    <li>Elimina</li>
@endsection
@section('heading', 'Elimina '.$client->fullName())

@section('content')
    <div class="danger-zone">
        <h2>Non si può annullare</h2>
        <p>
            Vengono cancellati l'account di {{ $client->fullName() }},
            {{ $plansCount === 1 ? 'la sua scheda' : 'le sue '.$plansCount.' schede' }} con tutte le versioni e gli allegati.
            Nel registro resta solo che il cliente è stato eliminato, da chi e quando.
        </p>
        <p>Se ti servono i suoi dati, <a href="{{ route('admin.clients.export', $client) }}">scaricali prima</a>. Se vuoi solo impedirgli di accedere, torna indietro e disattivalo.</p>

        <form method="post" action="{{ route('admin.clients.destroy', $client) }}" class="stack">
            @csrf
            @method('delete')
            <div class="field @error('conferma') field--error @enderror">
                <label for="conferma">Per confermare scrivi l'email del cliente: {{ $client->email }}</label>
                <input type="text" id="conferma" name="conferma" autocomplete="off" spellcheck="false" required>
                @error('conferma')<p class="error-text">{{ $message }}</p>@enderror
            </div>
            <div class="toolbar">
                <button class="btn btn--danger" type="submit">Elimina definitivamente</button>
                <a href="{{ route('admin.clients.show', $client) }}">Annulla</a>
            </div>
        </form>
    </div>
@endsection
