@extends('layouts.admin')

@section('title', 'Elimina tutte le foto')
@section('crumbs')
    <li><a href="{{ route('admin.media.index') }}">Immagini</a></li>
    <li>Elimina tutte</li>
@endsection
@section('heading', 'Elimina tutte le foto')

@section('content')
    <div class="danger-zone">
        <h2>Non si può annullare</h2>
        @if ($count === 0)
            <p>Nella libreria non ci sono foto.</p>
            <p><a href="{{ route('admin.media.index') }}">Torna alle immagini</a></p>
        @else
            <p>
                Vengono cancellate {{ $count === 1 ? 'la foto' : 'tutte le '.$count.' foto' }} della libreria, con tutte le versioni ridimensionate.
                Le foto spariscono dal sito subito, anche senza pubblicare: dove erano usate i visitatori vedono la scritta «[Foto da aggiungere]» (per esempio nella foto grande della home) finché non le ricarichi e le scegli di nuovo. La galleria invece sparisce finché è vuota.
            </p>
            @if ($usedIn->isNotEmpty())
                <p>Sono usate in: {{ $usedIn->map->label()->implode(', ') }}. Dopo averle ricaricate, sceglile di nuovo lì e pubblica.</p>
            @endif

            <form method="post" action="{{ route('admin.media.destroy-all') }}" class="stack">
                @csrf
                @method('delete')
                <div class="field @error('conferma') field--error @enderror">
                    <label for="conferma">Per confermare scrivi ELIMINA</label>
                    <input type="text" id="conferma" name="conferma" autocomplete="off" spellcheck="false" required>
                    @error('conferma')<p class="error-text">{{ $message }}</p>@enderror
                </div>
                <div class="toolbar">
                    <button class="btn btn--danger" type="submit">Elimina tutte le foto</button>
                    <a href="{{ route('admin.media.index') }}">Annulla</a>
                </div>
            </form>
        @endif
    </div>
@endsection
