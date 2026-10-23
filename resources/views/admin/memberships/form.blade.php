@extends('layouts.admin')

@php
    $title = $membership ? 'Abbonamento '.$membership->title() : 'Nuovo abbonamento';
@endphp

@section('title', $title.' · '.$client->fullName())
@section('crumbs')
    <li><a href="{{ route('admin.clients.index') }}">Clienti</a></li>
    <li><a href="{{ route('admin.clients.show', $client) }}">{{ $client->fullName() }}</a></li>
    <li>{{ $membership ? 'Abbonamento' : 'Nuovo abbonamento' }}</li>
@endsection
@section('heading', $title)
@section('lead', 'Per '.$client->fullName().'. '.$client->first_name.' vede nella sua area fino a quando vale e, se è a entrate, quante ne restano.')

@section('content')
    <form method="post" action="{{ $membership ? route('admin.memberships.update', [$client, $membership]) : route('admin.memberships.store', $client) }}" class="form panel">
        @csrf
        @if ($membership)
            @method('put')
        @endif
        @include('admin.memberships.fields', ['membership' => $membership, 'plans' => $plans])
        @unless ($membership)
            <p class="help">Il vecchio abbonamento resta nello storico. Il cliente vede quello iniziato per ultimo.</p>
        @endunless
        <div class="form-actions">
            <button class="btn" type="submit">{{ $membership ? 'Salva' : 'Crea l\'abbonamento' }}</button>
            <a href="{{ route('admin.clients.show', $client) }}">Annulla</a>
        </div>
    </form>

    @if ($membership)
        <section class="danger-zone">
            <h2>Elimina l'abbonamento</h2>
            <p>Cancella l'abbonamento e tutte le sue entrate. Se è solo finito non serve: resta nello storico.</p>
            <form method="post" action="{{ route('admin.memberships.destroy', [$client, $membership]) }}" class="toolbar" data-confirm="Eliminare l'abbonamento {{ $membership->title() }} con tutte le sue entrate? Non si può annullare.">
                @csrf
                @method('delete')
                <button class="btn btn--danger" type="submit">Elimina l'abbonamento</button>
            </form>
        </section>
    @endif
@endsection
