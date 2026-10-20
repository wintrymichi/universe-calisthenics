@extends('layouts.admin')

@php
    $checkedFiles = session()->hasOldInput('data') ? array_filter((array) old('files', []), 'is_string') : $selectedFiles;
@endphp

@section('title', $plan->title().' · '.$client->fullName())
@section('crumbs')
    <li><a href="{{ route('admin.clients.index') }}">Clienti</a></li>
    <li><a href="{{ route('admin.clients.show', $client) }}">{{ $client->fullName() }}</a></li>
    <li>{{ $plan->title() }}</li>
@endsection
@section('heading', $plan->title())

@section('content')
    @include('admin.partials.state', [
        'item' => $plan,
        'publishedLabel' => 'Pubblicata',
        'notPublished' => $client->first_name.' non la vede finché non la pubblichi.',
    ])

    <form method="post" action="{{ route('admin.plans.update', [$client, $plan]) }}" class="form panel" enctype="multipart/form-data">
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

        <fieldset class="repeater">
            <legend>Allegati</legend>
            <p class="repeater__help">{{ $client->first_name }} vede solo gli allegati spuntati, dopo la pubblicazione.</p>
            @if ($files->isNotEmpty())
                <ul class="files-list">
                    @foreach ($files as $file)
                        <li>
                            <label class="check">
                                <input type="checkbox" name="files[]" value="{{ $file->id }}" @checked(in_array($file->id, $checkedFiles, true))>
                                <span>{{ $file->original_name }} <span class="mono">· {{ $file->humanSize() }}</span></span>
                            </label>
                            <a href="{{ route('admin.plans.files.show', [$client, $plan, $file]) }}">Scarica</a>
                        </li>
                    @endforeach
                </ul>
            @endif
            <div class="field @error('new_file') field--error @enderror">
                <label for="new_file">Aggiungi un allegato</label>
                <input type="file" id="new_file" name="new_file" accept=".pdf,.xlsx,.jpg,.jpeg,.png,.webp" aria-describedby="new_file_help">
                <p class="help" id="new_file_help">PDF, Excel (.xlsx), JPG, PNG o WebP, fino a 15 MB. Si aggiunge spuntato quando salvi.</p>
                @error('new_file')<p class="error-text">{{ $message }}</p>@enderror
            </div>
        </fieldset>

        <div class="form-actions">
            <button class="btn" type="submit">Salva nella bozza</button>
            <a href="{{ route('admin.clients.show', $client) }}">Torna al cliente</a>
        </div>
    </form>

    <section class="panel">
        <h2 class="panel__title">Copia la scheda</h2>
        <p>Crea una nuova bozza con gli stessi giorni ed esercizi, senza date né allegati. Serve per la scheda del mese dopo o per un altro cliente.</p>
        <form method="post" action="{{ route('admin.plans.duplicate', [$client, $plan]) }}" class="filters">
            @csrf
            <div>
                <label for="client_id">Per</label>
                <select id="client_id" name="client_id">
                    <option value="{{ $client->id }}" selected>{{ $client->fullName() }} (stesso cliente)</option>
                    @foreach ($clients as $other)
                        @unless ($other->is($client))
                            <option value="{{ $other->id }}">{{ $other->last_name }} {{ $other->first_name }}</option>
                        @endunless
                    @endforeach
                </select>
            </div>
            <div class="filters__narrow">
                <button class="btn btn--ghost" type="submit">Crea la copia</button>
            </div>
        </form>
    </section>

    <section class="danger-zone">
        <h2>Elimina la scheda</h2>
        <p>Cancella la scheda con tutte le versioni e gli allegati. {{ $client->first_name }} non la vedrà più.</p>
        <form method="post" action="{{ route('admin.plans.destroy', [$client, $plan]) }}" class="toolbar" data-confirm="Eliminare la scheda «{{ $plan->title() }}»? Non si può annullare.">
            @csrf
            @method('delete')
            <button class="btn btn--danger" type="submit">Elimina la scheda</button>
        </form>
    </section>

    <div class="publish-bar">
        <div class="publish-bar__inner">
            <p class="publish-bar__note">
                @if ($plan->hasDraft())
                    Ci sono modifiche che {{ $client->first_name }} non vede ancora.
                @else
                    {{ $client->first_name }} vede questa versione.
                @endif
            </p>
            <a class="btn btn--ghost btn--small" href="{{ route('admin.plans.preview', [$client, $plan]) }}">Anteprima</a>
            @if ($plan->hasDraft())
                <form method="post" action="{{ route('admin.plans.publish', [$client, $plan]) }}" class="inline-form" data-confirm="Pubblicare la scheda? {{ $client->first_name }} la vedrà subito nella sua area.">
                    @csrf
                    <button class="btn btn--small" type="submit">Pubblica</button>
                </form>
                @if ($plan->isPublished())
                    <form method="post" action="{{ route('admin.plans.discard', [$client, $plan]) }}" class="inline-form" data-confirm="Scartare le modifiche non pubblicate? Resta la versione che il cliente vede adesso.">
                        @csrf
                        <button class="btn btn--danger btn--small" type="submit">Scarta modifiche</button>
                    </form>
                @endif
            @endif
            <a class="btn btn--ghost btn--small" href="{{ route('admin.plans.revisions', [$client, $plan]) }}">Versioni precedenti</a>
        </div>
    </div>
@endsection
