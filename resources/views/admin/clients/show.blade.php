@extends('layouts.admin')
@use('App\Support\Format')

@section('title', $client->fullName())
@section('crumbs')
    <li><a href="{{ route('admin.clients.index') }}">Clienti</a></li>
    <li>{{ $client->fullName() }}</li>
@endsection
@section('heading', $client->fullName())

@section('content')
    @if ($temporaryPassword)
        @include('admin.partials.temporary-password', ['for' => $client->fullName(), 'password' => $temporaryPassword])
    @endif

    <dl class="details-list">
        <dt>Email</dt>
        <dd>{{ $client->email }}</dd>
        <dt>Stato</dt>
        <dd>
            @if (! $client->is_active)
                <span class="badge badge--off">Disattivato</span> non può accedere
            @elseif ($client->temporaryPasswordExpired())
                <span class="badge badge--alert">Password temporanea scaduta</span> generane una nuova
            @elseif ($client->must_change_password)
                <span class="badge badge--draft">Primo accesso da fare</span> la password temporanea scade il {{ Format::dateTime($client->temporary_password_expires_at) }}
            @else
                <span class="badge badge--live">Attivo</span>
            @endif
        </dd>
        <dt>Ultimo accesso</dt>
        <dd>{{ $client->last_login_at ? Format::dateTime($client->last_login_at) : 'Mai' }}</dd>
        <dt>Cliente dal</dt>
        <dd>{{ Format::date($client->created_at) }}</dd>
    </dl>

    <div class="toolbar">
        <a class="btn btn--ghost btn--small" href="{{ route('admin.clients.edit', $client) }}">Modifica dati</a>
        <form method="post" action="{{ route('admin.clients.password', $client) }}" class="inline-form" data-confirm="Generare una nuova password temporanea? Quella attuale smette di funzionare e il cliente viene disconnesso.">
            @csrf
            <button class="btn btn--ghost btn--small" type="submit">Nuova password temporanea</button>
        </form>
        @if ($client->is_active)
            <form method="post" action="{{ route('admin.clients.link', $client) }}" class="inline-form">
                @csrf
                <button class="btn btn--ghost btn--small" type="submit">Invia link per la password</button>
            </form>
        @endif
        <form method="post" action="{{ route('admin.clients.status', $client) }}" class="inline-form" @if ($client->is_active) data-confirm="Disattivare il cliente? Non potrà più accedere finché non lo riattivi. Le schede restano." @endif>
            @csrf
            <button class="btn btn--ghost btn--small" type="submit">{{ $client->is_active ? 'Disattiva' : 'Riattiva' }}</button>
        </form>
        <a class="btn btn--ghost btn--small" href="{{ route('admin.clients.export', $client) }}">Scarica i suoi dati</a>
    </div>

    @include('admin.memberships.panel', ['current' => $currentMembership])

    <section class="panel">
        <h2 class="panel__title">
            Schede
            <a class="btn btn--small" href="{{ route('admin.plans.create', $client) }}">Carica una scheda</a>
        </h2>
        @if ($plans->isEmpty())
            <p>Nessuna scheda. Carica il PDF della scheda: il cliente lo vedrà nella sua area quando la pubblichi.</p>
        @else
            <ul class="rows">
                @foreach ($plans as $plan)
                    @php
                        $working = $plan->working();
                        $period = Format::period($working['starts_on'] ?? null, $working['ends_on'] ?? null);
                    @endphp
                    <li>
                        <div class="rows__main">
                            <div class="rows__title"><a href="{{ route('admin.plans.edit', [$client, $plan]) }}">{{ $plan->title() }}</a></div>
                            <div class="rows__sub">
                                {{ $period !== '' ? ucfirst($period) : 'Senza date' }}
                                @if (! $plan->isPublished())
                                    <span class="badge badge--off">Non pubblicata</span>
                                @else
                                    @if ($plan->isCurrent())
                                        <span class="badge badge--live">In corso</span>
                                    @endif
                                    @if ($plan->hasDraft())
                                        <span class="badge badge--draft">Modifiche da pubblicare</span>
                                    @endif
                                @endif
                            </div>
                        </div>
                        <div class="rows__actions">
                            <a class="btn btn--ghost btn--small" href="{{ route('admin.plans.edit', [$client, $plan]) }}">Apri</a>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="danger-zone">
        <h2>Elimina il cliente</h2>
        <p>Cancella l'account, gli abbonamenti con le entrate, tutte le schede e gli allegati. Serve per esempio quando un ex cliente chiede la cancellazione dei suoi dati. Se vuoi solo impedirgli di accedere, disattivalo.</p>
        <div class="toolbar">
            <a class="btn btn--danger" href="{{ route('admin.clients.delete', $client) }}">Elimina il cliente…</a>
        </div>
    </section>
@endsection
