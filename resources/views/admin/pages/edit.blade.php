@extends('layouts.admin')
@use('Illuminate\Support\Str')

@php
    $title = $meta['titolo'] ?? $slug;
@endphp

@section('title', $title)
@section('crumbs')
    <li><a href="{{ route('admin.pages.index') }}">Pagine</a></li>
    <li>{{ $title }}</li>
@endsection
@section('heading', $title)

@section('content')
    @include('admin.partials.state', ['item' => $entry])

    <section class="panel">
        <h2 class="panel__title">Sezioni</h2>
        @if ($sections === [])
            <p>La pagina non ha ancora sezioni: aggiungine una qui sotto.</p>
        @else
            <ul class="rows">
                @foreach ($sections as $section)
                    @php
                        $label = $sectionTypes[$section['type']]['label'] ?? $section['type'];
                        $summary = trim((string) ($section['data']['titolo'] ?? ''));
                        if ($summary === '') {
                            $summary = Str::limit(trim(html_entity_decode(strip_tags((string) ($section['data']['testo'] ?? '')))), 90);
                        }
                    @endphp
                    <li id="{{ $section['id'] }}">
                        <div class="rows__main">
                            <div class="rows__title">
                                <a href="{{ route('admin.sections.edit', [$slug, $section['id']]) }}">{{ $label }}</a>
                            </div>
                            @if ($summary !== '')
                                <div class="rows__sub">{{ $summary }}</div>
                            @endif
                        </div>
                        <div class="rows__actions">
                            <form method="post" action="{{ route('admin.sections.move', [$slug, $section['id']]) }}">
                                @csrf
                                <input type="hidden" name="direction" value="up">
                                <button class="icon-btn" type="submit" @disabled($loop->first) aria-label="Sposta su: {{ $label }}" title="Sposta su">↑</button>
                            </form>
                            <form method="post" action="{{ route('admin.sections.move', [$slug, $section['id']]) }}">
                                @csrf
                                <input type="hidden" name="direction" value="down">
                                <button class="icon-btn" type="submit" @disabled($loop->last) aria-label="Sposta giù: {{ $label }}" title="Sposta giù">↓</button>
                            </form>
                            <a class="btn btn--ghost btn--small" href="{{ route('admin.sections.edit', [$slug, $section['id']]) }}">Modifica</a>
                            <form method="post" action="{{ route('admin.sections.destroy', [$slug, $section['id']]) }}" data-confirm="Togliere la sezione «{{ $label }}» dalla bozza? Sul sito resta finché non pubblichi.">
                                @csrf
                                @method('delete')
                                <button class="btn btn--danger btn--small" type="submit">Togli</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        <form method="post" action="{{ route('admin.sections.store', $slug) }}" class="filters">
            @csrf
            <div>
                <label for="type">Aggiungi una sezione in fondo</label>
                <select id="type" name="type" aria-describedby="type_help">
                    @foreach ($sectionTypes as $key => $type)
                        <option value="{{ $key }}" @selected(old('type') === $key)>{{ $type['label'] }}: {{ $type['help'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filters__narrow">
                <button class="btn" type="submit">Aggiungi</button>
            </div>
            <p class="help filters__help" id="type_help">Dopo averla aggiunta la compili e la sposti con le frecce.</p>
        </form>
    </section>

    <section class="panel">
        <h2 class="panel__title">Dati della pagina</h2>
        <form method="post" action="{{ route('admin.pages.update', $slug) }}" class="form">
            @csrf
            @method('put')
            @include('admin.fields.fields', [
                'fields' => $metaFields,
                'values' => $meta,
                'name' => 'data',
                'dot' => 'data',
                'upload' => 'upload',
                'uploadDot' => 'upload',
                'hasOld' => session()->hasOldInput('data'),
                'library' => collect(),
            ])
            <p class="help">Indirizzo della pagina: <span class="mono">{{ $slug === 'home' ? url('/') : url('/'.$slug) }}</span></p>
            <div class="form-actions">
                <button class="btn" type="submit">Salva nella bozza</button>
            </div>
        </form>
    </section>

    @unless ($isSystem)
        <section class="danger-zone">
            <h2>Togli o elimina la pagina</h2>
            <p>«Togli dal sito» la nasconde ai visitatori e la tiene qui come bozza. «Elimina» la cancella con tutte le sue versioni e non si può annullare.</p>
            <div class="toolbar">
                @if ($entry->isPublished())
                    <form method="post" action="{{ route('admin.pages.unpublish', $slug) }}" data-confirm="Togliere la pagina dal sito? Resterà qui come bozza.">
                        @csrf
                        <button class="btn btn--ghost" type="submit">Togli dal sito</button>
                    </form>
                @endif
                <form method="post" action="{{ route('admin.pages.destroy', $slug) }}" data-confirm="Eliminare la pagina e tutte le sue versioni? Non si può annullare.">
                    @csrf
                    @method('delete')
                    <button class="btn btn--danger" type="submit">Elimina la pagina</button>
                </form>
            </div>
        </section>
    @endunless

    @include('admin.partials.publish-bar', ['entry' => $entry])
@endsection
