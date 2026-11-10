@extends('layouts.admin')
@use('App\Support\Format')
@use('App\Services\Audit\AuditEvents')

@section('title', 'Panoramica')
@section('heading', 'Ciao '.auth()->user()->first_name)
@section('lead', 'Da qui modifichi il sito, gli abbonamenti, gli orari e le schede dei clienti. Ogni modifica resta in bozza finché non la pubblichi.')

@section('content')
    @if ($plansToVerify || $scheduleToVerify)
        <div class="attention">
            <strong>Da verificare</strong>
            <ul>
                @if ($plansToVerify)
                    <li><a href="{{ route('admin.collections.index', 'abbonamenti') }}">{{ $plansToVerify }} abbonamenti</a> hanno ancora i dati copiati dal vecchio sito: controlla prezzi, cosa comprendono e condizioni, poi togli la spunta «Da verificare».</li>
                @endif
                @if ($scheduleToVerify)
                    <li><a href="{{ route('admin.collections.index', 'orari') }}">Gli orari dei corsi</a> sono segnati da verificare.</li>
                @endif
            </ul>
        </div>
    @endif

    <div class="stats">
        <div><strong>{{ $activeClients }}</strong><span>clienti attivi</span></div>
        <div><strong>{{ $publishedPlans }}</strong><span>schede pubblicate</span></div>
        <div><strong>{{ $drafts->count() }}</strong><span>contenuti con modifiche da pubblicare</span></div>
        <div><strong>{{ $unreadMessages }}</strong><span><a href="{{ route('admin.messages.index', ['stato' => 'da-leggere']) }}">{{ $unreadMessages === 1 ? 'messaggio dal sito da leggere' : 'messaggi dal sito da leggere' }}</a></span></div>
    </div>

    <div class="panel-pair">
        <section class="panel">
            <h2 class="panel__title">Modifiche da pubblicare</h2>
            @if ($drafts->isEmpty())
                <p>Nessuna: il sito mostra tutto quello che è stato salvato.</p>
            @else
                <ul class="rows">
                    @foreach ($drafts as $entry)
                        <li>
                            <div class="rows__main">
                                <div class="rows__title"><a href="{{ $entry->editUrl() }}">{{ $entry->label() }}</a></div>
                                <div class="rows__sub">Bozza del {{ Format::dateTime($entry->draft_updated_at) }}@if ($entry->draftAuthor), {{ $entry->draftAuthor->first_name }}@endif</div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="panel">
            <h2 class="panel__title">
                Schede in bozza
                <a class="btn btn--small" href="{{ route('admin.clients.index') }}">Clienti</a>
            </h2>
            @if ($planDrafts->isEmpty())
                <p>Nessuna scheda con modifiche da pubblicare.</p>
            @else
                <ul class="rows">
                    @foreach ($planDrafts as $plan)
                        <li>
                            <div class="rows__main">
                                <div class="rows__title"><a href="{{ route('admin.plans.edit', [$plan->client, $plan]) }}">{{ $plan->title() }}</a></div>
                                <div class="rows__sub">{{ $plan->client->fullName() }} · bozza del {{ Format::dateTime($plan->draft_updated_at) }}</div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <section class="panel">
        <h2 class="panel__title">
            Ultime attività
            <a class="btn btn--ghost btn--small" href="{{ route('admin.audit.index') }}">Registro completo</a>
        </h2>
        <div class="table-scroll">
            <table class="table table--stack">
                <thead>
                    <tr><th scope="col">Quando</th><th scope="col">Chi</th><th scope="col">Cosa</th></tr>
                </thead>
                <tbody>
                    @foreach ($recent as $log)
                        <tr>
                            <td class="mono" data-label="Quando">{{ Format::dateTime($log->created_at) }}</td>
                            <td data-label="Chi">{{ $log->user?->fullName() ?? '—' }}</td>
                            <td data-label="Cosa">{{ AuditEvents::label($log->event) }}@if ($log->subject_label): {{ $log->subject_label }}@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
