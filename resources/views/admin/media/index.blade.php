@extends('layouts.admin')

@section('title', 'Immagini')
@section('heading', 'Immagini')
@section('lead', 'Le foto caricate qui si possono usare in tutte le pagine. Il sito le ridimensiona, le converte in WebP e toglie i dati nascosti (posizione GPS, modello della fotocamera).')

@section('content')
    <section class="panel">
        <h2 class="panel__title">Carica foto</h2>
        <form method="post" action="{{ route('admin.media.store') }}" class="form" enctype="multipart/form-data">
            @csrf
            <div class="fields">
                <div class="field @if ($errors->has('files') || $errors->has('files.*')) field--error @endif">
                    <label for="files">Foto<span class="req">obbligatorio</span></label>
                    <input type="file" id="files" name="files[]" accept="image/jpeg,image/png,image/webp" multiple required aria-describedby="files_help">
                    <p class="help" id="files_help">JPG, PNG o WebP, fino a 10 alla volta e 15 MB ciascuna. Carica le foto originali (dal telefono o dalla macchina fotografica, non quelle passate da WhatsApp): per essere nitide sugli schermi grandi devono essere larghe almeno 2400 pixel.</p>
                </div>
                <div class="field @error('alt') field--error @enderror">
                    <label for="alt">Descrizione</label>
                    <input type="text" id="alt" name="alt" value="{{ old('alt') }}" maxlength="250" aria-describedby="alt_help">
                    <p class="help" id="alt_help">Cosa si vede, per chi non può vedere la foto. Per esempio «Due atleti alla sbarra durante il corso serale». Vale per tutte le foto di questo caricamento; poi puoi cambiarla una per una.</p>
                </div>
            </div>
            <div class="form-actions">
                <button class="btn" type="submit">Carica</button>
            </div>
        </form>
    </section>

    <section class="panel">
        <h2 class="panel__title">Libreria</h2>
        @if ($media->isEmpty())
            <p>Nessuna foto caricata.</p>
        @else
            <ul class="media-grid">
                @foreach ($media as $item)
                    <li>
                        <a href="{{ route('admin.media.edit', $item) }}">
                            <img src="{{ $item->url(480) }}" alt="" width="160" height="120" loading="lazy">
                            <span>{{ $item->original_name }}</span>
                            @if (trim((string) $item->alt) === '')
                                <span class="badge badge--alert">Senza descrizione</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
            {{ $media->links() }}
        @endif
    </section>
@endsection
