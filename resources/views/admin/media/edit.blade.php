@extends('layouts.admin')
@use('App\Support\Format')

@section('title', $media->original_name)
@section('crumbs')
    <li><a href="{{ route('admin.media.index') }}">Immagini</a></li>
    <li>{{ $media->original_name }}</li>
@endsection
@section('heading', 'Foto')

@section('content')
    <img class="media-preview" src="{{ $media->url(2400) }}" srcset="{{ $media->srcset(1600) }}" sizes="(min-width: 1300px) 1200px, 100vw" alt="{{ $media->alt }}" width="{{ $media->width }}" height="{{ $media->height }}">

    <dl class="details-list">
        <dt>File</dt>
        <dd>{{ $media->original_name }}</dd>
        <dt>Dimensioni</dt>
        <dd>
            {{ $media->width }} × {{ $media->height }} px
            @if ($media->width < 1600)
                <span class="stamp">Piccola: sui computer può sembrare sfocata</span>
            @endif
        </dd>
        <dt>Versioni per il sito</dt>
        <dd>{{ implode(', ', $media->widths()) }} px di larghezza</dd>
        <dt>Caricata</dt>
        <dd>{{ Format::dateTime($media->created_at) }}@if ($media->uploader) da {{ $media->uploader->fullName() }}@endif</dd>
    </dl>

    <section class="panel">
        <h2 class="panel__title">Descrizione</h2>
        <form method="post" action="{{ route('admin.media.update', $media) }}" class="form">
            @csrf
            @method('put')
            <div class="field @error('alt') field--error @enderror">
                <label for="alt">Cosa si vede nella foto</label>
                <input type="text" id="alt" name="alt" value="{{ old('alt', $media->alt) }}" maxlength="250" aria-describedby="alt_help">
                <p class="help" id="alt_help">La leggono i lettori di schermo e Google. Lasciala vuota solo se la foto è decorativa.</p>
            </div>
            <div class="form-actions">
                <button class="btn" type="submit">Salva</button>
            </div>
        </form>
    </section>

    <section class="panel">
        <h2 class="panel__title">Sostituisci il file</h2>
        <form method="post" action="{{ route('admin.media.replace', $media) }}" class="form" enctype="multipart/form-data">
            @csrf
            <div class="field @error('file') field--error @enderror">
                <label for="file">Foto nuova (JPG, PNG o WebP)</label>
                <input type="file" id="file" name="file" accept="image/jpeg,image/png,image/webp" required aria-describedby="file_help">
                <p class="help" id="file_help">Per esempio la stessa foto in alta risoluzione. Ovunque sia usata (pagine, galleria, allenatori) il sito mostra subito quella nuova, senza bisogno di pubblicare; la descrizione resta questa. Per una foto nitida sugli schermi grandi serve un originale largo almeno 2400 pixel.</p>
                @error('file')
                    <p class="error-text">{{ $message }}</p>
                @enderror
            </div>
            <div class="form-actions">
                <button class="btn" type="submit">Sostituisci</button>
            </div>
        </form>
    </section>

    <section class="panel">
        <h2 class="panel__title">Dove è usata</h2>
        @if ($usedIn->isEmpty())
            <p>In nessun contenuto: si può eliminare.</p>
        @else
            <ul class="rows">
                @foreach ($usedIn as $entry)
                    <li>
                        <div class="rows__main">
                            <div class="rows__title"><a href="{{ $entry->editUrl() }}">{{ $entry->label() }}</a></div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="danger-zone">
        <h2>Elimina la foto</h2>
        @if ($usedIn->isEmpty())
            <p>La foto e tutte le sue versioni ridimensionate vengono cancellate.</p>
            <form method="post" action="{{ route('admin.media.destroy', $media) }}" class="toolbar" data-confirm="Eliminare questa foto? Non si può annullare.">
                @csrf
                @method('delete')
                <button class="btn btn--danger" type="submit">Elimina</button>
            </form>
        @else
            <p>Per eliminarla, toglila prima dai contenuti elencati sopra e pubblica. Anche le versioni precedenti dei contenuti possono usarla: in quel caso resta finché quelle versioni esistono.</p>
        @endif
    </section>
@endsection
