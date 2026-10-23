@extends('layouts.admin')

@section('title', 'Clienti e schede')
@section('heading', 'Clienti e schede')
@section('lead', 'I clienti accedono con la loro email e vedono solo le proprie schede pubblicate. L\'account lo crei tu all\'iscrizione.')

@section('content')
    <div class="toolbar">
        <a class="btn" href="{{ route('admin.clients.create') }}">Nuovo cliente</a>
    </div>

    <form method="get" action="{{ route('admin.clients.index') }}" class="filters" role="search">
        <div>
            <label for="q">Cerca per nome o email</label>
            <input type="search" id="q" name="q" value="{{ $search }}" maxlength="100">
        </div>
        <div class="filters__narrow">
            <label for="stato">Mostra</label>
            <select id="stato" name="stato">
                <option value="attivi" @selected($status === 'attivi')>Attivi</option>
                <option value="disattivati" @selected($status === 'disattivati')>Disattivati</option>
                <option value="tutti" @selected($status === 'tutti')>Tutti</option>
            </select>
        </div>
        <div class="filters__narrow">
            <button class="btn btn--ghost" type="submit">Cerca</button>
        </div>
    </form>

    @if ($clients->isEmpty())
        <p class="panel">{{ $search !== '' ? 'Nessun cliente trovato.' : 'Ancora nessun cliente.' }}</p>
    @else
        <div class="table-scroll">
            <table class="table table--stack">
                <thead>
                    <tr>
                        <th scope="col">Cliente</th>
                        <th scope="col">Email</th>
                        <th scope="col">Schede pubblicate</th>
                        <th scope="col">Stato</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($clients as $client)
                        <tr>
                            <td class="table__title"><a href="{{ route('admin.clients.show', $client) }}">{{ $client->last_name }} {{ $client->first_name }}</a></td>
                            <td data-label="Email">{{ $client->email }}</td>
                            <td class="mono" data-label="Schede pubblicate">{{ $client->published_plans_count }}</td>
                            <td data-label="Stato">
                                @if (! $client->is_active)
                                    <span class="badge badge--off">Disattivato</span>
                                @elseif ($client->must_change_password)
                                    <span class="badge badge--draft">Primo accesso da fare</span>
                                @else
                                    <span class="badge badge--live">Attivo</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $clients->links() }}
    @endif
@endsection
