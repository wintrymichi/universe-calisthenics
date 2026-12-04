@extends('layouts.admin')

@section('title', 'Immagini')
@section('heading', 'Immagini')
@section('lead', 'Le foto caricate qui si possono usare in tutte le pagine. Il sito le ridimensiona, le converte in WebP e toglie i dati nascosti (posizione GPS, modello della fotocamera).')

@section('content')
    <section class="panel">
        <h2 class="panel__title">Carica foto</h2>
        <form method="post" action="{{ route('admin.media.store') }}" class="form" enctype="multipart/form-data" data-upload-one-by-one>
            @csrf
            <div class="fields">
                <div class="field @if ($errors->has('files') || $errors->has('files.*')) field--error @endif">
                    <label for="files">Foto<span class="req">obbligatorio</span></label>
                    <input type="file" id="files" name="files[]" accept="image/jpeg,image/png,image/webp" multiple required aria-describedby="files_help">
                    <p class="help" id="files_help">JPG, PNG o WebP, quante vuoi insieme (15 MB ciascuna): il pannello le carica una alla volta. Se il browser ha JavaScript spento, caricane al massimo 4 per volta. Carica le foto originali (dal telefono o dalla macchina fotografica, non quelle passate da WhatsApp): per essere nitide sugli schermi grandi devono essere larghe almeno 2400 pixel.</p>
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
            <p class="upload-progress" data-upload-status role="status" aria-live="polite" hidden></p>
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
                            <img src="{{ $item->url(960) }}" alt="" width="160" height="120" loading="lazy">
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

    @if ($media->total() > 0)
        <section class="danger-zone">
            <h2>Elimina tutte le foto</h2>
            <p>Per ricominciare da capo, per esempio per ricaricare tutte le foto in alta risoluzione. Le foto spariscono anche dalle pagine in cui sono usate.</p>
            <p><a class="btn btn--danger" href="{{ route('admin.media.delete-all') }}">Elimina tutte le {{ $media->total() }} foto…</a></p>
        </section>
    @endif
@endsection
