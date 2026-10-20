@extends('layouts.admin')

@section('title', 'Pagine')
@section('heading', 'Pagine')
@section('lead', 'Ogni pagina è fatta di sezioni che metti nell\'ordine che vuoi. Le pagine Home, Abbonamenti, Orari, Contatti e Privacy servono al sito e non si possono eliminare.')

@section('content')
    <div class="toolbar">
        <a class="btn" href="{{ route('admin.pages.create') }}">Nuova pagina</a>
    </div>

    <ul class="rows">
        @foreach ($pages as $page)
            <li>
                <div class="rows__main">
                    <div class="rows__title">
                        <a href="{{ route('admin.pages.edit', $page->slug()) }}">{{ $page->working()['meta']['titolo'] ?? $page->slug() }}</a>
                    </div>
                    <div class="rows__sub">
                        <span class="mono">{{ $page->slug() === 'home' ? '/' : '/'.$page->slug() }}</span>
                        @if (! $page->isPublished())
                            <span class="badge badge--off">Non pubblicata</span>
                        @elseif ($page->hasDraft())
                            <span class="badge badge--draft">Modifiche da pubblicare</span>
                        @else
                            <span class="badge badge--live">Pubblicata</span>
                        @endif
                        @if ($page->isPublished() && ! ($page->published['meta']['nel_menu'] ?? false) && $page->slug() !== 'home')
                            <span>non nel menu</span>
                        @endif
                    </div>
                </div>
                <div class="rows__actions">
                    <a class="btn btn--ghost btn--small" href="{{ route('admin.pages.edit', $page->slug()) }}">Modifica</a>
                </div>
            </li>
        @endforeach
    </ul>
@endsection
