@extends('layouts.admin')
@use('App\Support\Format')

@section('title', 'Entrate')
@section('heading', 'Entrate')
@section('lead', 'Tutte le entrate registrate negli abbonamenti a entrate, giorno per giorno. Le entrate si registrano dalla pagina del cliente.')

@section('content')
    <form method="get" action="{{ route('admin.entries.index') }}" class="filters">
        <div class="filters__narrow">
            <label for="dal">Dal</label>
            <input type="date" id="dal" name="dal" value="{{ $filters['from'] }}">
        </div>
        <div class="filters__narrow">
            <label for="al">Al</label>
            <input type="date" id="al" name="al" value="{{ $filters['to'] }}">
        </div>
        @if ($plans->isNotEmpty())
            <div class="filters__narrow">
                <label for="abbonamento">Abbonamento</label>
                <select id="abbonamento" name="abbonamento">
                    <option value="">Tutti</option>
                    @foreach ($plans as $name)
                        <option value="{{ $name }}" @selected($filters['plan'] === $name)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div>
            <label for="q">Cliente</label>
            <input type="search" id="q" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Nome o email">
        </div>
        <div class="filters__narrow">
            <button class="btn btn--ghost" type="submit">Filtra</button>
        </div>
    </form>

    <div class="toolbar">
        <p>{{ $total === 1 ? '1 entrata' : $total.' entrate' }} {{ Format::period($filters['from'], $filters['to']) }}</p>
        @if ($total > 0)
            <a class="btn btn--ghost btn--small" href="{{ route('admin.entries.csv', request()->query()) }}">Scarica in Excel (CSV)</a>
        @endif
    </div>

    @if ($entries->isEmpty())
        <p class="panel">Nessuna entrata in questo periodo.</p>
    @else
        <div class="table-scroll">
            <table class="table table--stack">
                <thead>
                    <tr>
                        <th scope="col">Data</th>
                        <th scope="col">Cliente</th>
                        <th scope="col">Abbonamento</th>
                        <th scope="col">Registrata da</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $entry)
                        @php
                            $membership = $entry->membership;
                            $client = $membership->client;
                        @endphp
                        <tr>
                            <td class="mono table__title">{{ Format::date($entry->used_on) }}</td>
                            <td data-label="Cliente"><a href="{{ route('admin.clients.show', $client) }}#abbonamento">{{ $client->last_name }} {{ $client->first_name }}</a></td>
                            <td data-label="Abbonamento">
                                <div>
                                    {{ $membership->title() }}
                                    <span class="table__sub">{{ $membership->summary() }}</span>
                                </div>
                            </td>
                            <td data-label="Registrata da">
                                <div>
                                    {{ $entry->recorder?->fullName() ?? '—' }}
                                    <span class="table__sub">{{ Format::dateTime($entry->created_at) }}</span>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $entries->links() }}
    @endif
@endsection
