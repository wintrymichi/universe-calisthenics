@extends('layouts.admin')
@use('App\Content\Blueprints')
@use('App\Support\Format')

@php
    $rows = collect($items)->map(fn ($item, $index) => ['item' => $item, 'summary' => $summaries[$index] ?? '']);

    // Le lezioni sul sito sono sempre in ordine di giorno e ora: qui si mostrano allo stesso modo.
    if ($slug === 'orari') {
        $rows = $rows->sortBy(fn ($row) => sprintf('%d %s', (int) ($row['item']['giorno'] ?? 9), $row['item']['inizio'] ?? ''))->values();
    }

    // Gli abbonamenti sul sito sono divisi per gruppo: qui pure, e le frecce spostano dentro il gruppo.
    $sections = $slug === 'abbonamenti'
        ? collect(Blueprints::PLAN_GROUPS)
            ->map(fn ($label, $key) => ['key' => $key, 'title' => $label, 'rows' => $rows->filter(fn ($row) => ($row['item']['gruppo'] ?? 'abbonamenti') === $key)->values()])
            ->filter(fn ($section) => $section['rows']->isNotEmpty())
            ->values()
        : collect([['key' => null, 'title' => null, 'rows' => $rows]]);
@endphp

@section('title', $config['label'])
@section('heading', $config['label'])
@section('lead', $config['intro'])

@section('content')
    @include('admin.partials.state', ['item' => $entry])

    @if ($documentFields)
        <section class="panel">
            <h2 class="panel__title">Note dell'elenco</h2>
            <form method="post" action="{{ route('admin.collections.document', $slug) }}" class="form">
                @csrf
                @method('put')
                @include('admin.fields.fields', [
                    'fields' => $documentFields,
                    'values' => $document,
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
        </section>
    @endif

    <section class="panel">
        <h2 class="panel__title">
            {{ $config['label'] }}
            <a class="btn btn--small" href="{{ route('admin.collections.create', $slug) }}">{{ $config['new'] }}</a>
        </h2>
        @if ($rows->isEmpty())
            <p>Ancora nessuna voce.</p>
        @else
            @foreach ($sections as $section)
                @if ($section['title'])
                    <h3 class="rows-group">
                        {{ $section['title'] }}
                        <a class="btn btn--ghost btn--small" href="{{ route('admin.collections.create', [$slug, 'gruppo' => $section['key']]) }}">Aggiungi qui</a>
                    </h3>
                @endif
                <ul class="rows">
                    @foreach ($section['rows'] as ['item' => $item, 'summary' => $summary])
                        @php
                            $itemId = $item['id'] ?? '';
                        @endphp
                        <li id="{{ $itemId }}">
                            <div class="rows__main">
                                <div class="rows__title">
                                    <a href="{{ route('admin.collections.edit', [$slug, $itemId]) }}">{{ $summary !== '' ? $summary : 'Senza nome' }}</a>
                                </div>
                                <div class="rows__sub">
                                    @if ($slug === 'abbonamenti')
                                        @php
                                            $prices = array_map(fn ($variant) => Format::chf($variant['prezzo'] ?? null), array_filter((array) ($item['varianti'] ?? []), 'is_array'));
                                        @endphp
                                        {{ $prices ? implode(' · ', array_filter($prices)) : 'Nessun prezzo' }}
                                        @unless ($item['visibile'] ?? true)
                                            <span class="badge badge--off">Nascosto</span>
                                        @endunless
                                        @if ($item['da_verificare'] ?? false)
                                            <span class="badge badge--alert">Da verificare</span>
                                        @endif
                                    @elseif ($slug === 'orari')
                                        {{ ($item['inizio'] ?? '').'–'.($item['fine'] ?? '') }}@if (! empty($item['istruttore'])) · {{ $item['istruttore'] }}@endif
                                    @endif
                                </div>
                            </div>
                            <div class="rows__actions">
                                @unless ($slug === 'orari')
                                    <form method="post" action="{{ route('admin.collections.move', [$slug, $itemId]) }}">
                                        @csrf
                                        <input type="hidden" name="direction" value="up">
                                        <button class="icon-btn" type="submit" @disabled($loop->first) aria-label="Sposta su: {{ $summary }}" title="Sposta su">↑</button>
                                    </form>
                                    <form method="post" action="{{ route('admin.collections.move', [$slug, $itemId]) }}">
                                        @csrf
                                        <input type="hidden" name="direction" value="down">
                                        <button class="icon-btn" type="submit" @disabled($loop->last) aria-label="Sposta giù: {{ $summary }}" title="Sposta giù">↓</button>
                                    </form>
                                @endunless
                                <a class="btn btn--ghost btn--small" href="{{ route('admin.collections.edit', [$slug, $itemId]) }}">Modifica</a>
                                <form method="post" action="{{ route('admin.collections.destroy', [$slug, $itemId]) }}" data-confirm="Togliere «{{ $summary }}» dalla bozza? Sul sito resta finché non pubblichi.">
                                    @csrf
                                    @method('delete')
                                    <button class="btn btn--danger btn--small" type="submit">Togli</button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        @endif
    </section>

    @include('admin.partials.publish-bar', ['entry' => $entry])
@endsection
