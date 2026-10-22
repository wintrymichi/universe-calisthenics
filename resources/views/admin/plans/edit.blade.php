@extends('layouts.admin')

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
        <fieldset class="repeater pdf-upload">
            <legend>PDF della scheda</legend>
            @if ($pdf)
                <div class="pdf-current">
                    <span class="pdf-current__icon" aria-hidden="true">PDF</span>
                    <span class="pdf-current__name">{{ $pdf->original_name }} <span class="mono">· {{ $pdf->humanSize() }} · caricato il {{ \App\Support\Format::date($pdf->created_at) }}</span></span>
                    <a href="{{ route('admin.plans.files.show', [$client, $plan, $pdf]) }}">Scarica</a>
                </div>
            @else
                <p class="repeater__help">Questa scheda non ha ancora un PDF: caricalo per poterla pubblicare.</p>
            @endif
            <div class="field @error('pdf') field--error @enderror">
                <label for="pdf">{{ $pdf ? 'Sostituisci con un altro PDF' : 'Carica il PDF' }}</label>
                <input type="file" id="pdf" name="pdf" accept=".pdf,application/pdf" aria-describedby="pdf_help">
                <p class="help" id="pdf_help">Solo PDF, fino a 15 MB. Il nuovo file entra nella bozza: {{ $client->first_name }} continua a vedere quello pubblicato finché non pubblichi.</p>
                @error('pdf')<p class="error-text">{{ $message }}</p>@enderror
            </div>
        </fieldset>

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
            <a href="{{ route('admin.clients.show', $client) }}">Torna al cliente</a>
        </div>
    </form>

    <section class="panel">
        <h2 class="panel__title">Copia la scheda</h2>
        <p>Crea una nuova bozza con lo stesso PDF e le stesse note, senza date. Serve per dare la stessa scheda a un altro cliente o per ripartire da questa.</p>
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
        <p>Cancella la scheda con tutte le versioni e i PDF. {{ $client->first_name }} non la vedrà più.</p>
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
