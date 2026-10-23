@extends('layouts.admin')
@use('App\Models\User')
@use('App\Services\Audit\AuditEvents')
@use('App\Support\Format')

@php
    // Per gli accessi non riusciti non c'è un autore: si mostra l'account a cui si riferiscono.
    $subjects = User::whereIn('id', $logs->getCollection()->where('subject_type', 'User')->pluck('subject_id')->filter()->unique())
        ->get(['id', 'first_name', 'last_name'])
        ->keyBy('id');
@endphp

@section('title', 'Registro attività')
@section('heading', 'Registro attività')
@section('lead', 'Accessi e modifiche: chi ha fatto cosa e quando. Non contiene password, codici né il contenuto delle schede. Le voci più vecchie di '.config('audit.retention_days').' giorni vengono cancellate.')

@section('content')
    <nav class="tabs" aria-label="Tipo di attività">
        <a href="{{ route('admin.audit.index', array_filter(['utente' => $userId])) }}" @if (! $group) aria-current="true" @endif>Tutto</a>
        @foreach ($groups as $key => $item)
            <a href="{{ route('admin.audit.index', array_filter(['tipo' => $key, 'utente' => $userId])) }}" @if ($group === $key) aria-current="true" @endif>{{ $item['label'] }}</a>
        @endforeach
    </nav>

    <form method="get" action="{{ route('admin.audit.index') }}" class="filters">
        @if ($group)
            <input type="hidden" name="tipo" value="{{ $group }}">
        @endif
        <div class="filters__narrow">
            <label for="utente">Amministratore</label>
            <select id="utente" name="utente">
                <option value="">Tutti</option>
                @foreach ($admins as $admin)
                    <option value="{{ $admin->id }}" @selected($userId === $admin->id)>{{ $admin->fullName() }}</option>
                @endforeach
            </select>
        </div>
        <div class="filters__narrow">
            <button class="btn btn--ghost" type="submit">Filtra</button>
        </div>
    </form>

    @if ($logs->isEmpty())
        <p class="panel">Nessuna attività registrata.</p>
    @else
        <div class="table-scroll">
            <table class="table table--stack">
                <thead>
                    <tr>
                        <th scope="col">Quando</th>
                        <th scope="col">Chi</th>
                        <th scope="col">Cosa</th>
                        <th scope="col">Indirizzo IP</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($logs as $log)
                        @php
                            $subject = $log->subject_type === 'User' ? $subjects->get($log->subject_id) : null;
                        @endphp
                        <tr>
                            <td class="mono" data-label="Quando">{{ Format::dateTime($log->created_at) }}</td>
                            <td data-label="Chi">{{ $log->user?->fullName() ?? '—' }}</td>
                            <td data-label="Cosa">
                                {{ AuditEvents::label($log->event) }}@if ($log->subject_label): {{ $log->subject_label }}@elseif ($subject && ! $log->user?->is($subject)): {{ $subject->fullName() }}@endif
                            </td>
                            <td class="mono" data-label="Indirizzo IP">{{ $log->ip_address }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $logs->links() }}
    @endif
@endsection
